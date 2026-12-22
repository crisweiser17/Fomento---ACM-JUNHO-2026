<?php
// Dados da lista de clientes (listar_clientes.php): quanto cada um deve, se está atrasado e quanto já operou.
// "Já operou" = cedente, ou devedor do empréstimo (igual a Operações). "Deve" = parcelas em aberto onde é o sacado.
// Título cedido atrasado aparece no cedente só como contexto: o dinheiro já está no devedor.
// "Em aberto" segue a Cobrança (COBRANCA_STATUS_VENCIDOS). Teste: tests/clientes_dados_test.php
require_once __DIR__ . '/cobranca_dados.php';

// Abas, na ordem da tela. A chave vai na URL (?aba=). "Atrasados" inclui o cedente com título atrasado.
const CLIENTES_ABAS = ['atrasado' => 'Atrasados', 'em_dia' => 'Em dia', 'quitado' => 'Nada em aberto', 'nunca' => 'Nunca operaram'];
const CLIENTES_SITUACAO_PESO = ['atrasado' => 0, 'cedido' => 1, 'em_dia' => 2, 'quitado' => 3, 'nunca' => 4];
const CLIENTES_ORDENS = ['situacao', 'nome', 'operou', 'deve'];

/**
 * Todos os clientes já com os números, em três consultas.
 * shortcut: junta, filtra e ordena em PHP; se passar de ~5 mil clientes, levar para o SQL.
 */
function clientes_buscar(PDO $pdo, string $hoje): array
{
    $clientes = $pdo->query(
        "SELECT id, COALESCE(NULLIF(empresa, ''), nome) AS nome, tipo_pessoa, documento_principal, whatsapp, telefone, email, data_cadastro
           FROM clientes"
    )->fetchAll(PDO::FETCH_ASSOC);

    $marcas = implode(',', array_fill(0, count(COBRANCA_STATUS_VENCIDOS), '?'));
    $restante = '(r.valor_original - r.valor_pago_parcial - COALESCE(r.valor_recebido, 0))'; // menos pagamentos parciais
    $stmt = $pdo->prepare(
        "SELECT r.sacado_id, o.cedente_id, r.operacao_id, r.data_vencimento,
                CASE WHEN r.status = 'Parcialmente Compensado' THEN COALESCE((SELECT cp.saldo_restante FROM compensacoes cp
                     WHERE cp.recebivel_compensado_id = r.id ORDER BY cp.data_compensacao DESC LIMIT 1), $restante)
                     ELSE $restante END AS valor_aberto
           FROM recebiveis r
           JOIN operacoes o ON o.id = r.operacao_id
          WHERE r.status IN ($marcas)"
    );
    $stmt->execute(COBRANCA_STATUS_VENCIDOS);
    $parcelas = array_map(static function (array $p) use ($hoje): array {
        $p['valor_atual'] = $p['data_vencimento'] < $hoje
            ? (float) calcularValorCorrigido((float) $p['valor_aberto'], $p['data_vencimento'])['valor_corrigido']
            : (float) $p['valor_aberto'];
        return $p;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));

    $ops = $pdo->query(
        "SELECT o.id, o.tipo_operacao, o.total_original_calc AS nominal, o.data_operacao,
                COALESCE(o.cedente_id, (SELECT r.sacado_id FROM recebiveis r WHERE r.operacao_id = o.id ORDER BY r.id LIMIT 1)) AS cliente_id
           FROM operacoes o"
    )->fetchAll(PDO::FETCH_ASSOC);

    // Quem já foi devedor de título cedido (mesmo pago), para não aparecer como "nunca operou".
    $devedoresDeTitulo = array_map('intval', $pdo->query(
        "SELECT DISTINCT r.sacado_id FROM recebiveis r JOIN operacoes o ON o.id = r.operacao_id
          WHERE o.cedente_id IS NOT NULL AND r.sacado_id IS NOT NULL"
    )->fetchAll(PDO::FETCH_COLUMN));

    return clientes_montar($clientes, $parcelas, $ops, $hoje, $devedoresDeTitulo);
}

/**
 * Junta clientes, parcelas em aberto e operações numa linha por cliente. Sem banco.
 * $devedoresDeTitulo: ids que já foram sacados de título cedido; sem ele, sai das parcelas em aberto.
 */
