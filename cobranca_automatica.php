<?php
/**
 * Avisos automáticos de cobrança por WhatsApp (Z-API), rodados pelo cron a cada 30 min.
 *   - Vence hoje: um aviso por parcela de empréstimo, 1x (flag alerta_dia_vencimento).
 *   - Vencidas: 1 mensagem por cliente por dia com o resumo, só com a cobrança automática
 *     ligada (Configurações) ou cobrar_sempre na parcela. Perdas nunca são cobradas.
 * Só entre 06h e 20h. Flags só mudam depois de HTTP 200 da Z-API.
 * Teste: tests/cobranca_automatica_test.php
 */
require_once __DIR__ . '/cobranca_dados.php';
require_once __DIR__ . '/cobranca_mensagens.php';
require_once __DIR__ . '/whatsapp_helpers.php';

const COBRANCA_HORA_INICIO = '06:00';
const COBRANCA_HORA_FIM = '20:00';

function cobranca_horario_permitido(string $horaMinuto): bool
{
    return $horaMinuto >= COBRANCA_HORA_INICIO && $horaMinuto < COBRANCA_HORA_FIM;
}

/** Chave liga/desliga de Configurações (config.json); ausente = desligada. */
function cobranca_config_ligada(string $chave): bool
{
    $cfg = json_decode((string) @file_get_contents(__DIR__ . '/config.json'), true);
    return !empty($cfg[$chave]);
}

/** Chave geral dos avisos pelo WhatsApp (vence hoje + vencidas). Desligada até o sistema antigo sair do ar. */
function cobranca_avisos_ligados(): bool
{
    return cobranca_config_ligada('avisos_whatsapp');
}

/** Liga/desliga a cobrança automática das vencidas (só vale com os avisos ligados). */
function cobranca_automatica_ligada(): bool
{
    return cobranca_config_ligada('cobranca_automatica');
}

/**
 * Decide o que enviar (puro). Linhas vêm de cobranca_buscar_avisos().
 * @return array<int, array{tipo:string, telefone:string, mensagem:string, ids:int[]}>
 */
function cobranca_planejar_avisos(array $venceHoje, array $vencidas, bool $automatica, string $empresa, callable $link, ?string $hoje = null): array
{
    $plano = [];
    foreach ($venceHoje as $l) {
        $tel = whatsapp_telefone_envio($l['telefone_cobranca']);
        if ($tel === '') {
            continue;
        }
        $plano[] = ['tipo' => 'vencimento', 'telefone' => $tel, 'ids' => [(int) $l['id']], 'mensagem' => mensagem_cobranca_parcela([
            'nome' => $l['devedor_nome'], 'empresa' => $empresa, 'numero' => $l['numero_parcela'], 'total' => $l['total_parcelas'],
            'vencimento' => $l['data_vencimento'], 'valor_original' => $l['valor_original'], 'valor_atual' => $l['valor_atual'],
            'copia_cola' => '', 'link' => $link((int) $l['id']),
        ], $hoje)];
    }

    $elegiveis = array_filter($vencidas, static fn($l) => $automatica || !empty($l['cobrar_sempre']));
    foreach (cobranca_agrupar(array_values($elegiveis), 'sacado_id') as $g) {
        $tel = whatsapp_telefone_envio($g['linhas'][0]['telefone_cobranca']);
        if ($tel === '') {
            continue;
        }
        $parcelas = array_map(static fn($l) => [
            'numero' => $l['numero_parcela'], 'total' => $l['total_parcelas'], 'vencimento' => $l['data_vencimento'],
            'valor_atual' => $l['valor_atual'], 'link' => $link((int) $l['id']),
        ], $g['linhas']);
        $plano[] = ['tipo' => 'atraso', 'telefone' => $tel, 'ids' => array_map('intval', array_column($g['linhas'], 'id')),
            'mensagem' => mensagem_cobranca_cliente((string) $g['linhas'][0]['devedor_nome'], $empresa, $parcelas)];
    }
    return $plano;
}

