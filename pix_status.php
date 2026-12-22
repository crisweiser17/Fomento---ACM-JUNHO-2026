<?php
// Consulta pública (link assinado) usada pela pix.php: o Pix desta parcela já foi pago?
require_once 'fuso_horario.php';
require_once 'db_connection.php';
require_once 'pix_cobranca.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0 || !pix_assinatura_valida($id, (string) ($_GET['t'] ?? ''), (string) config_integracoes()['pix_link_secret'])) {
    http_response_code(404);
    echo json_encode(['pago' => false]);
    exit;
}

$stmt = $pdo->prepare("SELECT status, ref_pix FROM recebiveis WHERE id = ?");
$stmt->execute([$id]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$r) {
    echo json_encode(['pago' => false]);
    exit;
}

$pago = $r['status'] === 'Recebido';
if (!$pago && pix_status_cobravel($r['status']) && santander_pix_id_do_txid((string) $r['ref_pix']) === $id
    && santander_pix_configurado()[0]) {
    $resp = (new SantanderPix())->consultarCob($r['ref_pix']);
    $pago = pix_tentar_baixa($pdo, $id, $resp['json'] ?? null);
}
echo json_encode(['pago' => $pago]);
