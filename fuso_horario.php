<?php
// Fuso do sistema (config.json > timezone; padrão Brasília). Incluído pelas páginas com login
// (auth_session.php) e pelo que roda sem sessão: cron e páginas públicas do Pix.
require_once __DIR__ . '/timezones.php';

$fusoConfig = null;
if (is_file(__DIR__ . '/config.json')) {
    $fusoCfg = json_decode((string) file_get_contents(__DIR__ . '/config.json'), true);
    if (is_array($fusoCfg) && isset($fusoCfg['timezone'])) {
        $fusoConfig = (string) $fusoCfg['timezone'];
    }
}
date_default_timezone_set(resolveTimezone($fusoConfig));
