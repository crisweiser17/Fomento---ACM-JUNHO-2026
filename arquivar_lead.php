<?php
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'leads_dados.php';

$destino = ($_POST['voltar'] ?? '') === 'kanban' ? 'kanban_leads.php' : 'listar_leads.php';
$voltar = static function (string $status, string $msg) use ($destino): void {
    header("Location: {$destino}?status={$status}&msg=" . urlencode($msg));
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: listar_leads.php');
    exit;
}
if (!csrf_valido()) {
    $voltar('error', 'Sessão expirada. Recarregue a página e tente de novo.');
}

$leadId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$tipo = $_POST['motivo_perda_tipo'] ?? '';
$detalhe = mb_substr(trim($_POST['motivo_perda'] ?? ''), 0, 255);

if ($leadId <= 0) $voltar('error', 'ID inválido.');
if (!isset(LEAD_MOTIVOS_PERDA[$tipo])) $voltar('error', 'Escolha o motivo da perda.');
if ($tipo === 'outro' && $detalhe === '') $voltar('error', 'Conte o motivo da perda.');

// Texto legível do motivo (lista e histórico): "Achou a taxa alta — fechou a 3,5%".
$motivo = mb_substr(LEAD_MOTIVOS_PERDA[$tipo] . ($detalhe !== '' ? " — {$detalhe}" : ''), 0, 255);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT estagio FROM leads WHERE id = :id FOR UPDATE');
    $stmt->execute([':id' => $leadId]);
    $estagioAnterior = $stmt->fetchColumn();
    if ($estagioAnterior === false) {
        $pdo->rollBack();
        $voltar('error', 'Lead não encontrado.');
    }

    $upd = $pdo->prepare("UPDATE leads SET estagio = 'perdido', motivo_perda = :motivo, motivo_perda_tipo = :tipo, proximo_contato = NULL WHERE id = :id");
    $upd->execute([':motivo' => $motivo, ':tipo' => $tipo, ':id' => $leadId]);

    $hist = $pdo->prepare('INSERT INTO leads_historico (lead_id, estagio_de, estagio_para, usuario_id, observacao) VALUES (:lead_id, :de, :para, :usuario, :obs)');
    $hist->execute([
        ':lead_id' => $leadId,
        ':de' => $estagioAnterior,
        ':para' => 'perdido',
        ':usuario' => $_SESSION['user_id'] ?? null,
        ':obs' => $motivo,
    ]);

    $pdo->commit();
    $voltar('success', "Lead #{$leadId} marcado como perdido.");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Erro arquivar_lead: ' . $e->getMessage());
    $voltar('error', 'Erro ao marcar lead como perdido.');
}