function clientes_montar(array $clientes, array $parcelas, array $ops, string $hoje, ?array $devedoresDeTitulo = null): array
{
    $nomes = array_column($clientes, 'nome', 'id');
    $deve = $cedidas = $operou = [];
    foreach ($parcelas as $p) {
        $deve[(int) $p['sacado_id']][] = $p;
        if ($p['cedente_id'] !== null && $p['data_vencimento'] < $hoje) {
            $cedidas[(int) $p['cedente_id']][] = $p;
        }
    }
    foreach ($ops as $o) {
        if ($o['cliente_id'] !== null) {
            $operou[(int) $o['cliente_id']][] = $o;
        }
    }
    $devedorDeTitulo = array_flip($devedoresDeTitulo
        ?? array_map(static fn($p) => (int) $p['sacado_id'], array_filter($parcelas, static fn($p) => $p['cedente_id'] !== null)));

    return array_map(static function (array $c) use ($deve, $cedidas, $operou, $nomes, $devedorDeTitulo, $hoje): array {
        $id = (int) $c['id'];
        $minhas = $deve[$id] ?? [];
        $vencidas = array_filter($minhas, static fn($p) => $p['data_vencimento'] < $hoje);
        $ops = $operou[$id] ?? [];
        $cedidasAtr = $cedidas[$id] ?? [];
        $soma = static fn(array $l, string $campo): float => (float) array_sum(array_map(static fn($p) => (float) $p[$campo], $l));
        $datas = static fn(array $l): array => array_map(static fn($p) => $p['data_vencimento'], $l);

        $papeis = [];
        if (array_filter($ops, static fn($o) => $o['tipo_operacao'] !== 'emprestimo')) $papeis[] = 'Cedente';
        if (array_filter($ops, static fn($o) => $o['tipo_operacao'] === 'emprestimo')) $papeis[] = 'Empréstimo';
        if (isset($devedorDeTitulo[$id])) $papeis[] = 'Devedor de títulos';

        $cl = [
            'id' => $id,
            'nome' => trim((string) $c['nome']) !== '' ? (string) $c['nome'] : 'Sem nome',
            'pessoa_fisica' => ($c['tipo_pessoa'] ?? '') === 'FISICA',
            'documento' => preg_replace('/\D/', '', (string) ($c['documento_principal'] ?? '')),
            'telefone' => preg_replace('/\D/', '', (string) (($c['whatsapp'] ?? '') ?: ($c['telefone'] ?? ''))),
            'email' => (string) ($c['email'] ?? ''),
            'contato' => clientes_contato($c),
            'cadastro' => substr((string) ($c['data_cadastro'] ?? ''), 0, 10),
            'papeis' => $papeis,
            'aberto' => $soma($minhas, 'valor_aberto'),
            'atrasado' => $soma($vencidas, 'valor_aberto'),
            'atrasado_juros' => $soma($vencidas, 'valor_atual'),
            'n_atrasadas' => count($vencidas),
            'primeira_atrasada' => $vencidas ? min($datas($vencidas)) : null,
            'proxima' => ($aVencer = array_diff($datas($minhas), $datas($vencidas))) ? min($aVencer) : null,
            'cedido_atrasado' => $soma($cedidasAtr, 'valor_aberto'),
            'cedido_devedores' => array_values(array_unique(array_map(static fn($p) => $nomes[$p['sacado_id']] ?? 'devedor', $cedidasAtr))),
            'n_ops' => count($ops),
            'volume' => $soma($ops, 'nominal'),
            'ultima_op' => $ops ? substr(max(array_column($ops, 'data_operacao')), 0, 10) : null,
        ];
        [$cl['situacao'], $cl['situacao_rotulo'], $cl['situacao_detalhe']] = clientes_situacao($cl, $hoje);
        $cl['aba'] = $cl['situacao'] === 'cedido' ? 'atrasado' : $cl['situacao'];
        return $cl;
    }, $clientes);
}

