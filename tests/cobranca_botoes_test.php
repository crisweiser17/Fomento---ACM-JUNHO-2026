<?php
require_once __DIR__ . '/../cobranca_botoes.php';

confere('sem link (segredo nao configurado) nao mostra botao', '', botao_copiar_link_pix(''));

$botao = botao_copiar_link_pix('https://app.test/pix.php?id=7&t=abc');
confere('link vai escapado no data-copiar-link', true,
    str_contains($botao, 'data-copiar-link="https://app.test/pix.php?id=7&amp;t=abc"'));
confere('rotulo aparece', true, str_contains($botao, 'Copiar link Pix'));
confere('so icone quando rotulo vazio', false,
    str_contains(botao_copiar_link_pix('https://app.test/pix.php?id=7&t=abc', ''), 'Copiar link Pix</button>'));
confere('classe customizada (action-btn do detalhes)', true,
    str_contains(botao_copiar_link_pix('https://app.test/x', '', 'btn btn-primary action-btn'), 'class="btn btn-primary action-btn"'));

// Portal: um botão que abre duas opções (mensagem completa ou só o link)
$portal = botao_portal_html('https://app.test/portal.php?c=7&t=abc', "Olá!\nLink: https://app.test/portal.php?c=7&t=abc", 'Link do portal');
confere('portal: botão abre menu', true, str_contains($portal, 'data-bs-toggle="dropdown"'));
confere('portal: rótulo do botão', true, str_contains($portal, 'Link do portal'));
confere('portal: opção copia a mensagem completa', true,
    str_contains($portal, 'data-copiar-link="Olá!' . "\n" . 'Link: https://app.test/portal.php?c=7&amp;t=abc"'));
confere('portal: opção copia só o link', true, str_contains($portal, 'data-copiar-link="https://app.test/portal.php?c=7&amp;t=abc"'));
confere('portal: menu não fica cortado dentro da tabela', true, str_contains($portal, 'data-bs-popper-config'));
confere('portal: sem link não mostra nada', '', botao_portal_html('', 'x', 'Portal'));
