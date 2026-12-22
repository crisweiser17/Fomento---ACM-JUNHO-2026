<?php
// Diagnóstico SOMENTE LEITURA do Pix Santander: php cron/santander_diagnostico.php
// Confere config, validade do certificado, token OAuth e o webhook (que é do DanilinhoCred — não mexe).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/santander_pix.php';

$cfg = santander_pix_config();
[$ok, $motivo] = santander_pix_configurado($cfg);
echo 'Configuração: ' . ($ok ? 'OK' : 'FALTA — ' . $motivo) . "\n";

if (is_readable($cfg['cert_path'])) {
    $raw = (string) file_get_contents($cfg['cert_path']);
    $pem = null;
    if ($cfg['cert_type'] === 'P12') {
        $bag = [];
        $pem = openssl_pkcs12_read($raw, $bag, $cfg['key_pass']) ? $bag['cert'] : null;
    } elseif (strpos($raw, 'BEGIN CERTIFICATE') !== false) {
        $pem = $raw;
    }
    $x = $pem ? openssl_x509_parse($pem) : false;
    if ($x) {
        $vence = date('d/m/Y', $x['validTo_time_t']);
        echo 'Certificado: ' . ($x['subject']['CN'] ?? '?') . " — vence $vence"
            . ($x['validTo_time_t'] < time() ? '  *** VENCIDO ***' : '') . "\n";
    } else {
        echo "Certificado: não abriu (senha errada? no OpenSSL 3, .pfx antigo pode precisar ser convertido para PEM)\n";
    }
}
if (!$ok) {
    exit(1);
}

$sx = new SantanderPix($cfg);
$token = $sx->obterToken(true);
echo 'Token OAuth: ' . ($token ? 'OK' : 'FALHOU — ' . $sx->getErro()) . "\n";
if (!$token) {
    exit(1);
}
$wh = $sx->consultarWebhook();
echo 'Webhook da chave (DanilinhoCred, não alterar): HTTP ' . $wh['http'] . ' ' . ($wh['json']['webhookUrl'] ?? substr($wh['raw'], 0, 120)) . "\n";
