<?php
// Dados de relatorio_safras.php: como cada mês de operações está pagando (safra) e se a cobrança por WhatsApp
// faz efeito. Montagem pura (safras_montar, cobranca_efeito_resumo); SQL só nos *_buscar. Teste: tests/safras_dados_test.php

const SAFRAS_MESES = 15;
const SAFRAS_COMECANDO = 0.3;      // menos de 30% das parcelas vencidas: safra nova, números ainda mudam
const SAFRAS_PERDA_ATENCAO = 2.0;  // % do liberado
const SAFRAS_PERDA_ALTA = 5.0;
const EFEITO_DIAS = 90;            // janela do "a cobrança funciona?"
const EFEITO_PRAZO_ATRASO = 3;     // dias depois da mensagem de atraso
// [rótulo, o que mede] por tipo de envio
const EFEITO_TIPOS = [
    'auto_vespera' => ['Lembrete na véspera', 'pagaram até o vencimento'],
    'auto_vencimento' => ['Aviso no dia', 'pagaram até o vencimento'],
    'auto_atraso' => ['Cobrança automática de atraso', 'pagaram em até ' . EFEITO_PRAZO_ATRASO . ' dias'],
    'manual' => ['Botão Cobrar', 'pagaram em até ' . EFEITO_PRAZO_ATRASO . ' dias'],
];

function safras_nivel_perda(float $pct): string
{
    return $pct >= SAFRAS_PERDA_ALTA ? 'alta' : ($pct >= SAFRAS_PERDA_ATENCAO ? 'atencao' : 'baixa');
}

/** Junta parcelas por safra com o liberado e calcula os % (sobre as parcelas já vencidas). Mais recente primeiro. */
function safras_montar(array $parcelas, array $liberadoPorMes): array
{
    $pct = static fn(float $n, float $base) => $base > 0 ? round(100 * $n / $base, 1) : 0.0;
    $saida = array_map(static function (array $s) use ($liberadoPorMes, $pct): array {
        $vencidas = (int) $s['vencidas'];
        $liberado = (float) ($liberadoPorMes[$s['mes']] ?? 0);
        $pctPerdido = $pct((float) $s['perdido'], $liberado);
        return $s + [
            'liberado' => $liberado,
            'pct_em_dia' => $pct((float) $s['em_dia'], $vencidas),
            'pct_atrasadas' => $pct((float) $s['atrasadas'], $vencidas),
            // pago em dinheiro; renovada fica fora (quitada com empréstimo novo)
            'pct_pagas' => $pct((float) $s['em_dia'] + (float) $s['atrasadas'], $vencidas),
            'pct_renovadas' => $pct((float) $s['renovadas'], $vencidas),
            'pct_abertas' => $pct((float) $s['abertas'], $vencidas),
            'pct_perdidas' => $pct((float) $s['perdidas'], $vencidas),
            'pct_perdido' => $pctPerdido,
            'nivel_perda' => safras_nivel_perda($pctPerdido),
            'comecando' => (int) $s['parcelas'] > 0 && $vencidas / (int) $s['parcelas'] < SAFRAS_COMECANDO,
        ];
    }, $parcelas);
    usort($saida, static fn($a, $b) => strcmp($b['mes'], $a['mes']));
    return $saida;
}

