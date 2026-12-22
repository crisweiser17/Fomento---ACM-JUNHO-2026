<?php
require_once __DIR__ . '/../santander_pix.php';

confere('txid v1 tem 26 chars', 26, strlen(santander_pix_txid(123)));
confere('txid v1 prefixo LCMXC (nao colide com XCRED do Danilinho)', 'LCMXC000000000000000000123', santander_pix_txid(123));
confere('txid v2 versionado', 'LCMXCV02000000000000000123', santander_pix_txid(123, 2));
confere('txid v2 tem 26 chars', 26, strlen(santander_pix_txid(123, 2)));
confere('id do txid v1', 123, santander_pix_id_do_txid('LCMXC000000000000000000123'));
confere('id do txid v2', 123, santander_pix_id_do_txid('LCMXCV02000000000000000123'));
confere('txid do Danilinho e ignorado', null, santander_pix_id_do_txid('XCRED000000000000000000123'));
confere('txid lixo e ignorado', null, santander_pix_id_do_txid('LCMXCabc'));

$agora = date('c');
$ok = ['status' => 'CONCLUIDA', 'valor' => ['original' => '110.50'], 'pix' => [['endToEndId' => 'E123', 'valor' => '110.50', 'horario' => $agora]]];
confere('pagamento valido', [true, 'E123', ''], pix_pagamento_valido($ok, 72));
confere('ativa nao e pagamento', false, pix_pagamento_valido(['status' => 'ATIVA'], 72)[0]);
confere('sem pix[] recusa', false, pix_pagamento_valido(['status' => 'CONCLUIDA', 'valor' => ['original' => '1']], 72)[0]);

$parcial = $ok; $parcial['pix'][0]['valor'] = '50.00';
confere('valor diferente recusa', false, pix_pagamento_valido($parcial, 72)[0]);

$velho = $ok; $velho['pix'][0]['horario'] = date('c', time() - 100 * 3600);
confere('pagamento antigo recusa', false, pix_pagamento_valido($velho, 72)[0]);
confere('janela 0 desliga checagem de idade', true, pix_pagamento_valido($velho, 0)[0]);

$semE2e = $ok; $semE2e['pix'][0]['endToEndId'] = '';
confere('sem e2e recusa', false, pix_pagamento_valido($semE2e, 72)[0]);

confere('nao configurado sem credencial', false, santander_pix_configurado(['client_id' => '', 'client_secret' => '', 'chave' => 'x', 'cert_path' => '', 'cert_type' => 'P12', 'key_path' => ''])[0]);
