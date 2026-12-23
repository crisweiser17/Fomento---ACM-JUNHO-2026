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
