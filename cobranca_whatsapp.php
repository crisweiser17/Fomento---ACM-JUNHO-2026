<?php
// Botão "Cobrar" / "Cobrar com Pix": monta a mensagem (com Pix) e envia pela linha do WhatsApp (Z-API).
// POST recebivel_id (uma parcela, com código copia e cola) ou sacado_id (resumo de todas as vencidas).
// Chamado por fetch (app.js) → responde JSON {ok, msg}; sem JS → volta para a página com toast.
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'pix_cobranca.php';
require_once 'cobranca_mensagens.php';
require_once 'whatsapp_helpers.php';
require_once 'zapi.php';

function cobranca_responder(bool $ok, string $msg): void
{
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $voltar = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH);
    $destino = in_array(basename((string) $voltar), ['cobranca.php', 'home.php'], true) ? basename($voltar) : 'cobranca.php';
    header('Location: ' . $destino . '?' . http_build_query(['status' => $ok ? 'success' : 'error', 'msg' => $msg]));
    exit;
}

function cobranca_falha(string $msg): void
{
    cobranca_responder(false, $msg);
}

/** Envia pela Z-API e grava no log (1 linha por parcela) com o retorno, para o "Última cobrança" e o log da linha. */
function cobranca_enviar(PDO $pdo, array $ids, string $telefone, string $mensagem, string $nomeCliente): void
{
    $res = enviarMensagemZApi($telefone, $mensagem);
    $stmt = $pdo->prepare("INSERT INTO whatsapp_envios (recebivel_id, telefone, tipo, http_code, resposta, mensagem) VALUES (?, ?, 'manual', ?, ?, ?)");
    foreach ($ids as $id) {
        $stmt->execute([(int) $id, $telefone, (int) $res['http_code'], mb_substr((string) ($res['error'] ?? $res['body']), 0, 500), $mensagem]);
    }
    $r = cobranca_resultado_envio($res, $nomeCliente);
    cobranca_responder($r['ok'], $r['msg']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido()) {
    cobranca_falha('Sessão expirada. Recarregue a página e tente de novo.');
}
if (!zapi_configurada()) {
    cobranca_falha('A linha do WhatsApp não está configurada. Configure em Configurações > Linha do WhatsApp.');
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
        cobranca_falha('Este cliente não tem WhatsApp/telefone válido no cadastro.');
    }
    if ($pix['pago']) {
        cobranca_falha('Esta parcela já foi paga.');
    }
    $mensagem = mensagem_cobranca_parcela([
        'nome' => $r['devedor_nome'], 'empresa' => nome_empresa_config(),
        'numero' => $r['numero_parcela'], 'total' => $r['total_parcelas'], 'vencimento' => $r['data_vencimento'],
        // saldo: contrato menos pagamentos parciais
        'valor_original' => (float) $r['valor_original'] - (float) $r['valor_pago_parcial'], 'valor_atual' => $pix['valor'] ?: (float) $r['valor_original'] - (float) $r['valor_pago_parcial'],
        'copia_cola' => $pix['copia_cola'], 'link' => pix_link_publico($recebivelId),
    ]);
    cobranca_enviar($pdo, [$recebivelId], $telefone, $mensagem, (string) $r['devedor_nome']);
}

if ($sacadoId > 0) {
    $linhas = cobranca_buscar_vencidos($pdo, ['sacado_id' => $sacadoId]);
    if (!$linhas) {
        cobranca_falha('Este cliente não tem parcelas vencidas em aberto.');
    }
    $telefone = whatsapp_telefone_envio($linhas[0]['telefone_cobranca']);
    if ($telefone === '') {
        cobranca_falha('Este cliente não tem WhatsApp/telefone válido no cadastro.');
    }
    $parcelas = array_map(static fn($l) => [
        'numero' => $l['numero_parcela'], 'total' => $l['total_parcelas'], 'vencimento' => $l['data_vencimento'],
        'valor_original' => $l['valor_original'], 'valor_atual' => $l['valor_atual'], 'link' => pix_link_publico((int) $l['id']),
    ], $linhas);
    $mensagem = mensagem_cobranca_cliente((string) $linhas[0]['devedor_nome'], nome_empresa_config(), $parcelas);
    cobranca_enviar($pdo, array_column($linhas, 'id'), $telefone, $mensagem, (string) $linhas[0]['devedor_nome']);
}

cobranca_falha('Nada para cobrar.');
