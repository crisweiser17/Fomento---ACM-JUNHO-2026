<?php
// Botões da cobrança usados na tela de Cobrança, na home e nas parcelas da operação.
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/whatsapp_helpers.php';
require_once __DIR__ . '/portal_cliente.php';

/**
 * Botão que envia a cobrança pela linha do WhatsApp (Z-API). Envio por fetch no app.js.
 * Rótulo vazio = só o ícone (tabela de parcelas da operação), com o que faz no title.
 */
function botao_whatsapp(string $campo, int $id, ?string $telefone, string $rotulo, int $clienteId, string $classe = 'btn btn-sm btn-success'): string
{
    $soIcone = $rotulo === '';
    if (whatsapp_telefone_envio($telefone) === '') {
        return '<a href="form_cliente.php?id=' . $clienteId . '" class="' . ($soIcone ? str_replace('btn-success', 'btn-outline-secondary', $classe) : 'btn btn-sm btn-outline-secondary') . '"'
            . ' title="Cadastre o WhatsApp do cliente" aria-label="Cliente sem WhatsApp: cadastrar">'
            . '<i class="bi bi-telephone-x"></i>' . ($soIcone ? '' : ' Sem WhatsApp') . '</a>';
    }
    $acao = $campo === 'recebivel_id' ? 'Enviar cobrança com Pix pelo WhatsApp' : 'Enviar cobrança pelo WhatsApp';
    return '<form method="post" action="cobranca_whatsapp.php" class="d-inline form-cobrar">'
        . csrf_field()
        . '<input type="hidden" name="' . $campo . '" value="' . $id . '">'
        . '<button type="submit" class="' . $classe . '" data-no-loading'
        . ($soIcone ? ' title="' . $acao . '" aria-label="' . $acao . '"' : '') . '>'
        . '<i class="bi bi-whatsapp"></i>' . ($soIcone ? '' : ' ' . htmlspecialchars($rotulo)) . '</button>'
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

/** Botão do portal do cliente (menu: mensagem completa ou só o link); '' com o portal desligado. Cópia tratada no app.js. */
function botao_copiar_portal(int $clienteId, ?string $nome, string $rotulo = 'Link do portal'): string
{
    $link = portal_link_cliente($clienteId);
    return $link === '' ? '' : botao_portal_html($link, mensagem_portal_cliente($nome, nome_empresa_config(), $link), $rotulo);
}

function botao_portal_html(string $link, string $mensagem, string $rotulo): string
{
    if ($link === '') {
        return '';
    }
    $h = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    // strategy fixed: o menu sai por cima da tabela da Cobrança em vez de ser cortado pela rolagem dela
    return '<div class="dropdown d-inline-block">'
        . '<button type="button" class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"'
        . ' data-bs-popper-config=\'{"strategy":"fixed"}\'><i class="bi bi-person-badge"></i> ' . $h($rotulo) . '</button>'
        . '<ul class="dropdown-menu dropdown-menu-end">'
        . '<li><button type="button" class="dropdown-item" data-copiar-link="' . $h($mensagem) . '"'
        . ' data-copiar-aviso="Mensagem com o link do portal copiada. Cole na conversa com o cliente.">'
        . '<i class="bi bi-chat-text"></i> Copiar mensagem completa<div class="small text-muted">link + explicação, pronta para o WhatsApp</div></button></li>'
        . '<li><button type="button" class="dropdown-item" data-copiar-link="' . $h($link) . '" data-copiar-aviso="Link do portal copiado.">'
        . '<i class="bi bi-link-45deg"></i> Copiar só o link</button></li>'
        . '</ul></div>';
}
