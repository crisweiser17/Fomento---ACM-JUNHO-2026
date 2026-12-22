<?php
// JSON para a simulação: parcelas em aberto dos empréstimos do tomador e o saldo de hoje (renovação com abatimento).
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'funcoes_renovacao.php';

header('Content-Type: application/json; charset=utf-8');

$tomadorId = filter_input(INPUT_GET, 'tomador_id', FILTER_VALIDATE_INT);
if (!$tomadorId) {
    echo json_encode(['parcelas' => [], 'total' => 0]);
    exit;
}
try {
    $parcelas = array_map(static fn($p) => [
        'id' => (int) $p['id'],
        'operacao_id' => (int) $p['operacao_id'],
        'numero' => (int) $p['numero_parcela'],
        'total_parcelas' => (int) $p['total_parcelas'],
        'vencimento' => $p['data_vencimento'],
        'face' => (float) $p['face'],
        'saldo' => (float) $p['saldo'],
        'vencida' => (bool) $p['vencida'],
    ], renovacao_parcelas_abertas($pdo, $tomadorId));
    echo json_encode([
        'parcelas' => $parcelas,
        'total' => round(array_sum(array_column($parcelas, 'saldo')), 2),
        'modo' => renovacao_modo(),
        // para o resumo dizer com que resultado cada empréstimo antigo fecha
        'operacoes' => renovacao_resumo_operacoes($pdo, array_column($parcelas, 'operacao_id')),
    ]);
} catch (PDOException $e) {
    error_log('buscar_renovacao: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['erro' => 'Não foi possível buscar os empréstimos em aberto.']);
}
