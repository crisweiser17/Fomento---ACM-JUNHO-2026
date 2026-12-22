<?php
// Desfaz a perda de uma parcela (volta para Em Aberto).
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'funcoes_perda.php';

$voltar = destinoSeguro((string) ($_POST['voltar'] ?? ''), 'listar_recebiveis.php');
$sep = strpos($voltar, '?') === false ? '?' : '&';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido()) {
    header('Location: ' . $voltar . $sep . http_build_query(['status' => 'error', 'msg' => 'Sessão expirada. Recarregue a página e tente de novo.']));
    exit;
}

try {
    $ok = estornarPerda($pdo, (int) ($_POST['recebivel_id'] ?? 0));
} catch (PDOException $e) {
    error_log('estornar_perda: ' . $e->getMessage());
    $ok = false;
}

$params = $ok
    ? ['status' => 'success', 'msg' => 'Perda desfeita: a parcela voltou para Em Aberto.']
    : ['status' => 'error', 'msg' => 'Não foi possível desfazer a perda.'];
header('Location: ' . $voltar . $sep . http_build_query($params));
exit;
