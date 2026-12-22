<?php
session_start();
require_once 'db_connection.php';
require_once 'funcoes_perda.php';
require_once 'recebiveis_dados.php'; // pagamentos parciais no caixa do mês

header('Content-Type: application/json; charset=utf-8');

// Check authentication
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Não autorizado.']);
    exit;
}

try {
    $mes = $_GET['mes'] ?? date('m');
    $ano = $_GET['ano'] ?? date('Y');

    // 1. Recebimentos no mês (capital retornado + lucro bruto = total recebido), pelo valor que entrou
    // (juros cobrados a mais, desconto e o valor abatido na renovação estão em valor_recebido)
    // Para "Parcialmente Compensado", usa valor_recebido e aplica pro-rata no capital/lucro
    $sqlRecebimentos = "
        SELECT
            SUM(CASE
                WHEN r.status IN ('Recebido', 'Compensado') THEN " . SQL_CAPITAL_QUITACAO . "
                WHEN r.status = 'Parcialmente Compensado' AND r.valor_original > 0
                    THEN r.valor_liquido_calc * (COALESCE(r.valor_recebido, 0) / r.valor_original)
                ELSE 0
            END) as retorno_capital,
            SUM(CASE
                WHEN r.status IN ('Recebido', 'Compensado') THEN (" . SQL_RECEBIDO_QUITACAO . " - " . SQL_CAPITAL_QUITACAO . ")
                WHEN r.status = 'Parcialmente Compensado' AND r.valor_original > 0
                    THEN COALESCE(r.valor_recebido, 0) - (r.valor_liquido_calc * (COALESCE(r.valor_recebido, 0) / r.valor_original))
                ELSE 0
            END) as lucro_bruto,
            SUM(CASE
                WHEN r.status IN ('Recebido', 'Compensado') THEN " . SQL_RECEBIDO_QUITACAO . "
                WHEN r.status = 'Parcialmente Compensado' THEN COALESCE(r.valor_recebido, 0)
                ELSE 0
            END) as total_recebido
        FROM recebiveis r
        WHERE r.status IN ('Recebido', 'Compensado', 'Parcialmente Compensado')
          AND MONTH(r.data_recebimento) = ?
          AND YEAR(r.data_recebimento) = ?
    ";
    $stmtRecebimentos = $pdo->prepare($sqlRecebimentos);
    $stmtRecebimentos->execute([$mes, $ano]);
    $dadosRecebimento = $stmtRecebimentos->fetch(PDO::FETCH_ASSOC);

    $total_recebido = (float) ($dadosRecebimento['total_recebido'] ?? 0);
    $retorno_capital = (float) ($dadosRecebimento['retorno_capital'] ?? 0);
    $lucro_bruto = (float) ($dadosRecebimento['lucro_bruto'] ?? 0);
    // Pagamentos parciais entram no mês em que entraram (a quitação acima só conta o resto)
    $iniMes = sprintf('%04d-%02d-01', (int) $ano, (int) $mes);
    foreach (recebiveis_parciais_periodo($pdo, $iniMes, date('Y-m-t', strtotime($iniMes))) as $pp) {
        $total_recebido += (float) $pp['recebido'];
        $retorno_capital += (float) $pp['capital'];
        $lucro_bruto += (float) $pp['recebido'] - (float) $pp['capital'];
    }

    // 2. Despesas no mês
    $sqlDespesas = "
        SELECT SUM(valor) as total_despesas
        FROM despesas
        WHERE MONTH(data_despesa) = ? AND YEAR(data_despesa) = ?
    ";
    $stmtDespesas = $pdo->prepare($sqlDespesas);
    $stmtDespesas->execute([$mes, $ano]);
    $total_despesas = (float) ($stmtDespesas->fetchColumn() ?: 0);

    // 2.1. Perdas no mês: capital adiantado de parcelas marcadas como perdidas (data_perda no mês)
    $stmtPerdas = $pdo->prepare("
        SELECT COALESCE(SUM(" . SQL_CAPITAL_RECEBIVEL . "), 0) AS capital, COALESCE(SUM((r.valor_original - r.valor_pago_parcial)), 0) AS face
          FROM recebiveis r
          JOIN operacoes o ON r.operacao_id = o.id
         WHERE r.status = 'Perdido' AND MONTH(r.data_perda) = ? AND YEAR(r.data_perda) = ?
    ");
    $stmtPerdas->execute([$mes, $ano]);
    $perdas = $stmtPerdas->fetch(PDO::FETCH_ASSOC);
    $total_perdas = (float) $perdas['capital'];
    $total_perdas_face = (float) $perdas['face'];

    // 3. Lucro Líquido (antes da distribuição)
    $lucro_liquido = $lucro_bruto - $total_despesas - $total_perdas;

    // 3.1. Total Distribuído no mês
    $sqlDistribuido = "
        SELECT SUM(valor) as total_distribuido
        FROM distribuicao_lucros
        WHERE MONTH(data) = ? AND YEAR(data) = ?
    ";
    $stmtDistribuido = $pdo->prepare($sqlDistribuido);
    $stmtDistribuido->execute([$mes, $ano]);
    $total_distribuido = (float) ($stmtDistribuido->fetchColumn() ?: 0);

    // 3.2. Lucro Retido (após distribuição aos sócios)
    $lucro_retido = $lucro_liquido - $total_distribuido;

    // 4. Títulos Atrasados — como estava no último dia do mês filtrado (ou hoje, no mês corrente):
    // venceu até lá e ainda não tinha sido pago nem dado como perda naquela data.
    $ultimoDiaMes = date('Y-m-t', strtotime("$ano-$mes-01"));
    $corte = min($ultimoDiaMes, date('Y-m-d'));
    $sqlAtrasados = "
        SELECT
            r.id,
            r.data_vencimento,
            (r.valor_original - r.valor_pago_parcial) AS valor_original,
            DATEDIFF(?, r.data_vencimento) as dias_atraso,
            COALESCE(s.empresa, s.nome, c.empresa, c.nome, 'Não informado') as pagador_nome
        FROM recebiveis r
        JOIN operacoes o ON r.operacao_id = o.id
        LEFT JOIN clientes s ON r.sacado_id = s.id
        LEFT JOIN clientes c ON o.cedente_id = c.id
        WHERE r.data_vencimento < ?
          AND (r.status IN ('Problema', 'Em Aberto')
               OR (r.status IN ('Recebido', 'Compensado', 'Parcialmente Compensado') AND DATE(r.data_recebimento) > ?)
               OR (r.status = 'Perdido' AND COALESCE(r.data_perda, CURDATE()) > ?))
        ORDER BY r.data_vencimento ASC
    ";
    $stmtAtrasados = $pdo->prepare($sqlAtrasados);
    $stmtAtrasados->execute([$corte, $corte, $corte, $corte]);
    $titulos_atrasados = $stmtAtrasados->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'data' => [
            'total_recebido' => $total_recebido,
            'retorno_capital' => $retorno_capital,
            'lucro_bruto' => $lucro_bruto,
            'total_despesas' => $total_despesas,
            'total_perdas' => $total_perdas,
            'total_perdas_face' => $total_perdas_face,
            'lucro_liquido' => $lucro_liquido,
            'total_distribuido' => $total_distribuido,
            'lucro_retido' => $lucro_retido,
            'titulos_atrasados' => $titulos_atrasados
        ]
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro no banco de dados: ' . $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro: ' . $e->getMessage()]);
}
