<?php
// exportar_csv.php — a lista da tela Recebíveis, com os mesmos filtros (aba, prazo, tipo, cliente, busca, período)
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'funcoes_calculo_central.php';
require_once 'cobranca_dados.php'; // SQL_NUMERO_PARCELA / SQL_TOTAL_PARCELAS
require_once 'recebiveis_dados.php';

$f = recebiveis_filtros($_GET);
[$whereSql, $params] = recebiveis_where($f);
$hoje = date('Y-m-d');

try {
    $stmt = $pdo->prepare("SELECT r.*, o.tipo_operacao, u.email AS baixa_usuario,
                   COALESCE(s.empresa, s.nome) AS cedente_nome, COALESCE(sac.empresa, sac.nome) AS sacado_nome,
                   COALESCE(NULLIF(sac.whatsapp, ''), sac.telefone) AS telefone,
                   " . SQL_NUMERO_PARCELA . " AS numero_parcela, " . SQL_TOTAL_PARCELAS . " AS total_parcelas
            FROM recebiveis r
            LEFT JOIN operacoes o ON r.operacao_id = o.id
            LEFT JOIN clientes s ON o.cedente_id = s.id
            LEFT JOIN clientes sac ON r.sacado_id = sac.id
            LEFT JOIN usuarios u ON u.id = r.baixa_usuario_id
            $whereSql
            ORDER BY r.data_vencimento ASC, r.id ASC");
    $stmt->execute($params);
    $recebiveis = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    header("Content-Type: text/plain; charset=utf-8");
    error_log("exportar_csv: " . $e->getMessage());
    die("Erro ao buscar recebíveis para a planilha. Tente de novo.");
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="recebiveis_' . date('Ymd') . '.csv"');
$output = fopen('php://output', 'w');
fprintf($output, "\xEF\xBB\xBF"); // BOM: o Excel abre os acentos certo
// Ponto e vírgula e dinheiro com vírgula: é o que o Excel em português separa sozinho.
fputcsv($output, RECEBIVEIS_PLANILHA_COLUNAS, ';', '"', '');
foreach ($recebiveis as $r) {
    $atrasada = $r['data_vencimento'] < $hoje;
    $r['valor_atual'] = $atrasada ? calcularValorCorrigido((float) $r['valor_original'], $r['data_vencimento'])['valor_corrigido'] : $r['valor_original'];
    fputcsv($output, recebiveis_linha_planilha($r, $hoje), ';', '"', '');
}
fclose($output);
exit;
