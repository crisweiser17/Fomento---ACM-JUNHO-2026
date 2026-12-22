<?php
require_once __DIR__ . '/../pix_cobranca.php';

$seg = 'segredo-de-teste';
$t = pix_assinatura(42, $seg);
confere('assinatura confere', true, pix_assinatura_valida(42, $t, $seg));
confere('assinatura de outro id recusa', false, pix_assinatura_valida(43, $t, $seg));
confere('assinatura adulterada recusa', false, pix_assinatura_valida(42, $t . 'x', $seg));
confere('sem segredo nunca valida', false, pix_assinatura_valida(42, pix_assinatura(42, ''), ''));
confere('link montado', 'https://lcmx.test/pix.php?id=42&t=' . $t, pix_link_com_segredo(42, 'https://lcmx.test/', $seg));

confere('a vencer cobra o valor original', 100.0, pix_valor_a_cobrar(100.0, date('Y-m-d', strtotime('+5 days'))));
confere('vencido cobra corrigido (maior)', true, pix_valor_a_cobrar(100.0, date('Y-m-d', strtotime('-10 days'))) > 100.0);

confere('Em Aberto pode cobrar', true, pix_status_cobravel('Em Aberto'));
confere('Perdido pode cobrar (recuperacao)', true, pix_status_cobravel('Perdido'));
confere('Recebido nao cobra', false, pix_status_cobravel('Recebido'));
confere('Compensado nao cobra', false, pix_status_cobravel('Compensado'));
