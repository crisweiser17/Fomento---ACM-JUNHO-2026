<?php
// Ações da tela Linha do WhatsApp: consultar (GET), salvar e testar (POST + CSRF). Responde JSON.
// Portado de DanilinhoCred painel/paginas/dispositivos/{consultar,salvar,testar}.php
require_once 'auth_check.php';
require_once 'csrf.php';
require_once 'integracoes.php';
require_once 'whatsapp_linha.php';
require_once 'zapi.php';

function linha_json(array $dados, int $http = 200): void
{
    http_response_code($http);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

$acao = (string) ($_GET['acao'] ?? $_POST['acao'] ?? '');
if ($acao !== 'consultar' && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido())) {
    linha_json(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página e tente de novo.'], 403);
}
$cfg = config_integracoes();

if ($acao === 'consultar') {
    $resposta = ['ok' => false, 'erro' => null, 'conectado' => false, 'celular_conectado' => false,
        'telefone' => '', 'nome' => '', 'numero_esperado' => (string) $cfg['zapi_numero_linha']];
    if ($cfg['zapi_instancia'] === '' || $cfg['zapi_token'] === '') {
        linha_json(array_merge($resposta, ['erro' => 'Nenhuma linha configurada: preencha o ID da instância e o token.']));
    }
    $status = zapi_get($cfg['zapi_instancia'], $cfg['zapi_token'], $cfg['zapi_client_token'], 'status');
    $erro = whatsapp_erro_credencial($status['http_code']);
    if ($erro !== null) {
        linha_json(array_merge($resposta, ['erro' => $erro]));
    }
    $resposta['ok'] = true;
    $resposta['conectado'] = !empty($status['json']['connected']);
    $resposta['celular_conectado'] = !empty($status['json']['smartphoneConnected']);
    if ($resposta['conectado']) {
        $device = zapi_get($cfg['zapi_instancia'], $cfg['zapi_token'], $cfg['zapi_client_token'], 'device');
        if ($device['http_code'] === 200) {
            $resposta['telefone'] = (string) ($device['json']['phone'] ?? '');
            $resposta['nome'] = (string) ($device['json']['name'] ?? '');
        }
    }
    linha_json($resposta);
}

if ($acao === 'salvar') {
    // Testa na Z-API antes de gravar: se não aceitar, nada muda.
    $novo = whatsapp_mesclar_credenciais($cfg, $_POST);
    if ($novo['zapi_instancia'] === '' || $novo['zapi_token'] === '') {
        linha_json(['ok' => false, 'erro' => 'Informe o ID da instância e o token.']);
    }
    $numeroDigitado = trim((string) ($_POST['numero_linha'] ?? ''));
    $numero = $numeroDigitado === '' ? '' : whatsapp_telefone_envio($numeroDigitado);
    if ($numeroDigitado !== '' && $numero === '') {
        linha_json(['ok' => false, 'erro' => 'Número da linha inválido. Use DDD + número, ex.: (19) 99004-8385.']);
    }
    $teste = zapi_get($novo['zapi_instancia'], $novo['zapi_token'], $novo['zapi_client_token'], 'status');
    $erro = whatsapp_erro_credencial($teste['http_code']);
    if ($erro !== null) {
        linha_json(['ok' => false, 'erro' => $erro . ' Nada foi salvo.']);
    }
    if (!whatsapp_linha_gravar($novo + ['zapi_numero_linha' => $numero])) {
        error_log('Linha WhatsApp: não foi possível gravar ' . WHATSAPP_LINHA_ARQUIVO);
        linha_json(['ok' => false, 'erro' => 'Não foi possível gravar no servidor (permissão da pasta storage). Nada foi alterado.'], 500);
    }
    linha_json(['ok' => true, 'mensagem' => !empty($teste['json']['connected'])
        ? 'Linha salva. A Z-API aceitou os dados e a instância está conectada.'
        : 'Linha salva. A Z-API aceitou os dados, mas a instância está desconectada: leia o QR Code no painel da Z-API.']);
}

if ($acao === 'testar') {
    $telefone = whatsapp_telefone_envio((string) ($_POST['telefone'] ?? ''));
    if ($telefone === '') {
        linha_json(['ok' => false, 'erro' => 'Telefone inválido. Use DDD + número, ex.: (19) 99999-8888.']);
    }
    if (!zapi_configurada()) {
        linha_json(['ok' => false, 'erro' => 'Nenhuma linha configurada.']);
    }
    $texto = 'Teste de envio do sistema de cobrança. Se chegou, a linha do WhatsApp está funcionando.';
    $r = enviarMensagemZApi($telefone, $texto);
    require_once 'db_connection.php';
    $pdo->prepare("INSERT INTO whatsapp_envios (telefone, tipo, http_code, resposta, mensagem) VALUES (?, 'teste', ?, ?, ?)")
        ->execute([$telefone, $r['http_code'], mb_substr((string) ($r['error'] ?? $r['body']), 0, 500), $texto]);
    $erro = whatsapp_erro_credencial($r['http_code']);
    linha_json($erro === null
        ? ['ok' => true, 'mensagem' => 'A Z-API aceitou a mensagem. Confira se chegou no celular.']
        : ['ok' => false, 'erro' => $erro]);
}

linha_json(['ok' => false, 'erro' => 'Ação inválida.'], 400);