function safras_buscar(PDO $pdo): array
{
    $desde = date('Y-m-01', strtotime('-' . (SAFRAS_MESES - 1) . ' months'));
    $venc = 'r.data_vencimento < CURDATE()';
    // renovação: Compensado (sistema novo) ou baixa por abatimento de renovação (vindas da migração como Recebido)
    // COALESCE: com baixa_por/forma NULL a condição vira NULL e a parcela paga sumia de "em dia" e de "com atraso"
    $renov = "(r.status IN ('Compensado', 'Totalmente Compensado') OR (r.status = 'Recebido' AND (COALESCE(r.baixa_por, '') = 'renovacao' OR COALESCE(r.forma_recebimento, '') LIKE '%Renova%')))";
    $pago = "r.status = 'Recebido' AND NOT $renov";
    $stmt = $pdo->prepare("SELECT DATE_FORMAT(o.data_operacao, '%Y-%m') AS mes, COUNT(DISTINCT o.id) AS ops, COUNT(*) AS parcelas,
            SUM($venc) AS vencidas,
            SUM($venc AND $pago AND DATE(r.data_recebimento) <= r.data_vencimento) AS em_dia,
            SUM($venc AND $pago AND DATE(r.data_recebimento) > r.data_vencimento) AS atrasadas,
            SUM($venc AND $renov) AS renovadas,
            SUM($venc AND r.status IN ('Em Aberto', 'Problema', 'Parcialmente Compensado')) AS abertas,
            SUM($venc AND r.status = 'Perdido') AS perdidas,
            COALESCE(SUM(CASE WHEN r.status = 'Perdido' THEN r.valor_original - r.valor_pago_parcial ELSE 0 END), 0) AS perdido
        FROM recebiveis r JOIN operacoes o ON o.id = r.operacao_id
        WHERE o.data_operacao >= ? GROUP BY mes");
    $stmt->execute([$desde]);
    $parcelas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT DATE_FORMAT(data_operacao, '%Y-%m') AS mes, SUM(total_liquido_pago_calc) FROM operacoes WHERE data_operacao >= ? GROUP BY mes");
    $stmt->execute([$desde]);
    return safras_montar($parcelas, $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
}

/**
 * Por tipo de envio: das parcelas avisadas (1º envio de cada tipo), quantas pagaram no prazo do tipo.
 * Véspera/dia: até o vencimento (só as que já venceram). Atraso/botão: em até EFEITO_PRAZO_ATRASO dias
 * da mensagem (só envios com o prazo já corrido). Quem ainda está no prazo vai para "aguardando".
 */
function cobranca_efeito_resumo(array $envios, string $agora): array
{
    $hoje = substr($agora, 0, 10);
    $saida = array_map(static fn() => ['base' => 0, 'pagas' => 0, 'aguardando' => 0, 'pct' => null], EFEITO_TIPOS);
    foreach ($envios as $e) {
        if (!isset($saida[$e['tipo']])) {
            continue;
        }
        $pago = $e['status'] === 'Recebido' && $e['data_recebimento'] !== null ? substr($e['data_recebimento'], 0, 10) : null;
        $prazo = in_array($e['tipo'], ['auto_vespera', 'auto_vencimento'], true)
            ? $e['data_vencimento']
            : date('Y-m-d', strtotime(substr($e['enviado_em'], 0, 10) . ' +' . EFEITO_PRAZO_ATRASO . ' days'));
        if ($prazo >= $hoje && ($pago === null || $pago > $prazo)) {
            $saida[$e['tipo']]['aguardando']++;
            continue;
        }
        $saida[$e['tipo']]['base']++;
        $saida[$e['tipo']]['pagas'] += $pago !== null && $pago <= $prazo ? 1 : 0;
    }
    foreach ($saida as &$t) {
        $t['pct'] = $t['base'] > 0 ? round(100 * $t['pagas'] / $t['base'], 1) : null;
    }
    unset($t);
    return $saida;
}

function cobranca_efeito_buscar(PDO $pdo): array
{
    $tipos = array_keys(EFEITO_TIPOS);
    $marcas = implode(',', array_fill(0, count($tipos), '?'));
    $stmt = $pdo->prepare("SELECT w.tipo, MIN(w.criado_em) AS enviado_em, r.data_vencimento, r.status, r.data_recebimento
        FROM whatsapp_envios w JOIN recebiveis r ON r.id = w.recebivel_id
        WHERE w.http_code = 200 AND w.tipo IN ($marcas) AND w.criado_em >= NOW() - INTERVAL " . EFEITO_DIAS . " DAY
        GROUP BY w.tipo, w.recebivel_id, r.data_vencimento, r.status, r.data_recebimento");
    $stmt->execute($tipos);
    return cobranca_efeito_resumo($stmt->fetchAll(PDO::FETCH_ASSOC), date('Y-m-d H:i:s'));
}

/** Data do envio mais antigo guardado (desde quando o painel de cobrança tem dados); null se vazio. */
function cobranca_efeito_desde(PDO $pdo): ?string
{
    $d = $pdo->query("SELECT MIN(DATE(criado_em)) FROM whatsapp_envios WHERE http_code = 200")->fetchColumn();
    return $d ?: null;
}
