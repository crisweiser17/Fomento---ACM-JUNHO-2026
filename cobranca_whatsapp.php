<?php
// Botão "Cobrar no WhatsApp": monta a mensagem (com Pix) e abre o wa.me numa aba nova.
// POST recebivel_id (uma parcela, com código copia e cola) ou sacado_id (resumo de todas as vencidas).
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'pix_cobranca.php';
require_once 'cobranca_mensagens.php';
require_once 'whatsapp_helpers.php';

function cobranca_falha(string $msg, int $sacadoId = 0): void
{
    $destino = $sacadoId > 0 ? 'form_cliente.php?id=' . $sacadoId : 'cobranca.php';
    $sep = strpos($destino, '?') === false ? '?' : '&';
    header('Location: ' . $destino . $sep . http_build_query(['status' => 'error', 'msg' => $msg]));
    exit;
}

function cobranca_registrar(PDO $pdo, array $ids, string $telefone): void
{
    $stmt = $pdo->prepare("INSERT INTO whatsapp_envios (recebivel_id, telefone, tipo) VALUES (?, ?, 'manual')");
    foreach ($ids as $id) {
        $stmt->execute([(int) $id, $telefone]);
    }
}

function cobranca_nome_empresa(): string
{
    $cfg = json_decode((string) @file_get_contents(__DIR__ . '/config.json'), true);
    return trim((string) ($cfg['empresa_razao_social'] ?? ''));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido()) {
    cobranca_falha('Sessão expirada. Recarregue a página e tente de novo.');
}

$recebivelId = (int) ($_POST['recebivel_id'] ?? 0);
$sacadoId = (int) ($_POST['sacado_id'] ?? 0);

if ($recebivelId > 0) {
    $pix = pix_cobranca_recebivel($pdo, $recebivelId);
    $r = $pix['recebivel'];
    if (!$r) {
        cobranca_falha('Parcela não encontrada.');
    }
    $telefone = whatsapp_telefone_envio($r['devedor_whatsapp'] ?: $r['devedor_telefone']);
    if ($telefone === '') {
        cobranca_falha('Este cliente não tem WhatsApp/telefone válido no cadastro.', (int) $r['sacado_id']);
    }
    if ($pix['pago']) {
        cobranca_falha('Esta parcela já foi paga.');
    }
    $mensagem = mensagem_cobranca_parcela([
        'nome' => $r['devedor_nome'], 'empresa' => cobranca_nome_empresa(),
        'numero' => $r['numero_parcela'], 'total' => $r['total_parcelas'], 'vencimento' => $r['data_vencimento'],
        'valor_original' => (float) $r['valor_original'], 'valor_atual' => $pix['valor'] ?: (float) $r['valor_original'],
        'copia_cola' => $pix['copia_cola'], 'link' => pix_link_publico($recebivelId),
    ]);
    cobranca_registrar($pdo, [$recebivelId], $telefone);
    header('Location: ' . link_whatsapp($telefone, $mensagem));
    exit;
}

if ($sacadoId > 0) {
    $linhas = cobranca_buscar_vencidos($pdo, ['sacado_id' => $sacadoId]);
    if (!$linhas) {
        cobranca_falha('Este cliente não tem parcelas vencidas em aberto.');
    }
    $telefone = whatsapp_telefone_envio($linhas[0]['telefone_cobranca']);
    if ($telefone === '') {
        cobranca_falha('Este cliente não tem WhatsApp/telefone válido no cadastro.', $sacadoId);
    }
    $parcelas = array_map(static fn($l) => [
        'numero' => $l['numero_parcela'], 'total' => $l['total_parcelas'], 'vencimento' => $l['data_vencimento'],
        'valor_atual' => $l['valor_atual'], 'link' => pix_link_publico((int) $l['id']),
    ], $linhas);
    $mensagem = mensagem_cobranca_cliente((string) $linhas[0]['devedor_nome'], cobranca_nome_empresa(), $parcelas);
    cobranca_registrar($pdo, array_column($linhas, 'id'), $telefone);
    header('Location: ' . link_whatsapp($telefone, $mensagem));
    exit;
}

cobranca_falha('Nada para cobrar.');
