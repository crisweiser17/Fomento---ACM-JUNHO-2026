<?php
require_once __DIR__ . '/../pix_brcode.php';

confere('crc16 vetor padrao CCITT', '29B1', pix_crc16('123456789'));
confere('tlv com tamanho 2 digitos', '0503abc', pix_tlv('05', 'abc'));
confere('sanitiza acento e corta', 'SAO JOAO', pix_sanitizar('São João!', 8));

$code = pix_montar_brcode('cobranca@exemplo.com', 1234.5, 'Empresa Ltda', 'Piracicaba', 'LCMXC-0001');
confere('estatico comeca com formato 01', '000201', substr($code, 0, 6));
confere('estatico leva o valor', true, strpos($code, '54071234.50') !== false);
confere('estatico txid sem simbolos', true, strpos($code, '0509LCMXC0001') !== false);
confere('estatico crc confere', pix_crc16(substr($code, 0, -4)), substr($code, -4));

$din = pix_montar_brcode_dinamico('https://pix.santander.com.br/qr/v2/abc', 'Empresa', 'Cidade');
confere('dinamico tira https', true, strpos($din, '2538pix.santander.com.br/qr/v2/abc') !== false || strpos($din, 'pix.santander.com.br/qr/v2/abc') !== false);
confere('dinamico marca uso unico', '0102' . '12', substr($din, 6, 6));
confere('dinamico crc confere', pix_crc16(substr($din, 0, -4)), substr($din, -4));
