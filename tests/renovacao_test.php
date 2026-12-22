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

// Regra escolhida em Configurações (renovacao_abatimento): 'cheio' abate a parcela a vencer pelo valor dela.
confere('valor cheio: a vencer entra pela face', 1000.0, renovacao_saldo_parcela(1000.0, $em30, 0.055, $hoje, 'cheio'));
confere('valor cheio: vencida continua com multa e juros', $corrigido, renovacao_saldo_parcela(1000.0, $ha10, 0.055, $hoje, 'cheio'));
confere('valor presente explícito', 947.87, renovacao_saldo_parcela(1000.0, $em30, 0.055, $hoje, 'presente'));
confere('modo desconhecido vira cheio', 'cheio', renovacao_modo_valido('xpto'));
confere('modo presente aceito', 'presente', renovacao_modo_valido('presente'));

// Parcela quitada na renovação: a diferença face × valor abatido vai para o lucro da operação ANTIGA.
confere('renovação com desconto tira do lucro da antiga', -50.46, recebiveis_ajuste_lucro('Compensado', 509.54, 560.0));
confere('renovação de vencida com multa soma no lucro da antiga', 7.44, recebiveis_ajuste_lucro('Compensado', 367.44, 360.0));
confere('compensação sem valor recebido não mexe', 0.0, recebiveis_ajuste_lucro('Compensado', null, 560.0));
