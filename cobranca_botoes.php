<?php
// Botões da cobrança usados na tela de Cobrança e na home.
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/whatsapp_helpers.php';
require_once __DIR__ . '/portal_cliente.php';

/** Botão que envia a cobrança pela linha do WhatsApp (Z-API). Envio por fetch no app.js. */
function botao_whatsapp(string $campo, int $id, ?string $telefone, string $rotulo, int $clienteId): string
{
    if (whatsapp_telefone_envio($telefone) === '') {
        return '<a href="form_cliente.php?id=' . $clienteId . '" class="btn btn-sm btn-outline-secondary" title="Cadastre o WhatsApp do cliente">'
            . '<i class="bi bi-telephone-x"></i> Sem WhatsApp</a>';
    }
    return '<form method="post" action="cobranca_whatsapp.php" class="d-inline form-cobrar">'
        . csrf_field()
        . '<input type="hidden" name="' . $campo . '" value="' . $id . '">'
        . '<button type="submit" class="btn btn-sm btn-success" data-no-loading><i class="bi bi-whatsapp"></i> ' . htmlspecialchars($rotulo) . '</button>'
        . '</form>';
}

/** Botão que copia o link público de pagamento (pix_link_publico); '' se não há link. Clique tratado no app.js. */
function botao_copiar_link_pix(string $link, string $rotulo = 'Copiar link Pix', string $classe = 'btn btn-sm btn-outline-primary'): string
{
    if ($link === '') {
        return '';
    }
    $texto = $rotulo === '' ? '' : ' ' . htmlspecialchars($rotulo);
    return '<button type="button" class="' . $classe . '" data-copiar-link="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '"'
        . ' title="Copiar o link de pagamento para mandar ao cliente" aria-label="Copiar link de pagamento Pix">'
        . '<i class="bi bi-link-45deg"></i>' . $texto . '</button>';
}

/** Botão que copia a mensagem com o link do portal do cliente; '' com o portal desligado. Clique tratado no app.js. */
function botao_copiar_portal(int $clienteId, ?string $nome, string $rotulo = 'Copiar link do portal', string $classe = 'btn btn-sm btn-outline-primary'): string
{
    $link = portal_link_cliente($clienteId);
    if ($link === '') {
        return '';
    }
    $mensagem = mensagem_portal_cliente($nome, nome_empresa_config(), $link);
    return '<button type="button" class="' . $classe . '" data-copiar-link="' . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') . '"'
        . ' data-copiar-aviso="Mensagem com o link do portal copiada. Cole na conversa com o cliente."'
        . ' title="Copia uma mensagem pronta com o link do portal para mandar ao cliente">'
        . '<i class="bi bi-person-badge"></i> ' . htmlspecialchars($rotulo) . '</button>';
}
