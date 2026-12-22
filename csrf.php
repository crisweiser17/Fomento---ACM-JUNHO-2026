<?php
// Token CSRF por sessão para os formulários novos que alteram dados (perda, cobrança...).

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_valido(): bool
{
    $enviado = (string) ($_POST['csrf_token'] ?? '');
    return $enviado !== '' && hash_equals(csrf_token(), $enviado);
}
