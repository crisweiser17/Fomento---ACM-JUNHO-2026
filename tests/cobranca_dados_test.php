<?php
require_once __DIR__ . '/../cobranca_dados.php';

$linhas = [
    ['id' => 1, 'sacado_id' => 10, 'operacao_id' => 100, 'valor_original' => 100.0, 'valor_atual' => 110.0, 'capital' => 90.0, 'dias_atraso' => 40, 'ultima_cobranca' => '2026-12-20 10:00:00'],
    ['id' => 2, 'sacado_id' => 10, 'operacao_id' => 100, 'valor_original' => 100.0, 'valor_atual' => 105.0, 'capital' => 90.0, 'dias_atraso' => 10, 'ultima_cobranca' => null],
    ['id' => 3, 'sacado_id' => 20, 'operacao_id' => 200, 'valor_original' => 500.0, 'valor_atual' => 520.0, 'capital' => 450.0, 'dias_atraso' => 5, 'ultima_cobranca' => '2026-12-21 09:00:00'],
];
$grupos = cobranca_agrupar($linhas, 'sacado_id');
confere('dois devedores', 2, count($grupos));
confere('maior divida primeiro', 20, $grupos[0]['chave']);
confere('soma do valor atual', 215.0, $grupos[1]['total_atual']);
confere('soma do original', 200.0, $grupos[1]['total_original']);
confere('quantidade de parcelas', 2, $grupos[1]['qtd']);
confere('maior atraso do grupo', 40, $grupos[1]['dias_max']);
confere('ultima cobranca e a mais recente', '2026-12-20 10:00:00', $grupos[1]['ultima_cobranca']);
confere('capital somado', 180.0, $grupos[1]['capital']);

confere('faixa 1-30', [1, 30], cobranca_faixa('1-30'));
confere('faixa 90+', [91, null], cobranca_faixa('90+'));
confere('faixa invalida', null, cobranca_faixa('abc'));

confere('nunca cobrado', 'nunca', cobranca_quando(null, '2026-12-22'));
confere('cobrado hoje', 'hoje', cobranca_quando('2026-12-22 08:00:00', '2026-12-22'));
confere('cobrado ontem', 'ontem', cobranca_quando('2026-12-21 08:00:00', '2026-12-22'));
confere('cobrado ha dias', 'há 5 dias', cobranca_quando('2026-12-17 08:00:00', '2026-12-22'));
