<?php
// Desfaz um pagamento parcial lançado errado: o valor volta para o saldo em aberto da parcela.
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'funcoes_perda.php';
require_once 'recebiveis_dados.php';

$voltar = destinoSeguro((string) ($_POST['voltar'] ?? ''), 'listar_recebiveis.php');

function voltarCom(string $voltar, string $status, string $msg): void
{
    $sep = strpos($voltar, '?') === false ? '?' : '&';
    header('Location: ' . $voltar . $sep . http_build_query(['status' => $status, 'msg' => $msg]));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido()) {
    voltarCom($voltar, 'error', 'Sessão expirada. Recarregue a página e tente de novo.');
}

$pagamentoId = (int) ($_POST['pagamento_id'] ?? 0);

try {
    $pdo->beginTransaction();
    $recebivelId = recebiveis_desfazer_pagamento_parcial($pdo, $pagamentoId, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
    if ($recebivelId === null) {
        $pdo->rollBack();
        voltarCom($voltar, 'error', 'Só dá para desfazer pagamento parcial de parcela ainda em aberto.');
    }
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("desfazer_pagamento_parcial id=$pagamentoId: " . $e->getMessage());
    voltarCom($voltar, 'error', 'Não foi possível desfazer o pagamento. Nada foi alterado.');
}

voltarCom($voltar, 'success', 'Pagamento parcial desfeito na parcela #' . $recebivelId . '.');
