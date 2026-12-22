<?php
// Lê config_integracoes.php (ignorado no git) por cima dos padrões do .example.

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
        $config = array_merge($padrao, is_array($local) ? $local : []);
        return $config;
    }
}
