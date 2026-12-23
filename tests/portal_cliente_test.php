<?php
require_once __DIR__ . '/../portal_cliente.php';

// Link assinado
$seg = 'segredo-de-teste';
$t = portal_assinatura(324, $seg);
confere('portal: assinatura confere', true, portal_assinatura_valida(324, $t, $seg));
confere('portal: assinatura de outro cliente recusa', false, portal_assinatura_valida(325, $t, $seg));
confere('portal: assinatura adulterada recusa', false, portal_assinatura_valida(324, $t . 'x', $seg));
confere('portal: sem segredo nunca valida', false, portal_assinatura_valida(324, portal_assinatura(324, ''), ''));
confere('portal: token do Pix (recebível 324) não abre o portal do cliente 324', false,
    portal_assinatura_valida(324, pix_assinatura(324, $seg), $seg));
confere('portal: link montado', 'https://lcmx.test/portal.php?c=324&t=' . $t, portal_link_com_segredo(324, 'https://lcmx.test/', $seg));
confere('portal: desligado por padrão', false, portal_ligado([]));
confere('portal: ligado na configuração', true, portal_ligado(['portal_cliente' => true]));

// Montagem da página: caso da Milene (hoje 23/12/2026)
$hoje = '2026-12-23';
$linhas = [
    ['id' => 6122, 'venc' => '2027-01-25', 'valor' => 100.0, 'juros' => 0.0, 'parcial' => 0.0],
    ['id' => 5222, 'venc' => '2026-11-20', 'valor' => 302.18, 'juros' => 12.18, 'parcial' => 0.0],
    ['id' => 6121, 'venc' => '2026-12-25', 'valor' => 100.0, 'juros' => 0.0, 'parcial' => 0.0],
    ['id' => 5223, 'venc' => '2026-12-20', 'valor' => 200.0, 'juros' => 0.0, 'parcial' => 90.0],
    ['id' => 5224, 'venc' => '2027-01-20', 'valor' => 290.0, 'juros' => 0.0, 'parcial' => 0.0],
];
$p = portal_montar($linhas, $hoje);
confere('portal: atrasadas viram os cartões grandes, mais antiga primeiro', [5222, 5223], array_column($p['cartoes'], 'id'));
confere('portal: título conta as atrasadas', 'Você tem 2 parcelas atrasadas', $p['titulo']);
confere('portal: o resto vai para a lista por data', [6121, 5224, 6122], array_column($p['lista'], 'id'));
confere('portal: falta pagar soma o valor de hoje de tudo', 992.18, round($p['falta'], 2));
confere('portal: cartão marca atraso', true, $p['cartoes'][0]['atrasada']);
confere('portal: lista marca a futura como em dia', false, $p['lista'][0]['atrasada']);

$emDia = portal_montar(array_slice($linhas, 0, 1), $hoje);
confere('portal: em dia, a próxima vira o cartão', [6122], array_column($emDia['cartoes'], 'id'));
confere('portal: em dia, título da próxima', 'Sua próxima parcela', $emDia['titulo']);

$uma = portal_montar([$linhas[1]], $hoje);
confere('portal: uma atrasada no singular', 'Você tem 1 parcela atrasada', $uma['titulo']);

$muitas = portal_montar(array_map(fn($i) => ['id' => $i, 'venc' => "2026-0{$i}-10", 'valor' => 10.0, 'juros' => 0.0, 'parcial' => 0.0], range(1, 5)), $hoje);
confere('portal: no máximo 3 cartões grandes', [1, 2, 3], array_column($muitas['cartoes'], 'id'));
confere('portal: atrasadas que sobram abrem a lista', [4, 5], array_column($muitas['lista'], 'id'));
confere('portal: título conta todas as atrasadas', 'Você tem 5 parcelas atrasadas', $muitas['titulo']);

$vazio = portal_montar([], $hoje);
confere('portal: sem parcelas, nada a pagar', [[], [], 0.0], [$vazio['cartoes'], $vazio['lista'], $vazio['falta']]);

// Mensagem que acompanha o link
$msg = mensagem_portal_cliente('MILENE CAROLINE XAVIER', 'LCMX', 'https://lcmx.test/portal.php?c=324&t=abc');
confere('portal: mensagem cumprimenta pelo primeiro nome', 0, strpos($msg, 'Olá, Milene!'));
confere('portal: mensagem diz a empresa', true, strpos($msg, 'LCMX') !== false);
confere('portal: mensagem leva o link', true, strpos($msg, 'https://lcmx.test/portal.php?c=324&t=abc') !== false);
confere('portal: mensagem pede para guardar o link', true, stripos($msg, 'guarde este link') !== false);
