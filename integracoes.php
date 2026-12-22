<?php
// Lê config_integracoes.php (ignorado no git) por cima dos padrões do .example; por cima de tudo,
// a linha do WhatsApp salva na tela Configurações > Linha do WhatsApp (storage/whatsapp_linha.json).

if (!function_exists('config_integracoes')) {
    function config_integracoes(): array
    {
        static $config = null;
        if ($config !== null) {
            return $config;
        }
        $padrao = require __DIR__ . '/config_integracoes.example.php';
        $arquivo = __DIR__ . '/config_integracoes.php';
        $local = is_file($arquivo) ? require $arquivo : [];
        require_once __DIR__ . '/whatsapp_linha.php';
        $config = array_merge($padrao, is_array($local) ? $local : [], whatsapp_linha_salva());
        return $config;
    }
}
