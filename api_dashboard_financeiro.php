<?php
require_once 'auth_session.php'; // mesma sessão e fuso das telas ("hoje" e token CSRF)
require_once 'db_connection.php';
require_once 'funcoes_perda.php';
require_once 'relatorios_dados.php'; // período, atraso, carteira, pontualidade (+ recebiveis_dados: parciais)

header('Content-Type: application/json; charset=utf-8');

// Check authentication
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Não autorizado.']);
    exit;
}

const DASH_TIPOS = ['emprestimo', 'antecipacao'];
const DASH_MESES_PT = ['01' => 'Jan', '02' => 'Fev', '03' => 'Mar', '04' => 'Abr', '05' => 'Mai', '06' => 'Jun',
    '07' => 'Jul', '08' => 'Ago', '09' => 'Set', '10' => 'Out', '11' => 'Nov', '12' => 'Dez'];

/** "2026-04" → "Abr/26" */
function dash_rotulo_mes(string $ym): string
{
    return DASH_MESES_PT[substr($ym, 5, 2)] . '/' . substr($ym, 2, 2);
}

/**
 * Fluxo do período por tipo: emprestado (pela data da operação), capital devolvido e lucro (pela data em que entrou).
 * Para "Parcialmente Compensado", aplica proporção valor_recebido / valor_original. Pagamentos parciais entram na data deles.
 * PDO::ATTR_EMULATE_PREPARES está false: cada placeholder só aparece uma vez, então os valores são replicados.
 */
