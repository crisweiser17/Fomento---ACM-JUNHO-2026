<?php
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';

// Apaga de vez: só por POST com token (um link solto ou pré-carregado não pode disparar).
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido()) {
    header('Location: listar_leads.php?status=error&msg=' . urlencode('Sessão expirada. Recarregue a página e tente de novo.'));
    exit;
}
if (!filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT)) {
    header('Location: listar_leads.php?status=error&msg=' . urlencode('ID inválido.'));
    exit;
}

$leadId = (int)$_POST['id'];

try {
    $stmt = $pdo->prepare('DELETE FROM leads WHERE id = :id');
    $stmt->execute([':id' => $leadId]);
    if ($stmt->rowCount() > 0) {
        header('Location: listar_leads.php?status=success&msg=' . urlencode("Lead #{$leadId} excluído."));
    } else {
        header('Location: listar_leads.php?status=error&msg=' . urlencode('Lead não encontrado.'));
    }
    exit;
} catch (PDOException $e) {
    error_log('Erro excluir_lead: ' . $e->getMessage());
    header('Location: listar_leads.php?status=error&msg=' . urlencode('Erro ao excluir lead.'));
    exit;
}
