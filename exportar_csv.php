<?php
// exportar_csv.php — a lista da tela Recebíveis, com os mesmos filtros (aba, prazo, tipo, busca, período)
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'recebiveis_dados.php';

$f = recebiveis_filtros($_GET);
[$whereSql, $params] = recebiveis_where($f);

try {
    $sql = "SELECT r.*, o.data_operacao, o.taxa_mensal, o.tipo_pagamento, o.total_liquido_pago_calc as op_total_liquido,
                   COALESCE(s.empresa, s.nome) AS cedente_nome, COALESCE(sac.empresa, sac.nome) AS sacado_nome
            FROM recebiveis r
            LEFT JOIN operacoes o ON r.operacao_id = o.id
            LEFT JOIN clientes s ON o.cedente_id = s.id
            LEFT JOIN clientes sac ON r.sacado_id = sac.id
            $whereSql
            ORDER BY r.data_vencimento ASC, r.id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $recebiveis = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    header("Content-Type: text/plain; charset=utf-8");
    error_log("exportar_csv: " . $e->getMessage());
    die("Erro ao buscar recebíveis para a planilha. Tente de novo.");
}

// Define os cabeçalhos para forçar o download do arquivo .csv
$filename = "lista_recebiveis_" . date('Ymd') . ".csv";
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// Abre o stream de saída do PHP
$output = fopen('php://output', 'w');

// Adiciona o BOM (Byte Order Mark) para UTF-8 (ajuda o Excel a abrir corretamente)
fprintf($output, "\xEF\xBB\xBF");

// Define e escreve o cabeçalho do CSV
$header = [
    'ID Recebivel',
    'ID Operacao',
    'Cedente',
    'Sacado',
    'Data Operacao',
    'Tipo Pagamento',
    'Data Vencimento',
    'Status',
    'Valor Original (R$)',
    'Valor Presente Calc (R$)',
    'IOF Calc (R$)',
    'Valor Liquido Calc (R$)',
    'Taxa Mensal (%)',
];
fputcsv($output, $header, ';', '"', ''); // Usando ponto e vírgula como delimitador (comum no Brasil/Excel)

// Função para formatar número para CSV (ponto decimal, sem R$)
function formatCsvNumber($value) {
    return number_format($value ?? 0, 2, '.', ''); // Ponto decimal, sem separador de milhar
}

// Escreve os dados de cada recebível
foreach ($recebiveis as $r) {
    $rowData = [
        $r['id'],
        $r['operacao_id'],
        $r['cedente_nome'] ?? 'N/A',
        $r['sacado_nome'] ?? 'N/A',
        $r['data_operacao'] ? (new DateTime($r['data_operacao']))->format('d/m/Y') : '', // Formata data da operação
        $r['tipo_pagamento'] ?? 'N/A',
        $r['data_vencimento'] ? (new DateTime($r['data_vencimento']))->format('d/m/Y') : '', // Formata data de vencimento
        $r['status'],
        formatCsvNumber($r['valor_original']),
        formatCsvNumber($r['valor_presente_calc']),
        formatCsvNumber($r['iof_calc']),
        formatCsvNumber($r['valor_liquido_calc']),
        formatCsvNumber(($r['taxa_mensal'] ?? 0) * 100), // Taxa em percentual
    ];
    fputcsv($output, $rowData, ';', '"', ''); // Usando ponto e vírgula
}

// fclose($output); // Não é necessário para php://output

exit; // Termina o script após gerar o CSV
?>
