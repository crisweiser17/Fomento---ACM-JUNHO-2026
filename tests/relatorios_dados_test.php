<?php
require_once __DIR__ . '/../relatorios_dados.php';

// Banco local (Danilinho) em 23/12/2026: 17 parcelas vencidas, R$ 10.720,00 — o mesmo que Home e Cobrança mostram.
$vencidos = array_map(static fn($l) => ['devedor_id' => $l[0], 'devedor_nome' => 'Devedor ' . $l[0], 'dias_atraso' => $l[1], 'aberto' => $l[2]], [
    [196, 13, 300.0], [130, 9, 300.0], [229, 8, 300.0], [190, 3, 400.0], [316, 3, 380.0], [231, 3, 670.0],
    [24, 3, 670.0], [263, 3, 380.0], [195, 3, 360.0], [131, 3, 360.0], [174, 3, 560.0], [286, 1, 250.0],
    [9, 1, 2200.0], [9, 1, 2200.0], [256, 1, 360.0], [336, 1, 360.0], [128, 1, 670.0],
]);
$atraso = relatorio_resumo_atraso($vencidos);
confere('atraso: bate com Home/Cobranca (10.720,00)', 10720.0, $atraso['total']);
confere('atraso: 17 parcelas de 16 devedores', [17, 16], [$atraso['qtd'], $atraso['devedores_qtd']]);
confere('atraso: faixas na ordem da cobranca, todas presentes', ['1-30' => 10720.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0], $atraso['faixas']);
confere('atraso: maior devedor primeiro, parcelas somadas', [9, 4400.0, 2], [$atraso['devedores'][0]['devedor_id'], $atraso['devedores'][0]['total'], $atraso['devedores'][0]['qtd']]);
confere('atraso: so 5 devedores na lista', 5, count($atraso['devedores']));
confere('atraso: maior atraso do devedor', 13, max(array_column(relatorio_resumo_atraso([$vencidos[0]])['devedores'], 'maior_atraso')));
confere('atraso: carteira em dia', [0.0, 0, 0, []], (function () {
    $v = relatorio_resumo_atraso([]);
    return [$v['total'], $v['qtd'], $v['devedores_qtd'], $v['devedores']];
})());
confere('atraso: 90+ pega 91 dias em diante', 50.0, relatorio_resumo_atraso([['devedor_id' => 1, 'devedor_nome' => 'x', 'dias_atraso' => 91, 'aberto' => 50.0]])['faixas']['90+']);

// Período: "este mês" compara com o mesmo trecho do mês anterior (1 a 23/11), não com novembro inteiro.
confere('este mes: 1 a 31/12', ['2026-12-01', '2026-12-31'], array_slice(array_values(relatorio_periodo('this_month', '2026-12-23')), 0, 2));
confere('este mes: anterior 1 a 23/11', ['2026-11-01', '2026-11-23'], array_slice(array_values(relatorio_periodo('this_month', '2026-12-23')), 2, 2));
confere('este mes em 31/03: anterior para no fim de fevereiro', ['2026-02-01', '2026-02-28'], array_slice(array_values(relatorio_periodo('this_month', '2026-03-31')), 2, 2));
confere('este ano: anterior ate a mesma data do ano passado', ['2025-01-01', '2025-12-23'], array_slice(array_values(relatorio_periodo('this_year', '2026-12-23')), 2, 2));
confere('mes passado: novembro inteiro contra outubro inteiro', ['2026-11-01', '2026-11-30', '2026-10-01', '2026-10-31'], array_values(relatorio_periodo('last_month', '2026-12-23')));
confere('ultimos 30 dias', ['2026-11-23', '2026-12-23', '2026-10-24', '2026-11-22'], array_values(relatorio_periodo('last_30', '2026-12-23')));
confere('tudo: sem filtro', null, relatorio_periodo('all', '2026-12-23'));
confere('periodo desconhecido vira tudo', null, relatorio_periodo('xyz', '2026-12-23'));

// Mês do fechamento: mês corrente compara com o mesmo trecho; mês fechado, com o mês anterior inteiro.
confere('fechamento dez/26 em 23/12: ate hoje x 1 a 23/11', ['2026-12-01', '2026-12-23', '2026-11-01', '2026-11-23'], array_values(relatorio_periodo_mes(12, 2026, '2026-12-23')));
confere('fechamento nov/26: mes inteiro x outubro inteiro', ['2026-11-01', '2026-11-30', '2026-10-01', '2026-10-31'], array_values(relatorio_periodo_mes(11, 2026, '2026-12-23')));
confere('fechamento jan: anterior e dezembro do ano passado', ['2026-12-01', '2026-12-31'], array_slice(array_values(relatorio_periodo_mes(1, 2027, '2027-05-01')), 2, 2));

// Percentuais: base zero não vira divisão por zero.
confere('taxa: 10.720 vencido sobre 223.435,56 na rua', 4.8, round(relatorio_pct(10720.0, 223435.56), 1));
confere('taxa: base zero', 0.0, relatorio_pct(5.0, 0.0));

// Variação contra o período anterior: null quando não há base (a tela mostra "novo"/"sem ref.").
confere('variacao: queda de 50%', -50.0, relatorio_variacao(50.0, 100.0));
confere('variacao: sem base', null, relatorio_variacao(10.0, 0.0));

// Fechamento: cascata do mês.
$f = fechamento_resultado(['recebido' => 82731.0, 'capital' => 40000.0, 'despesas' => 1000.0, 'perdas' => 731.0, 'distribuido' => 30000.0]);
confere('fechamento: lucro bruto = recebido - capital', 42731.0, $f['lucro_bruto']);
confere('fechamento: liquido = bruto - despesas - perdas', 41000.0, $f['lucro_liquido']);
confere('fechamento: retido = liquido - distribuido', 11000.0, $f['lucro_retido']);

// Caixa: sempre desde o início, nunca o lucro do período menos saídas da vida toda.
confere('caixa: lucro total - despesas - distribuido - perdas', 700.0, relatorio_caixa(1000.0, 100.0, 150.0, 50.0));
