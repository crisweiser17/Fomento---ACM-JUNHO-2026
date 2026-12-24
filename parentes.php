<?php
require_once __DIR__ . '/whatsapp_helpers.php';

// Parentes corresponsáveis do cliente (até 3): validação, gravação e cartão do formulário.
// Teste: tests/parentes_test.php

const PARENTES_MAX = 3;
const PARENTES_RELACOES = ['Pai', 'Mãe', 'Cônjuge', 'Filho(a)', 'Irmão(ã)', 'Tio(a)', 'Primo(a)', 'Avô/Avó', 'Outro'];

/**
 * Limpa o POST `parentes[i][...]`: descarta linhas vazias, telefone só dígitos.
 * Devolve [lista, erro|null].
 */
function normalizarParentes(array $post): array
{
    $lista = [];
    foreach ($post as $linha) {
        if (!is_array($linha)) {
            continue;
        }
        $nome = trim((string) ($linha['nome'] ?? ''));
        $telefone = preg_replace('/\D/', '', (string) ($linha['telefone'] ?? ''));
        $rede = trim((string) ($linha['rede_social'] ?? ''));
        $relacao = trim((string) ($linha['relacao'] ?? ''));

        if ($nome === '' && $telefone === '' && $rede === '') {
            continue;
        }
        if ($nome === '') {
            return [[], 'Informe o nome de todos os parentes preenchidos.'];
        }
        if ($telefone !== '' && strlen($telefone) !== 10 && strlen($telefone) !== 11) {
            return [[], "O telefone do parente {$nome} está incompleto."];
        }

        $lista[] = [
            'id' => !empty($linha['id']) ? (int) $linha['id'] : null,
            'nome' => mb_substr($nome, 0, 255),
            'relacao' => $relacao === '' ? null : (in_array($relacao, PARENTES_RELACOES, true) ? $relacao : 'Outro'),
            'telefone' => $telefone === '' ? null : $telefone,
            'rede_social' => $rede === '' ? null : mb_substr($rede, 0, 255),
            'ordem' => count($lista) + 1,
        ];
    }

    if (count($lista) > PARENTES_MAX) {
        return [[], 'Informe no máximo ' . PARENTES_MAX . ' parentes.'];
    }
    return [$lista, null];
}

/** Nenhum parente com telefone = sem contato de referência para quando o cliente some. */
function parentes_falta_referencia(array $parentes): bool
{
    return !array_filter($parentes, static fn($p) => !empty($p['telefone']));
}

/**
 * Cadastro novo de pessoa física exige 1 contato de referência com telefone.
 * Cliente antigo sem referência salva (só aviso): quase ninguém migrado tem, e travar a edição atrapalharia a cobrança.
 */
function parentes_erro_referencia(array $parentes, bool $isPF, bool $novo): ?string
{
    if (!$isPF || !$novo || !parentes_falta_referencia($parentes)) {
        return null;
    }
    return 'Informe pelo menos um contato de referência (parente ou conhecido) com telefone. É quem ajuda a achar o cliente se ele sumir.';
}

/** Sincroniza clientes_parentes com a lista (apaga os removidos). Rodar dentro da transação do cliente. */
function salvarParentes(PDO $pdo, int $clienteId, array $parentes): void
{
    $idsMantidos = array_values(array_filter(array_column($parentes, 'id')));
    if ($idsMantidos) {
        $marcas = implode(',', array_fill(0, count($idsMantidos), '?'));
        $pdo->prepare("DELETE FROM clientes_parentes WHERE cliente_id = ? AND id NOT IN ($marcas)")
            ->execute(array_merge([$clienteId], $idsMantidos));
    } else {
        $pdo->prepare("DELETE FROM clientes_parentes WHERE cliente_id = ?")->execute([$clienteId]);
    }

    $update = $pdo->prepare("UPDATE clientes_parentes SET nome = ?, relacao = ?, telefone = ?, rede_social = ?, ordem = ?
                              WHERE id = ? AND cliente_id = ?");
    $insert = $pdo->prepare("INSERT INTO clientes_parentes (cliente_id, nome, relacao, telefone, rede_social, ordem)
                             VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($parentes as $p) {
        $dados = [$p['nome'], $p['relacao'], $p['telefone'], $p['rede_social'], $p['ordem']];
        if ($p['id']) {
            $update->execute(array_merge($dados, [$p['id'], $clienteId]));
        } else {
            $insert->execute(array_merge([$clienteId], $dados));
        }
    }
}

function buscarParentes(PDO $pdo, int $clienteId): array
{
    $stmt = $pdo->prepare("SELECT * FROM clientes_parentes WHERE cliente_id = ? ORDER BY ordem, id");
    $stmt->execute([$clienteId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Cartão de um parente no formulário. $i = índice do campo ('__i__' no <template>). */
function renderParenteCard($i, array $p = []): string
{
    $e = static fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    $opcoes = '<option value="">Selecione…</option>';
    foreach (PARENTES_RELACOES as $r) {
        $sel = ($p['relacao'] ?? '') === $r ? ' selected' : '';
        $opcoes .= "<option value=\"{$e($r)}\"{$sel}>{$e($r)}</option>";
    }
    $idInput = !empty($p['id']) ? "<input type=\"hidden\" name=\"parentes[{$i}][id]\" value=\"" . (int) $p['id'] . "\">" : '';

    return <<<HTML
<div class="col-md-6 col-xxl-4 parente-item">
  <div class="socio-card">
    <div class="socio-head">
      <span class="badge-num">PARENTE</span>
      <button type="button" class="btn-remove-parente btn-remove-socio" title="Remover parente"><i class="bi bi-trash-fill"></i></button>
    </div>
    <div class="row g-2">
      <div class="col-12">
        <label class="form-label-strong" for="parente-{$i}-nome">Nome <span class="req">*</span></label>
        <input type="text" id="parente-{$i}-nome" class="form-control form-control-sm parente-nome" name="parentes[{$i}][nome]" value="{$e($p['nome'] ?? '')}" placeholder="Ex.: Maria da Silva" required>
      </div>
      <div class="col-6">
        <label class="form-label-strong" for="parente-{$i}-relacao">Relação</label>
        <select id="parente-{$i}-relacao" class="form-select form-select-sm" name="parentes[{$i}][relacao]">{$opcoes}</select>
      </div>
      <div class="col-6">
        <label class="form-label-strong" for="parente-{$i}-telefone">Telefone</label>
        <input type="tel" id="parente-{$i}-telefone" class="form-control form-control-sm parente-telefone" name="parentes[{$i}][telefone]" value="{$e(telefone_formatado($p['telefone'] ?? ''))}" placeholder="(00) 00000-0000">
      </div>
      <div class="col-12">
        <label class="form-label-strong" for="parente-{$i}-rede">Rede social</label>
        <input type="text" id="parente-{$i}-rede" class="form-control form-control-sm" name="parentes[{$i}][rede_social]" value="{$e($p['rede_social'] ?? '')}" placeholder="@usuario ou link do perfil">
      </div>
    </div>
    {$idInput}
  </div>
</div>
HTML;
}