/** [vence hoje ainda não avisadas, vencidas ainda não cobradas hoje] — só empréstimo. */
function cobranca_buscar_avisos(PDO $pdo): array
{
    $sql = "SELECT r.id, r.sacado_id, r.valor_original, r.data_vencimento, r.cobrar_sempre,
                   COALESCE(s.empresa, s.nome) AS devedor_nome, COALESCE(NULLIF(s.whatsapp, ''), s.telefone) AS telefone_cobranca,
                   " . SQL_NUMERO_PARCELA . " AS numero_parcela, " . SQL_TOTAL_PARCELAS . " AS total_parcelas
              FROM recebiveis r
              JOIN operacoes o ON o.id = r.operacao_id
              JOIN clientes s ON s.id = r.sacado_id
             WHERE o.tipo_operacao = 'emprestimo' AND r.status IN ('Em Aberto', 'Problema', 'Parcialmente Compensado') AND %s
             ORDER BY r.data_vencimento, r.id";
    $hoje = $pdo->query(sprintf($sql, "r.data_vencimento = CURDATE() AND (r.alerta_dia_vencimento IS NULL OR r.alerta_dia_vencimento < CURDATE())"))->fetchAll(PDO::FETCH_ASSOC);
    $vencidas = $pdo->query(sprintf($sql, "r.data_vencimento < CURDATE() AND (r.data_alerta IS NULL OR r.data_alerta < CURDATE())"))->fetchAll(PDO::FETCH_ASSOC);

    $completar = static function (array $l): array {
        $l['valor_original'] = (float) $l['valor_original'];
        $l['valor_atual'] = (float) calcularValorCorrigido($l['valor_original'], $l['data_vencimento'])['valor_corrigido'];
        return $l;
    };
    return [array_map($completar, $hoje), array_map($completar, $vencidas)];
}

/**
 * Executa os avisos. $enviar(telefone, mensagem) => ['http_code'=>..,'body'=>..] (Z-API por padrão).
 * @return array{enviados:int, falhas:int, motivo:string}
 */
function cobranca_enviar_avisos(PDO $pdo, callable $enviar, string $empresa, callable $link): array
{
    if (!cobranca_horario_permitido(date('H:i'))) {
        return ['enviados' => 0, 'falhas' => 0, 'motivo' => 'fora do horário (' . COBRANCA_HORA_INICIO . '–' . COBRANCA_HORA_FIM . ')'];
    }
    [$hoje, $vencidas] = cobranca_buscar_avisos($pdo);
    $plano = cobranca_planejar_avisos($hoje, $vencidas, cobranca_automatica_ligada(), $empresa, $link);

    $log = $pdo->prepare("INSERT INTO whatsapp_envios (recebivel_id, telefone, tipo, http_code, resposta) VALUES (?, ?, ?, ?, ?)");
    $out = ['enviados' => 0, 'falhas' => 0, 'motivo' => ''];
    foreach ($plano as $envio) {
        $res = $enviar($envio['telefone'], $envio['mensagem']);
        $ok = (int) $res['http_code'] === 200;
        foreach ($envio['ids'] as $id) {
            $log->execute([$id, $envio['telefone'], 'auto_' . $envio['tipo'], (int) $res['http_code'], mb_substr((string) ($res['error'] ?? $res['body']), 0, 500)]);
        }
        if (!$ok) {
            $out['falhas']++;
            continue;
        }
        $marcas = implode(',', array_fill(0, count($envio['ids']), '?'));
        $sql = $envio['tipo'] === 'vencimento'
            ? "UPDATE recebiveis SET alerta_dia_vencimento = CURDATE() WHERE id IN ($marcas)"
            : "UPDATE recebiveis SET data_alerta = CURDATE(), cobrar_sempre = 0 WHERE id IN ($marcas)";
        $pdo->prepare($sql)->execute($envio['ids']);
        $out['enviados']++;
    }
    return $out;
}
