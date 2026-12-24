<?php
require_once __DIR__ . '/../home_dados.php';

// Carteira real do banco local em 22/12/2026: 12 parcelas vencidas de 4 devedores.
$vencidos = [
    ['id' => 25, 'sacado_id' => 1, 'operacao_id' => 8, 'valor_original' => 1020.01, 'valor_atual' => 1130.51, 'dias_atraso' => 265],
    ['id' => 35, 'sacado_id' => 1, 'operacao_id' => 9, 'valor_original' => 1500.0, 'valor_atual' => 1654.5, 'dias_atraso' => 249],
    ['id' => 26, 'sacado_id' => 1, 'operacao_id' => 8, 'valor_original' => 1020.01, 'valor_atual' => 1120.31, 'dias_atraso' => 235],
    ['id' => 4, 'sacado_id' => 2, 'operacao_id' => 3, 'valor_original' => 35000.0, 'valor_atual' => 38406.67, 'dias_atraso' => 232],
    ['id' => 7, 'sacado_id' => 2, 'operacao_id' => 4, 'valor_original' => 2700.0, 'valor_atual' => 2961.9, 'dias_atraso' => 231],
    ['id' => 8, 'sacado_id' => 2, 'operacao_id' => 4, 'valor_original' => 3520.0, 'valor_atual' => 3861.44, 'dias_atraso' => 231],
    ['id' => 67, 'sacado_id' => 3, 'operacao_id' => 14, 'valor_original' => 11650.0, 'valor_atual' => 12496.57, 'dias_atraso' => 158],
    ['id' => 68, 'sacado_id' => 3, 'operacao_id' => 14, 'valor_original' => 11650.0, 'valor_atual' => 12376.18, 'dias_atraso' => 127],
    ['id' => 66, 'sacado_id' => 4, 'operacao_id' => 13, 'valor_original' => 7998.0, 'valor_atual' => 8461.88, 'dias_atraso' => 114],
    ['id' => 69, 'sacado_id' => 3, 'operacao_id' => 14, 'valor_original' => 11650.0, 'valor_atual' => 12255.8, 'dias_atraso' => 96],
    ['id' => 70, 'sacado_id' => 3, 'operacao_id' => 14, 'valor_original' => 11650.0, 'valor_atual' => 12139.3, 'dias_atraso' => 66],
    ['id' => 71, 'sacado_id' => 3, 'operacao_id' => 14, 'valor_original' => 11650.0, 'valor_atual' => 12018.92, 'dias_atraso' => 35],
];
$vencendo = [
    ['id' => 80, 'data_vencimento' => '2026-12-22', 'valor_aberto' => 2450.0],
    ['id' => 81, 'data_vencimento' => '2026-12-23', 'valor_aberto' => 8900.0],
    ['id' => 82, 'data_vencimento' => '2026-12-26', 'valor_aberto' => 14200.0],
];

$r = home_resumo($vencidos, $vencendo, '2026-12-22');
confere('atrasado: soma com juros de hoje', 118883.98, round($r['atrasado']['total'], 2));
confere('atrasado: 12 parcelas', 12, $r['atrasado']['qtd']);
confere('atrasado: 4 devedores', 4, count($r['atrasado']['devedores']));
confere('atrasado: maior divida primeiro (LA SOARES)', 3, $r['atrasado']['devedores'][0]['chave']);
confere('atrasado: LA SOARES deve 61.286,77', 61286.77, round($r['atrasado']['devedores'][0]['total_atual'], 2));
confere('atrasado: operacoes do devedor sem repetir', [3, 4], home_operacoes_do_grupo($r['atrasado']['devedores'][1]));
confere('faixas: so as que tem parcela', ['31-60' => 1, '61-90' => 1, '90+' => 10], $r['atrasado']['faixas']);
confere('semana: total', 25550.0, $r['semana']['total']);
confere('semana: 3 parcelas, 1 hoje', [3, 1], [$r['semana']['qtd'], $r['semana']['hoje']]);

$vazio = home_resumo([], [], '2026-12-22');
confere('carteira em dia: nada atrasado', [0.0, 0, []], [$vazio['atrasado']['total'], $vazio['atrasado']['qtd'], $vazio['atrasado']['faixas']]);

confere('dia relativo: hoje', 'Hoje', home_dia_relativo('2026-12-22', '2026-12-22'));
confere('dia relativo: amanha', 'Amanhã', home_dia_relativo('2026-12-23', '2026-12-22'));
confere('dia relativo: dia da semana', 'sáb 26/12', home_dia_relativo('2026-12-26', '2026-12-22'));
confere('dia relativo: ontem (ultimos recebimentos)', 'Ontem', home_dia_relativo('2026-12-21', '2026-12-22'));
confere('dia relativo: dia passado', 'sex 18/12', home_dia_relativo('2026-12-18', '2026-12-22'));
confere('dia relativo: aceita data com hora', 'Ontem', home_dia_relativo('2026-12-21 00:00:00', '2026-12-22'));
