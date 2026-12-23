<?php
require_once __DIR__ . '/../cobranca_mensagens.php';

confere('primeiro nome em caixa alta vira nome', 'Alesandro', primeiro_nome('ALESANDRO DA ROCHA'));
confere('primeiro nome com acento', 'Ângela', primeiro_nome('  ÂNGELA maria '));
confere('primeiro nome vazio', '', primeiro_nome(''));
confere('moeda pt-BR', 'R$ 1.130,51', moeda_br(1130.505));

$parcela = [
    'nome' => 'ALESANDRO DA ROCHA', 'empresa' => 'LCMX LTDA',
    'numero' => 2, 'total' => 3, 'vencimento' => '2026-04-01',
    'valor_original' => 1020.01, 'valor_atual' => 1130.51,
    'copia_cola' => '000201PIXCODE', 'link' => 'https://lcmx.test/pix.php?id=25&t=abc',
];
// Textos aprovados em 23/12/2026: curtos, sem "Tudo bem?" nem "Se já pagou".
$msg = mensagem_cobranca_parcela($parcela, '2026-12-22');
confere('vencida: texto aprovado', "Oi, Alesandro! A parcela 2/3 com a LCMX LTDA venceu dia 01/04 e ainda está em aberto.\n"
    . "Valor hoje: R\$ 1.130,51 (R\$ 1.020,01 + multa e juros).\n\n"
    . "Pix copia e cola:\n000201PIXCODE\n\nOu pague pelo link: https://lcmx.test/pix.php?id=25&t=abc", $msg);

$futura = mensagem_cobranca_parcela(array_merge($parcela, ['vencimento' => '2026-12-28', 'valor_atual' => 1020.01]), '2026-12-22');
confere('lembrete: texto aprovado', "Oi, Alesandro! Lembrete da LCMX LTDA: a parcela 2/3 vence dia 28/12. Valor: R\$ 1.020,01.\n\n"
    . "Pix copia e cola:\n000201PIXCODE\n\nOu pague pelo link: https://lcmx.test/pix.php?id=25&t=abc", $futura);

$hoje = mensagem_cobranca_parcela(array_merge($parcela, ['vencimento' => '2026-12-22', 'valor_atual' => 1020.01, 'copia_cola' => '']), '2026-12-22');
confere('vence hoje (aviso automático, só link): texto aprovado', "Oi, Alesandro! A parcela 2/3 com a LCMX LTDA vence hoje. Valor: R\$ 1.020,01.\n\n"
    . "Pague pelo link: https://lcmx.test/pix.php?id=25&t=abc", $hoje);

$semJuros = mensagem_cobranca_parcela(array_merge($parcela, ['valor_atual' => 1020.01]), '2026-12-22');
confere('vencida sem acréscimo: não fala de multa', false, str_contains($semJuros, 'multa'));

$semPix = mensagem_cobranca_parcela(array_merge($parcela, ['copia_cola' => '', 'link' => '']), '2026-12-22');
confere('sem pix: termina no valor', true, str_ends_with($semPix, 'multa e juros).'));

$semNome = mensagem_cobranca_parcela(array_merge($parcela, ['nome' => '', 'empresa' => '', 'vencimento' => '2026-12-28']), '2026-12-22');
confere('sem nome e sem empresa', true, str_starts_with($semNome, 'Oi! Lembrete: a parcela 2/3 vence dia 28/12.'));

$cliente = mensagem_cobranca_cliente('ALESANDRO DA ROCHA', 'LCMX LTDA', [
    ['numero' => 2, 'total' => 3, 'vencimento' => '2026-04-01', 'valor_original' => 1020.01, 'valor_atual' => 1130.51, 'link' => 'https://lcmx.test/pix.php?id=25&t=a'],
    ['numero' => 3, 'total' => 3, 'vencimento' => '2026-05-01', 'valor_atual' => 1100.00, 'link' => 'https://lcmx.test/pix.php?id=26&t=b'],
]);
confere('resumo: texto aprovado', "Oi, Alesandro! Você tem parcelas em aberto com a LCMX LTDA:\n\n"
    . "• 2/3, venceu 01/04: R\$ 1.130,51\n  https://lcmx.test/pix.php?id=25&t=a\n"
    . "• 3/3, venceu 01/05: R\$ 1.100,00\n  https://lcmx.test/pix.php?id=26&t=b\n\n"
    . "Total hoje: R\$ 2.230,51 (com multa e juros). Cada link abre o Pix da parcela.", $cliente);

$resumoSemLink = mensagem_cobranca_cliente('', '', [['numero' => 1, 'total' => 2, 'vencimento' => '2026-12-01', 'valor_original' => 9.0, 'valor_atual' => 10.0, 'link' => '']]);
confere('resumo sem link: não promete link', "Oi! Você tem parcelas em aberto:\n\n• 1/2, venceu 01/12: R\$ 10,00\n\nTotal hoje: R\$ 10,00 (com multa e juros).", $resumoSemLink);

// Multa e juros zerados em Configurações: não dizer que tem acréscimo.
$resumoSemJuros = mensagem_cobranca_cliente('', '', [['numero' => 1, 'total' => 2, 'vencimento' => '2026-12-01', 'valor_original' => 10.0, 'valor_atual' => 10.0, 'link' => 'https://x']]);
confere('resumo sem acréscimo: sem "multa e juros"', true, str_ends_with($resumoSemJuros, 'Total hoje: R$ 10,00. Cada link abre o Pix da parcela.'));

// Nome nas cobranças: apelido de Configurações; em branco cai na razão social.
confere('nome cobrança: apelido', 'LCMX Cred', nome_empresa_cobranca(['empresa_nome_cobranca' => ' LCMX Cred ', 'empresa_razao_social' => 'LCMX LTDA']));
confere('nome cobrança: vazio usa razão social', 'LCMX LTDA', nome_empresa_cobranca(['empresa_nome_cobranca' => '  ', 'empresa_razao_social' => 'LCMX LTDA']));
confere('nome cobrança: sem config', '', nome_empresa_cobranca([]));

// Retorno do envio pelo botão Cobrar (Z-API)
confere('200 = enviado com o nome', ['ok' => true, 'msg' => 'Cobrança enviada no WhatsApp para Maria.'],
    cobranca_resultado_envio(['http_code' => 200, 'body' => '{}', 'error' => null], 'MARIA SOUZA'));
confere('erro HTTP diz o código', ['ok' => false, 'msg' => 'O WhatsApp recusou o envio (HTTP 400). Confira a linha em Configurações.'],
    cobranca_resultado_envio(['http_code' => 400, 'body' => 'x', 'error' => null], 'MARIA'));
confere('sem resposta = sem conexão', ['ok' => false, 'msg' => 'Não foi possível falar com o WhatsApp agora. Tente de novo em instantes.'],
    cobranca_resultado_envio(['http_code' => 0, 'body' => '', 'error' => 'timeout'], 'MARIA'));
confere('nome que não começa com letra não vira saudação', '', primeiro_nome('(cliente apagado)'));
