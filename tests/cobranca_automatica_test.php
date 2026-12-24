<?php
require_once __DIR__ . '/../cobranca_automatica.php';

$linkFake = static fn(int $id) => "https://lcmx.test/pix.php?id={$id}";
$base = ['sacado_id' => 6, 'devedor_nome' => 'MARIA SOUZA', 'telefone_cobranca' => '(19) 99888-7777',
    'numero_parcela' => 1, 'total_parcelas' => 3, 'valor_original' => 100.0, 'valor_atual' => 100.0, 'cobrar_sempre' => 0];

$hoje = [array_merge($base, ['id' => 1, 'data_vencimento' => '2026-12-22'])];
$vencidas = [
    array_merge($base, ['id' => 2, 'data_vencimento' => '2026-12-01', 'valor_atual' => 110.0]),
    array_merge($base, ['id' => 3, 'data_vencimento' => '2026-12-10', 'numero_parcela' => 2, 'valor_atual' => 105.0]),
    array_merge($base, ['id' => 4, 'sacado_id' => 9, 'devedor_nome' => 'JOSE', 'telefone_cobranca' => '123', 'data_vencimento' => '2026-12-05']),
];

$plano = cobranca_planejar_avisos($hoje, $vencidas, true, 'LCMX', $linkFake, '2026-12-22');
confere('vence hoje gera 1 aviso', 'vencimento', $plano[0]['tipo']);
confere('aviso de hoje leva o link', true, strpos($plano[0]['mensagem'], 'id=1') !== false);
confere('telefone normalizado', '5519998887777', $plano[0]['telefone']);
confere('vencidas do mesmo cliente viram 1 mensagem', 1, count(array_filter($plano, static fn($e) => $e['tipo'] === 'atraso')));
$atraso = array_values(array_filter($plano, static fn($e) => $e['tipo'] === 'atraso'))[0];
confere('mensagem de atraso marca as 2 parcelas', [2, 3], $atraso['ids']);
confere('telefone invalido fica de fora', 2, count($plano));

$semAuto = cobranca_planejar_avisos($hoje, $vencidas, false, 'LCMX', $linkFake, '2026-12-22');
confere('sem automatica, vencidas nao saem', 1, count($semAuto));

$forcada = $vencidas;
$forcada[0]['cobrar_sempre'] = 1;
$plano2 = cobranca_planejar_avisos([], $forcada, false, 'LCMX', $linkFake, '2026-12-22');
confere('cobrar_sempre fura o interruptor so daquela parcela', [2], $plano2[0]['ids']);

confere('antes das 6h nao envia', false, cobranca_horario_permitido('05:59'));
confere('6h envia', true, cobranca_horario_permitido('06:00'));
confere('depois das 20h nao envia', false, cobranca_horario_permitido('20:00'));

confere('horario de inicio configurado: antes nao envia', false, cobranca_horario_permitido('07:59', '08:00'));
confere('horario de inicio configurado: na hora envia', true, cobranca_horario_permitido('08:00', '08:00'));

confere('lista de dias limpa, ordena e tira repetidos', [1, 3, 5, 10], cobranca_dias_lista(' 5, 1,3 ;x, 3, 0, -2, 10'));
confere('lista vazia', [], cobranca_dias_lista(''));

// Escalonado 1, 3, 5: vencida em 01/12
$dias = [1, 3, 5];
confere('dia 1 sem aviso: cobra', true, cobranca_passo_pendente('2026-12-01', null, '2026-12-02', $dias));
confere('dia 2 ja avisado no dia 1: espera', false, cobranca_passo_pendente('2026-12-01', '2026-12-02', '2026-12-03', $dias));
confere('dia 3: cobra', true, cobranca_passo_pendente('2026-12-01', '2026-12-02', '2026-12-04', $dias));
confere('dia 4 perdeu o dia 3 (servidor fora): recupera', true, cobranca_passo_pendente('2026-12-01', '2026-12-02', '2026-12-05', $dias));
confere('depois do ultimo dia ja avisado: para', false, cobranca_passo_pendente('2026-12-01', '2026-12-06', '2026-12-20', $dias));

// Cliente 6: parcela 2 (venc 01/12, avisada 20/12) e 3 (venc 10/12, avisada 20/12); hoje 22/12
$esc = $vencidas;
$esc[0]['data_alerta'] = '2026-12-20';
$esc[1]['data_alerta'] = '2026-12-20';
$planoEsc = cobranca_planejar_avisos([], $esc, true, 'LCMX', $linkFake, '2026-12-22', [1, 3, 5, 10, 15]);
confere('escalonado: nenhum passo vencido, nada sai', 0, count($planoEsc));
$esc[1]['data_alerta'] = '2026-12-14'; // parcela 3 no dia 12 de atraso, passo 10 nao avisado
$planoEsc = cobranca_planejar_avisos([], $esc, true, 'LCMX', $linkFake, '2026-12-22', [1, 3, 5, 10, 15]);
confere('escalonado: uma parcela no passo leva todas do cliente na mesma mensagem', [2, 3], $planoEsc[0]['ids'] ?? null);

// Dia útil: vencimento no fim de semana só conta atraso a partir da segunda
confere('dia util: sabado vira segunda', '2026-12-28', cobranca_dia_util('2026-12-26'));
confere('dia util: domingo vira segunda', '2026-12-28', cobranca_dia_util('2026-12-27'));
confere('dia util: dia de semana fica igual', '2026-12-24', cobranca_dia_util('2026-12-24'));
$sabado = [array_merge($base, ['id' => 7, 'data_vencimento' => '2026-12-26'])];
confere('vencida no sabado: domingo ainda nao cobra', 0, count(cobranca_planejar_avisos([], $sabado, true, 'LCMX', $linkFake, '2026-12-27')));
confere('vencida no sabado: segunda ainda nao cobra (vence de fato na segunda)', 0, count(cobranca_planejar_avisos([], $sabado, true, 'LCMX', $linkFake, '2026-12-28')));
confere('vencida no sabado: terca cobra', [7], cobranca_planejar_avisos([], $sabado, true, 'LCMX', $linkFake, '2026-12-29')[0]['ids'] ?? null);
confere('escalonado conta o dia 1 a partir da segunda', false, cobranca_passo_pendente(cobranca_dia_util('2026-12-26'), null, '2026-12-28', [1, 3]));
confere('escalonado: terca e o dia 1', [7], cobranca_planejar_avisos([], $sabado, true, 'LCMX', $linkFake, '2026-12-29', [1, 3])[0]['ids'] ?? null);

// Lembrete na véspera: 1 por parcela, texto de lembrete com a data, sai mesmo com a cobrança automática desligada
$amanha = [array_merge($base, ['id' => 8, 'data_vencimento' => '2026-12-23'])];
$planoVespera = cobranca_planejar_avisos([], [], false, 'LCMX', $linkFake, '2026-12-22', [], $amanha);
confere('vespera: gera aviso', 'vespera', $planoVespera[0]['tipo'] ?? null);
confere('vespera: texto de lembrete com a data', true, str_contains($planoVespera[0]['mensagem'] ?? '', 'Lembrete da LCMX: a parcela 1/3 vence dia 23/12.'));
confere('vespera: leva o link', true, str_contains($planoVespera[0]['mensagem'] ?? '', 'id=8'));
