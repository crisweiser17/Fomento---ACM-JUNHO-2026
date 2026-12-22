<?php
require_once __DIR__ . '/../whatsapp_helpers.php';

confere('celular com mascara ganha 55', '5519998887777', whatsapp_telefone_envio('(19) 99888-7777'));
confere('fixo com mascara ganha 55', '551933334444', whatsapp_telefone_envio('(19) 3333-4444'));
confere('ja com 55 nao duplica', '5519998887777', whatsapp_telefone_envio('+55 19 99888-7777'));
confere('55 sem + tambem nao duplica', '5519998887777', whatsapp_telefone_envio('5519998887777'));
confere('internacional com + fica como veio', '16195529912', whatsapp_telefone_envio('+1 619 552 9912'));
confere('curto demais e invalido', '', whatsapp_telefone_envio('99888-7777'));
confere('vazio e invalido', '', whatsapp_telefone_envio(null));

confere('link sem mensagem', 'https://wa.me/5519998887777', link_whatsapp('(19) 99888-7777'));
confere('link com mensagem codificada', 'https://wa.me/5519998887777?text=Ol%C3%A1%20Jo%C3%A3o%0AR%24%2010',
    link_whatsapp('(19) 99888-7777', "Olá João\nR$ 10"));
confere('telefone invalido nao gera link', '', link_whatsapp('123', 'oi'));

confere('instagram com @', 'https://instagram.com/fulano.silva', link_instagram('@fulano.silva'));
confere('instagram sem @', 'https://instagram.com/fulano', link_instagram('fulano'));
confere('instagram url completa vira usuario', 'https://instagram.com/fulano', link_instagram('https://www.instagram.com/fulano/'));
confere('outra rede (url) fica como veio', 'https://facebook.com/fulano', link_instagram('https://facebook.com/fulano'));
confere('vazio nao gera link', '', link_instagram('  '));

confere('formata celular', '(19) 99888-7777', telefone_formatado('19998887777'));
confere('formata fixo', '(19) 3333-4444', telefone_formatado('1933334444'));
confere('ja mascarado fica igual', '(19) 3333-4444', telefone_formatado('(19) 3333-4444'));
confere('fora do padrao volta como veio', '+1 619 552', telefone_formatado('+1 619 552'));
confere('vazio', '', telefone_formatado(null));
