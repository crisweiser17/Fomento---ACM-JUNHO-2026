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
$msg = mensagem_cobranca_parcela($parcela, '2026-12-22');
confere('parcela: saudacao com primeiro nome', true, strpos($msg, 'Olá, Alesandro!') === 0);
confere('parcela: numero e vencimento', true, strpos($msg, 'parcela 2/3') !== false && strpos($msg, '01/04/2026') !== false);
confere('parcela: valor atualizado', true, strpos($msg, 'R$ 1.130,51') !== false);
confere('parcela: explica multa e juros', true, strpos($msg, 'R$ 1.020,01') !== false);
confere('parcela: leva o codigo pix', true, strpos($msg, '000201PIXCODE') !== false);
confere('parcela: leva o link', true, strpos($msg, 'https://lcmx.test/pix.php?id=25&t=abc') !== false);
confere('parcela: nome da empresa', true, strpos($msg, 'LCMX LTDA') !== false);

$hoje = mensagem_cobranca_parcela(array_merge($parcela, ['vencimento' => '2026-12-22', 'valor_atual' => 1020.01]), '2026-12-22');
confere('vence hoje: fala "vence hoje"', true, strpos($hoje, 'vence hoje') !== false);
confere('vence hoje: nao fala de multa', false, strpos($hoje, 'multa') !== false);

$semPix = mensagem_cobranca_parcela(array_merge($parcela, ['copia_cola' => '', 'link' => '']), '2026-12-22');
confere('sem pix: nao deixa bloco vazio', false, strpos($semPix, 'copie o código') !== false);

$cliente = mensagem_cobranca_cliente('ALESANDRO DA ROCHA', 'LCMX LTDA', [
    ['numero' => 2, 'total' => 3, 'vencimento' => '2026-04-01', 'valor_atual' => 1130.51, 'link' => 'https://lcmx.test/pix.php?id=25&t=a'],
    ['numero' => 3, 'total' => 3, 'vencimento' => '2026-05-01', 'valor_atual' => 1100.00, 'link' => 'https://lcmx.test/pix.php?id=26&t=b'],
]);
confere('cliente: total somado', true, strpos($cliente, 'R$ 2.230,51') !== false);
confere('cliente: lista as duas parcelas', true, strpos($cliente, '2/3') !== false && strpos($cliente, '3/3') !== false);
confere('cliente: link de cada parcela', true, strpos($cliente, 'id=25') !== false && strpos($cliente, 'id=26') !== false);

// Vencidas: cada parcela leva o link do Pix para clicar e pagar.
$msgVencidas = mensagem_cobranca_cliente('GUSTAVO HENRIQUE', 'LCMX LTDA', [
    ['numero' => 3, 'total' => 8, 'vencimento' => '2026-12-20', 'valor_atual' => 670.0, 'link' => 'https://app/pix.php?id=5&t=x'],
]);
confere('vencidas: link do Pix na parcela', true, str_contains($msgVencidas, "Pagar pelo Pix: https://app/pix.php?id=5&t=x"));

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
