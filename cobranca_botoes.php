<?php
// Botões da cobrança usados na tela de Cobrança e na home.
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/whatsapp_helpers.php';

/** Botão que abre o WhatsApp com a mensagem pronta (form POST em aba nova). */
function botao_whatsapp(string $campo, int $id, ?string $telefone, string $rotulo, int $clienteId): string
{
    if (whatsapp_telefone_envio($telefone) === '') {
        return '<a href="form_cliente.php?id=' . $clienteId . '" class="btn btn-sm btn-outline-secondary" title="Cadastre o WhatsApp do cliente">'
            . '<i class="bi bi-telephone-x"></i> Sem WhatsApp</a>';
    }
    return '<form method="post" action="cobranca_whatsapp.php" target="_blank" class="d-inline form-cobrar">'
        . csrf_field()
        . '<input type="hidden" name="' . $campo . '" value="' . $id . '">'
        . '<button type="submit" class="btn btn-sm btn-success" data-no-loading><i class="bi bi-whatsapp"></i> ' . htmlspecialchars($rotulo) . '</button>'
        . '</form>';
}
