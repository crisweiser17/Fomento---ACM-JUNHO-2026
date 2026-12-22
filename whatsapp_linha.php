<?php
// Linha do WhatsApp (Z-API) editável pela tela Configurações > Linha do WhatsApp.
// Portado de DanilinhoCred painel/paginas/dispositivos/whatsapp_lib.php. O que a tela salva fica em
// ../private_html/whatsapp_linha.json quando existe (Cloudways: o nginx serve .json de public_html direto,
// sem passar pelo .htaccess) ou storage/whatsapp_linha.json no dev, e passa por cima do config_integracoes.php.
// Teste: tests/whatsapp_linha_test.php
require_once __DIR__ . '/whatsapp_helpers.php';

define('WHATSAPP_LINHA_ARQUIVO', is_dir(dirname(__DIR__) . '/private_html')
    ? dirname(__DIR__) . '/private_html/whatsapp_linha.json'
    : __DIR__ . '/storage/whatsapp_linha.json');
const WHATSAPP_LINHA_CHAVES = ['zapi_instancia', 'zapi_token', 'zapi_client_token', 'zapi_numero_linha'];

/** O que a tela salvou (só as chaves da linha). */
function whatsapp_linha_salva(): array
{
    if (!is_file(WHATSAPP_LINHA_ARQUIVO)) {
        return [];
    }
    $dados = json_decode((string) file_get_contents(WHATSAPP_LINHA_ARQUIVO), true);
    return is_array($dados) ? array_intersect_key($dados, array_flip(WHATSAPP_LINHA_CHAVES)) : [];
}

/** Grava a linha (arquivo temporário + rename: nunca fica meio escrito). */
function whatsapp_linha_gravar(array $linha): bool
{
    $dados = array_intersect_key($linha, array_flip(WHATSAPP_LINHA_CHAVES));
    $tmp = WHATSAPP_LINHA_ARQUIVO . '.tmp';
    if (@file_put_contents($tmp, json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0660); // 0660: o cron roda com outro usuário do mesmo grupo e precisa ler
    return @rename($tmp, WHATSAPP_LINHA_ARQUIVO);
}

// Campo em branco mantém o valor salvo (tokens nunca vão para o HTML);
// o Client-Token só some com o checkbox de remover.
function whatsapp_mesclar_credenciais(array $atual, array $post): array
{
    $valor = static function (string $campo, string $chave) use ($atual, $post): string {
        $novo = trim((string) ($post[$campo] ?? ''));
        return $novo !== '' ? $novo : (string) ($atual[$chave] ?? '');
    };
    return [
        'zapi_instancia' => $valor('instancia', 'zapi_instancia'),
        'zapi_token' => $valor('token', 'zapi_token'),
        'zapi_client_token' => !empty($post['limpar_client_token']) ? '' : $valor('client_token', 'zapi_client_token'),
    ];
}

// Respostas vistas na Z-API: 400 "Instance not found" (ID/token), 403 "Client-Token not allowed".
function whatsapp_erro_credencial(int $httpCode): ?string
{
    if ($httpCode === 200) {
        return null;
    }
    if ($httpCode === 0) {
        return 'Não deu para falar com a Z-API agora (sem resposta). Tente de novo em instantes.';
    }
    if ($httpCode === 400 || $httpCode === 404) {
        return 'A Z-API não achou essa instância. Confira o ID da instância e o token.';
    }
    if ($httpCode === 401 || $httpCode === 403) {
        return 'A Z-API recusou o Client-Token. Confira o token de segurança da conta (ou marque para remover, se a conta não usa).';
    }
    return "A Z-API respondeu com erro (HTTP {$httpCode}).";
}

function whatsapp_final_token(string $valor): string
{
    return $valor === '' ? '' : '…' . substr($valor, -4);
}

/** GET em /status ou /device da Z-API. */
function zapi_get(string $instancia, string $token, string $clientToken, string $recurso): array
{
    $headers = $clientToken !== '' ? ['Client-Token: ' . $clientToken] : [];
    $curl = curl_init('https://api.z-api.io/instances/' . rawurlencode($instancia) . '/token/' . rawurlencode($token) . '/' . $recurso);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $body = curl_exec($curl);
    $erro = curl_error($curl);
    $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($erro) {
        error_log("Z-API ({$recurso}): {$erro}");
    }
    $json = json_decode($body === false ? '' : (string) $body, true);
    return ['http_code' => $code, 'json' => is_array($json) ? $json : [], 'error' => $erro ?: null];
}
