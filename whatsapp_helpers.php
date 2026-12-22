<?php
// Atalhos de contato (WhatsApp / Instagram). Funções puras, sem banco:
// usadas nas telas e no cron de cobrança. Teste: tests/whatsapp_helpers_test.php

if (!function_exists('whatsapp_telefone_envio')) {
    /**
     * Aceita com ou sem máscara/DDI; devolve 55+DDD+número, ou o número estrangeiro
     * como veio quando começa com + (ex.: +1 619...). '' se não der para usar.
     * Portado do DanilinhoCred (whatsapp_lib.php).
     */
    function whatsapp_telefone_envio(?string $telefone): string
    {
        $telefone = trim((string) $telefone);
        $digitos = preg_replace('/\D+/', '', $telefone);
        if (strpos($telefone, '+') === 0 && strpos($digitos, '55') !== 0) {
            return (strlen($digitos) >= 8 && strlen($digitos) <= 15) ? $digitos : '';
        }
        if (strlen($digitos) === 10 || strlen($digitos) === 11) {
            return '55' . $digitos;
        }
        if (strpos($digitos, '55') === 0 && (strlen($digitos) === 12 || strlen($digitos) === 13)) {
            return $digitos;
        }
        return '';
    }

    /** Link wa.me (abre conversa, com mensagem opcional já preenchida). '' se o número não serve. */
    function link_whatsapp(?string $telefone, string $mensagem = ''): string
    {
        $numero = whatsapp_telefone_envio($telefone);
        if ($numero === '') {
            return '';
        }
        $url = 'https://wa.me/' . $numero;
        return $mensagem === '' ? $url : $url . '?text=' . rawurlencode($mensagem);
    }

    /**
     * Link do perfil a partir do que foi digitado na "rede social": @usuario, usuario ou URL.
     * URL de outra rede (facebook, tiktok...) é devolvida como veio.
     */
    function link_instagram(?string $rede): string
    {
        $rede = trim((string) $rede);
        if ($rede === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $rede)) {
            if (preg_match('~instagram\.com/([A-Za-z0-9._]+)~i', $rede, $m)) {
                return 'https://instagram.com/' . $m[1];
            }
            return $rede;
        }
        return 'https://instagram.com/' . ltrim($rede, '@');
    }
}