/** [chave, rótulo, detalhe] — ex.: ['atrasado', '4 parcelas atrasadas', 'desde 17/07/2026 · 158 dias']. */
function clientes_situacao(array $c, string $hoje): array
{
    if ($c['n_atrasadas'] > 0) {
        $n = $c['n_atrasadas'];
        return ['atrasado', $n . ($n === 1 ? ' parcela atrasada' : ' parcelas atrasadas'),
            'desde ' . clientes_data($c['primeira_atrasada']) . ' · ' . clientes_dias($c['primeira_atrasada'], $hoje) . ' dias'];
    }
    if ($c['cedido_atrasado'] > 0) {
        return ['cedido', 'Título cedido atrasado', implode(', ', $c['cedido_devedores']) . ' não pagou · cedente responde'];
    }
    if ($c['aberto'] > 0) {
        return ['em_dia', 'Em dia', $c['proxima'] ? 'próxima ' . clientes_data($c['proxima']) : ''];
    }
    if ($c['n_ops'] > 0) {
        return ['quitado', 'Nada em aberto', 'última operação ' . clientes_ha($c['ultima_op'], $hoje)];
    }
    if (in_array('Devedor de títulos', $c['papeis'], true)) {
        return ['quitado', 'Nada em aberto', 'títulos pagos'];
    }
    return ['nunca', 'Nunca operou', $c['cadastro'] !== '' ? 'cadastro em ' . clientes_data($c['cadastro']) : ''];
}

/**
 * Atalho de contato: ['whatsapp'|'telefone'|'email'|'', valor]. WhatsApp quando o campo WhatsApp está
 * preenchido ou o telefone é celular (11 dígitos); fixo vira ligação; sem telefone, e-mail.
 */
function clientes_contato(array $c): array
{
    $whats = preg_replace('/\D/', '', (string) ($c['whatsapp'] ?? ''));
    $tel = preg_replace('/\D/', '', (string) ($c['telefone'] ?? ''));
    if ($whats !== '') return ['whatsapp', $whats];
    if (strlen($tel) === 11) return ['whatsapp', $tel];
    if ($tel !== '') return ['telefone', $tel];
    $email = trim((string) ($c['email'] ?? ''));
    return $email !== '' ? ['email', $email] : ['', ''];
}

function clientes_data(string $ymd): string
{
    return date('d/m/Y', strtotime($ymd));
}

function clientes_dias(string $de, string $ate): int
{
    return (int) (new DateTime($de))->diff(new DateTime($ate))->days;
}

/** "hoje", "há 12 dias", "há 9 meses", "há 1,5 ano". */
function clientes_ha(string $ymd, string $hoje): string
{
    $d = clientes_dias($ymd, $hoje);
    if ($d === 0) return 'hoje';
    if ($d < 30) return "há {$d} " . ($d === 1 ? 'dia' : 'dias');
    if ($d < 365) return 'há ' . ($m = (int) round($d / 30)) . ($m === 1 ? ' mês' : ' meses');
    return 'há ' . number_format($d / 365, 1, ',', '') . ' ano' . ($d >= 730 ? 's' : '');
}

/** $f: busca (nome, e-mail, ou dígitos de CPF/CNPJ/telefone), aba. Mantém a ordem de entrada. */
function clientes_filtrar(array $cls, array $f): array
{
    $busca = trim((string) ($f['busca'] ?? ''));
    $digitos = preg_replace('/\D/', '', $busca);
    return array_values(array_filter($cls, static function (array $c) use ($f, $busca, $digitos): bool {
        if (!empty($f['aba']) && $c['aba'] !== $f['aba']) {
            return false;
        }
        if ($busca === '') {
            return true;
        }
        if (mb_stripos($c['nome'], $busca) !== false || ($c['email'] !== '' && mb_stripos($c['email'], $busca) !== false)) {
            return true;
        }
        return strlen($digitos) >= 3 && (strpos($c['documento'], $digitos) !== false || strpos($c['telefone'], $digitos) !== false);
    }));
}