function dash_fluxo(PDO $pdo, ?array $range): array
{
    $capitalFilter = $range === null ? '1=1' : 'DATE(o.data_operacao) BETWEEN ? AND ?';
    $recebFilter = $range === null ? '1=1' : 'DATE(r.data_recebimento) BETWEEN ? AND ?';
    $stmt = $pdo->prepare("
        SELECT o.tipo_operacao,
            SUM(CASE WHEN $capitalFilter THEN " . SQL_CAPITAL_CONTRATO . " ELSE 0 END) AS emprestado,
            SUM(CASE
                WHEN ($recebFilter) AND r.status IN ('Recebido', 'Compensado') THEN " . SQL_CAPITAL_RECEBIVEL . "
                WHEN ($recebFilter) AND r.status = 'Parcialmente Compensado' AND r.valor_original > 0
                    THEN " . SQL_CAPITAL_CONTRATO . " * (COALESCE(r.valor_recebido, 0) / r.valor_original)
                ELSE 0 END) AS devolvido,
            SUM(CASE
                WHEN ($recebFilter) AND r.status IN ('Recebido', 'Compensado') THEN (" . SQL_RECEBIDO_QUITACAO . " - " . SQL_CAPITAL_RECEBIVEL . ")
                WHEN ($recebFilter) AND r.status = 'Parcialmente Compensado' AND r.valor_original > 0
                    THEN COALESCE(r.valor_recebido, 0) - (" . SQL_CAPITAL_CONTRATO . " * (COALESCE(r.valor_recebido, 0) / r.valor_original))
                ELSE 0 END) AS lucro
        FROM recebiveis r
        JOIN operacoes o ON r.operacao_id = o.id
        GROUP BY o.tipo_operacao
    ");
    $stmt->execute($range === null ? [] : array_merge(...array_fill(0, 5, [$range['ini'], $range['fim']])));
    $saida = array_fill_keys(DASH_TIPOS, ['emprestado' => 0.0, 'devolvido' => 0.0, 'lucro' => 0.0]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $saida[$l['tipo_operacao']] = ['emprestado' => (float) $l['emprestado'], 'devolvido' => (float) $l['devolvido'], 'lucro' => (float) $l['lucro']];
    }
    foreach (recebiveis_parciais_periodo($pdo, $range['ini'] ?? null, $range['fim'] ?? null) as $p) {
        $t = $saida[$p['tipo_operacao']];
        $saida[$p['tipo_operacao']] = array_merge($t, ['devolvido' => $t['devolvido'] + (float) $p['capital'],
            'lucro' => $t['lucro'] + (float) $p['recebido'] - (float) $p['capital']]);
    }
    return $saida;
}

/**
 * Perdas (capital adiantado perdido e face) pela data da perda, e recuperações (perda que acabou paga,
 * já dentro do lucro) pela data em que entrou.
 */
function dash_perdas(PDO $pdo, ?array $range): array
{
    $params = $range === null ? [] : [$range['ini'], $range['fim']];
    $stmt = $pdo->prepare("SELECT o.tipo_operacao, COALESCE(SUM(r.valor_original - r.valor_pago_parcial), 0) AS face,
                                  COALESCE(SUM(" . SQL_CAPITAL_RECEBIVEL . "), 0) AS capital
                             FROM recebiveis r JOIN operacoes o ON r.operacao_id = o.id
                            WHERE r.status = 'Perdido' AND " . ($range === null ? '1=1' : 'DATE(r.data_perda) BETWEEN ? AND ?') . "
                            GROUP BY o.tipo_operacao");
    $stmt->execute($params);
    $saida = array_fill_keys(DASH_TIPOS, ['perdas_face' => 0.0, 'perdas' => 0.0, 'recuperado' => 0.0]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $saida[$l['tipo_operacao']]['perdas_face'] = (float) $l['face'];
        $saida[$l['tipo_operacao']]['perdas'] = (float) $l['capital'];
    }
    $stmt = $pdo->prepare("SELECT o.tipo_operacao, COALESCE(SUM(" . SQL_RECEBIDO_QUITACAO . "), 0) AS recuperado
                             FROM recebiveis r JOIN operacoes o ON r.operacao_id = o.id
                            WHERE r.status = 'Recebido' AND r.data_perda IS NOT NULL
                              AND " . ($range === null ? '1=1' : 'DATE(r.data_recebimento) BETWEEN ? AND ?') . "
                            GROUP BY o.tipo_operacao");
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $saida[$l['tipo_operacao']]['recuperado'] = (float) $l['recuperado'];
    }
    return $saida;
}

/** Junta fluxo, perdas e operações de um período por tipo e soma o geral. */
function dash_periodo(PDO $pdo, ?array $range): array
{
    $fluxo = dash_fluxo($pdo, $range);
    $perdas = dash_perdas($pdo, $range);
    $ops = relatorio_buscar_operacoes($pdo, $range['ini'] ?? null, $range['fim'] ?? null);
    $porTipo = [];
    foreach (DASH_TIPOS as $tipo) {
        $f = $fluxo[$tipo] + $perdas[$tipo];
        $porTipo[$tipo] = $f + [
            'recebido' => $f['devolvido'] + $f['lucro'],
            'resultado' => $f['lucro'] - $f['perdas'],
            'operacoes' => $ops[$tipo]['qtd'] ?? 0,
            'valor_operado' => $ops[$tipo]['valor'] ?? 0.0,
            'taxa_media' => $ops[$tipo]['taxa_media'] ?? 0.0,
        ];
    }
    $geral = [];
    foreach (array_keys($porTipo['emprestimo']) as $campo) {
        $geral[$campo] = $porTipo['emprestimo'][$campo] + $porTipo['antecipacao'][$campo];
    }
    $peso = $geral['valor_operado'];
    $geral['taxa_media'] = $peso > 0 ? ($porTipo['emprestimo']['taxa_media'] * $porTipo['emprestimo']['valor_operado']
        + $porTipo['antecipacao']['taxa_media'] * $porTipo['antecipacao']['valor_operado']) / $peso : 0.0;
    return ['geral' => $geral] + $porTipo;
}

/** Maiores saldos em aberto (com quanto já venceu), agrupados por quem deve: sacado ou cedente. */
function dash_maiores(PDO $pdo, string $tipo, string $quem): array
{
    $join = $quem === 'cedente' ? 'o.cedente_id' : 'r.sacado_id';
    $stmt = $pdo->prepare("SELECT p.id, COALESCE(p.empresa, p.nome) AS nome,
                                  SUM(" . SQL_VALOR_ABERTO . ") AS valor_em_aberto,
                                  SUM(CASE WHEN r.data_vencimento < CURDATE() THEN " . SQL_VALOR_ABERTO . " ELSE 0 END) AS valor_vencido
                             FROM recebiveis r
                             JOIN operacoes o ON r.operacao_id = o.id
                             JOIN clientes p ON p.id = $join
                            WHERE o.tipo_operacao = ? AND r.status IN (" . relatorio_marcas_vencidos() . ")
                            GROUP BY p.id, nome
                           HAVING valor_em_aberto > 0
                            ORDER BY valor_em_aberto DESC
                            LIMIT " . RELATORIO_TOP_DEVEDORES);
    $stmt->execute(array_merge([$tipo], COBRANCA_STATUS_VENCIDOS));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Lucro dos últimos 12 meses por tipo (pela data em que entrou). */
function dash_lucro_12m(PDO $pdo): array
{
    $linhas = $pdo->query("
        SELECT DATE_FORMAT(r.data_recebimento, '%Y-%m') AS mes, o.tipo_operacao,
            SUM(CASE
                WHEN r.status IN ('Recebido', 'Compensado') THEN (" . SQL_RECEBIDO_QUITACAO . " - " . SQL_CAPITAL_RECEBIVEL . ")
                WHEN r.status = 'Parcialmente Compensado' AND r.valor_original > 0
                    THEN COALESCE(r.valor_recebido, 0) - (" . SQL_CAPITAL_CONTRATO . " * (COALESCE(r.valor_recebido, 0) / r.valor_original))
                ELSE 0 END) AS valor
        FROM recebiveis r JOIN operacoes o ON r.operacao_id = o.id
        WHERE r.status IN ('Recebido', 'Compensado', 'Parcialmente Compensado')
          AND r.data_recebimento >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        GROUP BY mes, o.tipo_operacao")->fetchAll(PDO::FETCH_ASSOC);
    foreach (recebiveis_parciais_periodo($pdo, date('Y-m-d', strtotime('-12 months')), date('Y-m-d'), true) as $pp) {
        $linhas[] = ['mes' => $pp['mes'], 'tipo_operacao' => $pp['tipo_operacao'], 'valor' => (float) $pp['recebido'] - (float) $pp['capital']];
    }
    $meses = [];
    for ($i = 11; $i >= 0; $i--) {
        $meses[] = date('Y-m', strtotime("first day of -$i months"));
    }
    return dash_serie_mensal($meses, $linhas);
}

/** O que vence nos próximos 6 meses (saldo em aberto, inclusive o já vencido deste mês). */
function dash_recebimentos_6m(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT DATE_FORMAT(r.data_vencimento, '%Y-%m') AS mes, o.tipo_operacao, SUM(" . SQL_VALOR_ABERTO . ") AS valor
                             FROM recebiveis r JOIN operacoes o ON r.operacao_id = o.id
                            WHERE r.status IN (" . relatorio_marcas_vencidos() . ")
                              AND r.data_vencimento >= ? AND r.data_vencimento < ?
                            GROUP BY mes, o.tipo_operacao");
    $stmt->execute(array_merge(COBRANCA_STATUS_VENCIDOS, [date('Y-m-01'), date('Y-m-01', strtotime('first day of +6 months'))]));
    $meses = [];
    for ($i = 0; $i < 6; $i++) {
        $meses[] = date('Y-m', strtotime("first day of +$i months"));
    }
    return dash_serie_mensal($meses, $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/** Linhas (mes, tipo_operacao, valor) viram série com todos os meses, zerados quando vazios. */
function dash_serie_mensal(array $meses, array $linhas): array
{
    $mapa = array_fill_keys($meses, array_fill_keys(DASH_TIPOS, 0.0));
    foreach ($linhas as $l) {
        if (isset($mapa[$l['mes']][$l['tipo_operacao']])) {
            $mapa[$l['mes']][$l['tipo_operacao']] += (float) $l['valor'];
        }
    }
    return [
        'meses' => array_map('dash_rotulo_mes', $meses),
        'emprestimo' => array_column(array_values($mapa), 'emprestimo'),
        'antecipacao' => array_column(array_values($mapa), 'antecipacao'),
    ];
}

/** Lucro previsto: juros embutidos no que ainda vai vencer. */
function dash_lucro_previsto(PDO $pdo): float
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(" . SQL_VALOR_ABERTO . " - " . SQL_CAPITAL_RECEBIVEL . "), 0)
                             FROM recebiveis r JOIN operacoes o ON r.operacao_id = o.id
                            WHERE r.status IN (" . relatorio_marcas_vencidos() . ") AND r.data_vencimento >= CURDATE()");
    $stmt->execute(COBRANCA_STATUS_VENCIDOS);
    return (float) $stmt->fetchColumn();
}

/** Caixa de hoje, desde o início: lucro de toda a vida menos despesas, distribuições e capital perdido. */
function dash_caixa(PDO $pdo, array $vidaToda): array
{
    $despesas = (float) $pdo->query('SELECT COALESCE(SUM(valor), 0) FROM despesas')->fetchColumn();
    $distribuido = (float) $pdo->query('SELECT COALESCE(SUM(valor), 0) FROM distribuicao_lucros')->fetchColumn();
    $lucro = $vidaToda['geral']['lucro'];
    $perdas = $vidaToda['geral']['perdas'];
    return ['lucro' => $lucro, 'despesas' => $despesas, 'distribuido' => $distribuido, 'perdas' => $perdas,
        'disponivel' => relatorio_caixa($lucro, $despesas, $distribuido, $perdas)];
}

/** Na rua por tipo + total. */
function dash_carteira(array $porTipo): array
{
    $vazio = ['parcelas' => 0, 'devedores' => 0, 'aberto' => 0.0, 'capital' => 0.0];
    $saida = ['emprestimo' => $porTipo['emprestimo'] ?? $vazio, 'antecipacao' => $porTipo['antecipacao'] ?? $vazio];
    $saida['total'] = [];
    foreach (array_keys($vazio) as $campo) {
        $saida['total'][$campo] = $saida['emprestimo'][$campo] + $saida['antecipacao'][$campo];
    }
    return $saida;
}

try {
    $period = $_GET['period'] ?? 'all';
    $range = relatorio_periodo($period, date('Y-m-d'));

    $periodo = dash_periodo($pdo, $range);
    $vidaToda = $range === null ? $periodo : dash_periodo($pdo, null);
    $carteira = dash_carteira(relatorio_buscar_carteira($pdo));
    $atraso = relatorio_resumo_atraso(relatorio_buscar_vencidos($pdo));
    $atraso['taxa'] = relatorio_pct((float) array_sum(array_column($atraso['por_tipo'], 'capital')), $carteira['total']['capital']);

    echo json_encode(['success' => true, 'data' => [
        'period' => $period,
        'range' => $range,
        'ate' => $range === null ? null : min($range['fim'], date('Y-m-d')), // período em andamento vai só até hoje
        'tem_antecipacao' => relatorio_tem_antecipacao($pdo),
        'hoje' => [
            'carteira' => $carteira,
            'atraso' => $atraso,
            'lucro_previsto' => dash_lucro_previsto($pdo),
            'caixa' => dash_caixa($pdo, $vidaToda),
        ],
        'periodo' => $periodo,
        'pontualidade' => relatorio_buscar_pontualidade($pdo, $range['ini'] ?? null, isset($range) ? min($range['fim'], date('Y-m-d')) : null),
        'anterior' => $range === null ? null : dash_periodo($pdo, ['ini' => $range['prev_ini'], 'fim' => $range['prev_fim']]),
        'maiores' => [
            'emprestimo' => dash_maiores($pdo, 'emprestimo', 'sacado'),
            'cedentes' => dash_maiores($pdo, 'antecipacao', 'cedente'),
            'sacados' => dash_maiores($pdo, 'antecipacao', 'sacado'),
        ],
        'grafico_lucro_12m' => dash_lucro_12m($pdo),
        'grafico_recebimentos' => dash_recebimentos_6m($pdo),
    ]]);
} catch (\PDOException $e) {
    error_log('api_dashboard_financeiro: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao buscar dados do relatório.']);
}
