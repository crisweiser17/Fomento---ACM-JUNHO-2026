<?php
require_once 'auth_session.php'; // mesma sessão e fuso das telas ("hoje" e token CSRF)
require_once 'db_connection.php';
require_once 'funcoes_perda.php';
require_once 'relatorios_dados.php'; // período do mês, cascata, pontualidade (+ recebiveis_dados: parciais)

header('Content-Type: application/json; charset=utf-8');

// Check authentication
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Não autorizado.']);
    exit;
}

/**
 * O que entrou e saiu entre $ini e $fim: recebido (capital devolvido + lucro), emprestado, despesas, perdas e
 * distribuições, já com a cascata (lucro bruto → líquido → retido).
 * Recebimento pelo valor que entrou (juros a mais, desconto e abatimento de renovação estão em valor_recebido);
 * "Parcialmente Compensado" em proporção; pagamentos parciais na data deles.
 */
function fechamento_calcular(PDO $pdo, string $ini, string $fim): array
{
    $stmt = $pdo->prepare("
        SELECT
            SUM(CASE
                WHEN r.status IN ('Recebido', 'Compensado') THEN " . SQL_CAPITAL_RECEBIVEL . "
                WHEN r.status = 'Parcialmente Compensado' AND r.valor_original > 0
                    THEN " . SQL_CAPITAL_CONTRATO . " * (COALESCE(r.valor_recebido, 0) / r.valor_original)
                ELSE 0 END) AS capital,
            SUM(CASE
                WHEN r.status IN ('Recebido', 'Compensado') THEN " . SQL_RECEBIDO_QUITACAO . "
                WHEN r.status = 'Parcialmente Compensado' THEN COALESCE(r.valor_recebido, 0)
                ELSE 0 END) AS recebido
        FROM recebiveis r
        JOIN operacoes o ON o.id = r.operacao_id
        WHERE r.status IN ('Recebido', 'Compensado', 'Parcialmente Compensado')
          AND DATE(r.data_recebimento) BETWEEN ? AND ?
    ");
    $stmt->execute([$ini, $fim]);
    $rec = $stmt->fetch(PDO::FETCH_ASSOC);
    $recebido = (float) $rec['recebido'];
    $capital = (float) $rec['capital'];
    foreach (recebiveis_parciais_periodo($pdo, $ini, $fim) as $pp) {
        $recebido += (float) $pp['recebido'];
        $capital += (float) $pp['capital'];
    }

    $soma = static function (string $sql) use ($pdo, $ini, $fim): float {
        $s = $pdo->prepare($sql);
        $s->execute([$ini, $fim]);
        return (float) $s->fetchColumn();
    };
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(" . SQL_CAPITAL_RECEBIVEL . "), 0) AS capital, COALESCE(SUM(r.valor_original - r.valor_pago_parcial), 0) AS face
                             FROM recebiveis r JOIN operacoes o ON r.operacao_id = o.id
                            WHERE r.status = 'Perdido' AND DATE(r.data_perda) BETWEEN ? AND ?");
    $stmt->execute([$ini, $fim]);
    $perdas = $stmt->fetch(PDO::FETCH_ASSOC);
    $ops = relatorio_buscar_operacoes($pdo, $ini, $fim);

    $base = [
        'recebido' => $recebido,
        'capital' => $capital,
        'despesas' => $soma('SELECT COALESCE(SUM(valor), 0) FROM despesas WHERE data_despesa BETWEEN ? AND ?'),
        'perdas' => (float) $perdas['capital'],
        'perdas_face' => (float) $perdas['face'],
        'distribuido' => $soma('SELECT COALESCE(SUM(valor), 0) FROM distribuicao_lucros WHERE data BETWEEN ? AND ?'),
        'emprestado' => $soma('SELECT COALESCE(SUM(' . SQL_CAPITAL_CONTRATO . '), 0) FROM recebiveis r JOIN operacoes o ON o.id = r.operacao_id
                                WHERE DATE(o.data_operacao) BETWEEN ? AND ?'),
        'operacoes' => (int) array_sum(array_column($ops, 'qtd')),
    ];
    return $base + fechamento_resultado($base);
}

/**
 * Parcelas que estavam atrasadas no último dia do mês (ou hoje, no mês corrente): venceram até lá e ainda
 * não tinham sido pagas nem dadas como perda naquela data.
 */
function fechamento_atrasados(PDO $pdo, string $corte): array
{
    $stmt = $pdo->prepare("
        SELECT r.id, r.operacao_id, r.data_vencimento,
               (r.valor_original - r.valor_pago_parcial) AS valor,
               DATEDIFF(?, r.data_vencimento) AS dias_atraso,
               COALESCE(r.sacado_id, o.cedente_id) AS devedor_id,
               COALESCE(s.empresa, s.nome, c.empresa, c.nome, 'Não informado') AS devedor_nome,
               " . SQL_NUMERO_PARCELA . " AS numero_parcela, " . SQL_TOTAL_PARCELAS . " AS total_parcelas
          FROM recebiveis r
          JOIN operacoes o ON r.operacao_id = o.id
          LEFT JOIN clientes s ON r.sacado_id = s.id
          LEFT JOIN clientes c ON o.cedente_id = c.id
         WHERE r.data_vencimento < ?
           AND (r.status IN ('Problema', 'Em Aberto')
                OR (r.status IN ('Recebido', 'Compensado', 'Parcialmente Compensado') AND DATE(r.data_recebimento) > ?)
                OR (r.status = 'Perdido' AND COALESCE(r.data_perda, CURDATE()) > ?))
         ORDER BY r.data_vencimento ASC
    ");
    $stmt->execute([$corte, $corte, $corte, $corte]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

try {
    $mes = max(1, min(12, (int) ($_GET['mes'] ?? date('m'))));
    $ano = (int) ($_GET['ano'] ?? date('Y'));
    $hoje = date('Y-m-d');
    $p = relatorio_periodo_mes($mes, $ano, $hoje);

    echo json_encode([
        'success' => true,
        'data' => [
            'periodo' => $p,
            'atual' => fechamento_calcular($pdo, $p['ini'], $p['fim']),
            'anterior' => fechamento_calcular($pdo, $p['prev_ini'], $p['prev_fim']),
            'pontualidade' => relatorio_buscar_pontualidade($pdo, $p['ini'], min($p['fim'], $hoje)),
            'atrasados' => fechamento_atrasados($pdo, min($p['fim'], $hoje)),
        ],
    ]);
} catch (Exception $e) {
    error_log('api_fechamento: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao calcular o fechamento.']);
}
