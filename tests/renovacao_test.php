<?php
require_once __DIR__ . '/../funcoes_renovacao.php';

$hoje = date('Y-m-d');
$em30 = date('Y-m-d', strtotime('+30 days'));
$em60 = date('Y-m-d', strtotime('+60 days'));
$ha10 = date('Y-m-d', strtotime('-10 days'));

// A vencer: desconta os juros futuros à taxa da operação antiga.
confere('vence em 30 dias a 5,5%: 1000/1,055', 947.87, renovacao_saldo_parcela(1000.0, $em30, 0.055, $hoje));
confere('vence em 60 dias: desconta 2 meses', round(1000 / (1.055 ** 2), 2), renovacao_saldo_parcela(1000.0, $em60, 0.055, $hoje));
confere('vence hoje: valor cheio', 1000.0, renovacao_saldo_parcela(1000.0, $hoje, 0.055, $hoje));
confere('taxa zero: valor cheio', 1000.0, renovacao_saldo_parcela(1000.0, $em30, 0.0, $hoje));

// Vencida: multa + juros de atraso (mesma regra do resto do sistema).
$corrigido = (float) calcularValorCorrigido(1000.0, $ha10)['valor_corrigido'];
confere('vencida usa o valor corrigido', $corrigido, renovacao_saldo_parcela(1000.0, $ha10, 0.055, $hoje));
confere('vencida custa mais que a face', true, $corrigido > 1000.0);

// Liberação: novo empréstimo precisa cobrir o abatimento.
confere('liberado = novo - abatimento', [3052.13, null], renovacao_valor_liberado(4000.0, 947.87));
confere('abatimento maior que o novo e recusado', true, is_string(renovacao_valor_liberado(900.0, 947.87)[1]));
confere('abatimento igual ao novo e recusado', true, is_string(renovacao_valor_liberado(947.87, 947.87)[1]));
