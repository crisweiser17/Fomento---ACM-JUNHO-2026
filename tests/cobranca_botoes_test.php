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

// WhatsApp (Z-API): com rótulo na Cobrança/Início; só ícone na tabela de parcelas da operação
$zap = botao_whatsapp('recebivel_id', 5827, '(19) 99657-2765', 'Cobrar com Pix', 131);
confere('whatsapp: envia a parcela pelo form-cobrar', true, str_contains($zap, 'class="d-inline form-cobrar"') && str_contains($zap, 'name="recebivel_id" value="5827"'));
confere('whatsapp: rotulo aparece', true, str_contains($zap, 'Cobrar com Pix</button>'));
$zapIcone = botao_whatsapp('recebivel_id', 5827, '(19) 99657-2765', '', 131, 'btn btn-success action-btn');
confere('whatsapp so icone: classe da tabela', true, str_contains($zapIcone, 'class="btn btn-success action-btn"'));
confere('whatsapp so icone: sem texto no botao', true, str_contains($zapIcone, '<i class="bi bi-whatsapp"></i></button>'));
confere('whatsapp so icone: diz o que faz no title e para leitor de tela', true,
    str_contains($zapIcone, 'title="Enviar cobrança com Pix pelo WhatsApp"') && str_contains($zapIcone, 'aria-label="Enviar cobrança com Pix pelo WhatsApp"'));
$semZap = botao_whatsapp('recebivel_id', 5827, '', '', 131, 'btn btn-success action-btn');
confere('sem whatsapp so icone: leva ao cadastro sem texto', true,
    str_contains($semZap, 'href="form_cliente.php?id=131"') && str_contains($semZap, 'class="btn btn-outline-secondary action-btn"') && !str_contains($semZap, 'Sem WhatsApp</a>'));