/** Ordena por uma de CLIENTES_ORDENS; empate fica pelo cadastro mais novo. Devolve cópia. */
function clientes_ordenar(array $cls, string $coluna): array
{
    $coluna = in_array($coluna, CLIENTES_ORDENS, true) ? $coluna : 'situacao';
    $chave = static function (array $c) use ($coluna): array {
        switch ($coluna) {
            case 'nome': return [mb_strtolower($c['nome'])];
            case 'operou': return [-$c['volume']];
            case 'deve': return [-($c['atrasado'] ?: $c['aberto'])];
        }
        return [CLIENTES_SITUACAO_PESO[$c['situacao']], -($c['atrasado'] ?: $c['cedido_atrasado'] ?: $c['aberto']), $c['ultima_op'] ? -strtotime($c['ultima_op']) : 0];
    };
    usort($cls, static fn(array $a, array $b): int => ($chave($a) <=> $chave($b)) ?: $b['id'] <=> $a['id']);
    return $cls;
}

/** Números do topo. O cedido não soma: é o mesmo dinheiro que o devedor deve. */
function clientes_resumo(array $cls): array
{
    $soma = static fn(string $campo): float => (float) array_sum(array_column($cls, $campo));
    return [
        'atrasado' => $soma('atrasado'),
        'atrasado_juros' => $soma('atrasado_juros'),
        'a_vencer' => $soma('aberto') - $soma('atrasado'),
        'n_devedores' => count(array_filter($cls, static fn($c) => $c['atrasado'] > 0)),
        'n_cedentes' => count(array_filter($cls, static fn($c) => $c['cedido_atrasado'] > 0)),
    ];
}

/** Quantos clientes em cada aba (todas as chaves, mesmo zeradas). */
function clientes_contar_abas(array $cls): array
{
    $n = array_fill_keys(array_keys(CLIENTES_ABAS), 0);
    foreach ($cls as $c) {
        $n[$c['aba']]++;
    }
    return $n;
}

/** Operações e números de um cliente para a ficha (visualizar_cliente.php). Mesma regra de cliente da tela Operações. */
function clientes_ficha(PDO $pdo, int $clienteId, string $hoje): array
{
    require_once __DIR__ . '/operacoes_dados.php';
    require_once __DIR__ . '/recebiveis_dados.php';
    $ops = operacoes_filtrar(operacoes_buscar($pdo, $hoje), ['cliente_id' => $clienteId]);
    $porOp = [];
    if ($ops) {
        $ids = array_column($ops, 'id');
        $recebidos = "'" . implode("','", RECEBIVEIS_STATUS_RECEBIDOS) . "'";
        $stmt = $pdo->prepare(
            "SELECT operacao_id,
                    SUM(CASE WHEN status IN ($recebidos) THEN COALESCE(valor_recebido, valor_original) ELSE valor_pago_parcial END) AS recebido,
                    SUM(CASE WHEN status = 'Perdido' THEN valor_original - valor_pago_parcial ELSE 0 END) AS perdido
               FROM recebiveis WHERE operacao_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
              GROUP BY operacao_id"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $porOp[(int) $r['operacao_id']] = $r;
        }
    }
    return clientes_ficha_montar($ops, $porOp);
}

/**
 * Junta as operações com o recebido/perdido de cada uma e soma. Sem banco.
 * Resultado = recebido − emprestado (dinheiro que já voltou a mais); previsto = se o que falta entrar.
 */
function clientes_ficha_montar(array $ops, array $porOp): array
{
    $ops = array_map(static fn(array $o): array => $o + [
        'recebido' => (float) ($porOp[$o['id']]['recebido'] ?? 0),
        'perdido' => (float) ($porOp[$o['id']]['perdido'] ?? 0),
    ], $ops);
    $soma = static fn(string $campo): float => round((float) array_sum(array_column($ops, $campo)), 2);
    $totais = [
        'n_ops' => count($ops),
        'emprestado' => $soma('pago'),
        'nominal' => $soma('nominal'),
        'lucro_previsto' => $soma('lucro'),
        'recebido' => $soma('recebido'),
        'falta_receber' => $soma('falta_receber'),
        'atrasado' => $soma('atrasado'),
        'perdido' => $soma('perdido'),
        'ultima_op' => $ops ? max(array_column($ops, 'data')) : null,
    ];
    $totais['resultado'] = round($totais['recebido'] - $totais['emprestado'], 2);
    $totais['resultado_previsto'] = round($totais['resultado'] + $totais['falta_receber'], 2);
    return ['ops' => $ops, 'totais' => $totais];
}
