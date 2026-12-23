<?php
// Envio de texto pela Z-API (mesma instância do DanilinhoCred). Portado de
// DanilinhoCred painel/apis/texto.php, sem o auto-envio no require.
require_once __DIR__ . '/integracoes.php';

function zapi_configurada(): bool
{
    $c = config_integracoes();
    return $c['zapi_instancia'] !== '' && $c['zapi_token'] !== '';
}

/** @return array{http_code:int, body:string, error:?string} — 200 = aceito pela Z-API (não garante entrega). */
function enviarMensagemZApi(string $telefone, string $mensagem): array
{
    $c = config_integracoes();
    $url = 'https://api.z-api.io/instances/' . rawurlencode($c['zapi_instancia'])
        . '/token/' . rawurlencode($c['zapi_token']) . '/send-text';
    $headers = ['Content-Type: application/json'];
    if ($c['zapi_client_token'] !== '') {
        $headers[] = 'Client-Token: ' . $c['zapi_client_token'];
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode(['phone' => $telefone, 'message' => $mensagem], JSON_UNESCAPED_UNICODE),
    ]);
    $resp = curl_exec($curl);
    $erro = curl_error($curl);
    $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($erro) {
        error_log('Z-API: ' . $erro);
    }
    return ['http_code' => $code, 'body' => $resp === false ? '' : (string) $resp, 'error' => $erro ?: null];
}

/**
 * Envia um PDF (bytes) com legenda. Vai embutido em base64: a Z-API não precisa baixar nada do servidor.
 * Mesmo retorno de enviarMensagemZApi(). Portado de DanilinhoCred painel/apis/file.php.
 */
function enviarDocumentoZApi(string $telefone, string $pdf, string $nomeArquivo, string $legenda): array
{
    $c = config_integracoes();
    $url = 'https://api.z-api.io/instances/' . rawurlencode($c['zapi_instancia'])
        . '/token/' . rawurlencode($c['zapi_token']) . '/send-document/pdf';
    $headers = ['Content-Type: application/json'];
    if ($c['zapi_client_token'] !== '') {
        $headers[] = 'Client-Token: ' . $c['zapi_client_token'];
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode([
            'phone' => $telefone,
            'document' => 'data:application/pdf;base64,' . base64_encode($pdf),
            'fileName' => $nomeArquivo,
            'caption' => $legenda,
        ], JSON_UNESCAPED_UNICODE),
    ]);
    $resp = curl_exec($curl);
    $erro = curl_error($curl);
    $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($erro) {
        error_log('Z-API (documento): ' . $erro);
    }
    return ['http_code' => $code, 'body' => $resp === false ? '' : (string) $resp, 'error' => $erro ?: null];
}
