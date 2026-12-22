<?php
require_once __DIR__ . '/../operacoes_dados.php';

// Linhas como operacoes_buscar() devolve (PDO traz SUM/decimal como string). Banco local em 22/12/2026.
function op_linha(array $l): array
{
    return $l + [
        'cedente_id' => null, 'cliente_id' => null, 'cliente_nome' => null, 'tipo_operacao' => 'antecipacao',
        'data_operacao' => '2026-01-01 00:00:00', 'taxa_mensal' => '0.0550',
        'total_original_calc' => null, 'total_liquido_pago_calc' => '0', 'total_lucro_liquido_calc' => null,
        'n_parcelas' => '0', 'n_pagas' => '0', 'n_abertas' => '0', 'n_atrasadas' => '0', 'n_problema' => '0', 'n_perdidas' => '0',
        'primeira_atrasada' => null, 'proxima' => null, 'falta_receber' => null, 'atrasado' => null,
    ];
}

$hoje = '2026-12-22';
$reais = array_map('op_linha', [
    ['id' => 14, 'cliente_id' => 4, 'cliente_nome' => 'RAVMAQ COMERCIAL LTDA', 'data_operacao' => '2026-06-25 00:00:00', 'taxa_mensal' => '0.0500',
     'total_original_calc' => '58250.00', 'total_liquido_pago_calc' => '50750.53', 'total_lucro_liquido_calc' => '7278.12',
     'n_parcelas' => '5', 'n_abertas' => '5', 'n_atrasadas' => '5', 'primeira_atrasada' => '2026-07-17', 'falta_receber' => '58250.00', 'atrasado' => '58250.00'],
    ['id' => 13, 'cliente_id' => 7, 'cliente_nome' => 'R&G COMÉRCIO DE ARTIGOS INFANTIS LTDA', 'tipo_operacao' => 'emprestimo', 'data_operacao' => '2026-04-28 00:00:00',
     'total_original_calc' => '7998.00', 'total_liquido_pago_calc' => '6141.18', 'total_lucro_liquido_calc' => '1856.82',
     'n_parcelas' => '1', 'n_abertas' => '1', 'n_atrasadas' => '1', 'primeira_atrasada' => '2026-08-30', 'falta_receber' => '7998.00', 'atrasado' => '7998.00'],
    ['id' => 12, 'tipo_operacao' => 'emprestimo', 'data_operacao' => '2026-04-23 00:00:00', 'total_liquido_pago_calc' => '10810.00'],
    ['id' => 11, 'tipo_operacao' => 'emprestimo', 'data_operacao' => '2026-04-14 00:00:00', 'total_liquido_pago_calc' => '18000.00'],
    ['id' => 10, 'cliente_id' => 6, 'cliente_nome' => 'ANA CATARINA SPEGIORIN FORASTIERI', 'tipo_operacao' => 'emprestimo', 'data_operacao' => '2026-03-31 00:00:00',
     'total_original_calc' => '1500.00', 'total_liquido_pago_calc' => '1444.82', 'total_lucro_liquido_calc' => '55.18', 'n_parcelas' => '1', 'n_pagas' => '1'],
    ['id' => 9, 'cliente_id' => 5, 'cliente_nome' => 'ALESANDRO DA ROCHA', 'tipo_operacao' => 'emprestimo', 'data_operacao' => '2026-02-06 00:00:00',
     'total_original_calc' => '3000.00', 'total_liquido_pago_calc' => '2722.99', 'total_lucro_liquido_calc' => '277.01',
     'n_parcelas' => '2', 'n_pagas' => '1', 'n_abertas' => '1', 'n_atrasadas' => '1', 'primeira_atrasada' => '2026-04-17', 'falta_receber' => '1500.00', 'atrasado' => '1500.00'],
    ['id' => 8, 'cliente_id' => 5, 'cliente_nome' => 'ALESANDRO DA ROCHA', 'tipo_operacao' => 'emprestimo', 'data_operacao' => '2026-02-13 00:00:00',
     'total_original_calc' => '3060.03', 'total_liquido_pago_calc' => '2818.28', 'total_lucro_liquido_calc' => '241.75',
     'n_parcelas' => '3', 'n_pagas' => '1', 'n_abertas' => '2', 'n_atrasadas' => '2', 'primeira_atrasada' => '2026-04-01', 'falta_receber' => '2040.02', 'atrasado' => '2040.02'],
    ['id' => 4, 'cliente_id' => 3, 'cliente_nome' => 'COPERTEC EQUIPAMENTOS INDUSTRIAIS LTDA ME', 'data_operacao' => '2026-04-08 00:00:00',
     'total_original_calc' => '6220.00', 'total_liquido_pago_calc' => '5927.39', 'total_lucro_liquido_calc' => '292.61',
     'n_parcelas' => '2', 'n_abertas' => '2', 'n_atrasadas' => '2', 'primeira_atrasada' => '2026-05-05', 'falta_receber' => '6220.00', 'atrasado' => '6220.00'],
    ['id' => 3, 'cliente_id' => 2, 'cliente_nome' => 'J. R. RAPHAEL ENGENHARIA LTDA', 'data_operacao' => '2026-03-31 00:00:00',
     'total_original_calc' => '35000.00', 'total_liquido_pago_calc' => '32939.37', 'total_lucro_liquido_calc' => '2060.63',
     'n_parcelas' => '1', 'n_abertas' => '1', 'n_atrasadas' => '1', 'primeira_atrasada' => '2026-05-04', 'falta_receber' => '35000.00', 'atrasado' => '35000.00'],
    ['id' => 1, 'cliente_id' => 1, 'cliente_nome' => 'DURAMAIS METALIZACAO LTDA', 'data_operacao' => '2026-03-19 00:00:00',
     'total_original_calc' => '23924.32', 'total_liquido_pago_calc' => '22515.77', 'total_lucro_liquido_calc' => '1408.55', 'n_parcelas' => '1', 'n_pagas' => '1'],
]);
$porId = array_column(array_map(fn($o) => operacoes_preparar($o, $hoje), $reais), null, 'id');

// Situação de cada operação
confere('#14: 5 atrasadas', ['atrasada', '5 atrasadas', '0 de 5 pagas · desde 17/07/2026 · 158 dias'],
    [$porId[14]['situacao'], $porId[14]['situacao_rotulo'], $porId[14]['situacao_detalhe']]);
confere('#9: 1 de 2 pagas, falta 1.500 de 3.000', ['1 atrasada', '1 de 2 pagas · desde 17/04/2026 · 249 dias', 1500.0, 3000.0],
    [$porId[9]['situacao_rotulo'], $porId[9]['situacao_detalhe'], $porId[9]['falta_receber'], $porId[9]['nominal']]);
confere('#1: quitada, sem detalhe', ['quitada', 'Quitada', ''], [$porId[1]['situacao'], $porId[1]['situacao_rotulo'], $porId[1]['situacao_detalhe']]);
confere('#12: sem parcelas = cadastro incompleto', ['sem_parcelas', 'Sem parcelas', 'cadastro incompleto'],
    [$porId[12]['situacao'], $porId[12]['situacao_rotulo'], $porId[12]['situacao_detalhe']]);
confere('#12: sem cliente', 'Sem cliente', $porId[12]['cliente_nome']);
confere('#12: falta receber zero, lucro nulo', [0.0, null], [$porId[12]['falta_receber'], $porId[12]['lucro']]);

$emDia = operacoes_preparar(op_linha(['id' => 15, 'n_parcelas' => '3', 'n_pagas' => '1', 'n_abertas' => '2', 'proxima' => '2027-01-15', 'falta_receber' => '16400']), $hoje);
confere('em dia: próxima', ['em_dia', 'Em dia', '1 de 3 pagas · próxima 15/01/2027'], [$emDia['situacao'], $emDia['situacao_rotulo'], $emDia['situacao_detalhe']]);

$perda = operacoes_preparar(op_linha(['id' => 16, 'n_parcelas' => '3', 'n_pagas' => '1', 'n_perdidas' => '2']), $hoje);
confere('perda: nada aberto e parcela perdida', ['perda', 'Perda', '2 parcelas perdidas'], [$perda['situacao'], $perda['situacao_rotulo'], $perda['situacao_detalhe']]);

$problema = operacoes_preparar(op_linha(['id' => 17, 'n_parcelas' => '2', 'n_abertas' => '2', 'n_problema' => '1', 'proxima' => '2027-02-01', 'falta_receber' => '900']), $hoje);
confere('problema conta como atrasada, rótulo próprio', ['atrasada', 'Com problema'], [$problema['situacao'], $problema['situacao_rotulo']]);
$problemaAtrasada = operacoes_preparar(op_linha(['id' => 18, 'n_parcelas' => '5', 'n_abertas' => '5', 'n_atrasadas' => '5', 'n_problema' => '1',
    'primeira_atrasada' => '2026-07-17', 'falta_receber' => '58250']), $hoje);
confere('problema com atraso mostra quantas atrasaram', '5 atrasadas · 0 de 5 pagas · desde 17/07/2026 · 158 dias', $problemaAtrasada['situacao_detalhe']);

// Resumo do topo e contagem das abas
$todas = array_values($porId);
$r = operacoes_resumo($todas);
confere('resumo: falta receber', 111008.02, round($r['falta_receber'], 2));
confere('resumo: tudo que falta está atrasado', 111008.02, round($r['atrasado'], 2));
confere('resumo: pago aos clientes', 154070.33, round($r['pago'], 2));
confere('resumo: lucro', 13470.67, round($r['lucro'], 2));
confere('resumo: volta no total (nominal)', 138952.35, round($r['nominal'], 2));
confere('abas: contagem por situação', ['atrasada' => 6, 'em_dia' => 0, 'quitada' => 2, 'sem_parcelas' => 2, 'perda' => 0],
    operacoes_contar_situacoes($todas));

// Filtros
$ids = fn(array $l) => array_column($l, 'id');
confere('busca por nome (empréstimo, cliente vem do devedor)', [9, 8], $ids(operacoes_filtrar($todas, ['busca' => 'alesandro'])));
confere('busca por número', [14], $ids(operacoes_filtrar($todas, ['busca' => '14'])));
confere('busca com # no número', [14], $ids(operacoes_filtrar($todas, ['busca' => '#14'])));
confere('cliente', [9, 8], $ids(operacoes_filtrar($todas, ['cliente_id' => 5])));
confere('situação', [10, 1], $ids(operacoes_filtrar($todas, ['situacao' => 'quitada'])));
confere('tipo', [14, 4, 3, 1], $ids(operacoes_filtrar($todas, ['tipos' => ['antecipacao']])));
confere('período', [12, 11, 4], $ids(operacoes_filtrar($todas, ['data_inicio' => '2026-04-01', 'data_fim' => '2026-04-27'])));
confere('valor pago mínimo', [14, 12, 11, 3, 1], $ids(operacoes_filtrar($todas, ['valor_min' => 10000])));

// Ordenação
confere('ordena por falta receber (maior primeiro)', [14, 3, 13], array_slice($ids(operacoes_ordenar($todas, 'falta_receber', 'desc')), 0, 3));
confere('ordena por situação: atrasadas primeiro, mais antiga no topo', [8, 9], array_slice($ids(operacoes_ordenar($todas, 'situacao', 'asc')), 0, 2));
confere('coluna desconhecida cai no número', [14, 13], array_slice($ids(operacoes_ordenar($todas, 'xpto', 'desc')), 0, 2));

// Período rápido
confere('período: mês atual', ['2026-12-01', '2026-12-31'], operacoes_periodo('mes_atual', '', '', $hoje));
confere('período: personalizado', ['2026-04-01', null], operacoes_periodo('custom', '2026-04-01', '', $hoje));
confere('período: data inválida ignorada', [null, null], operacoes_periodo('custom', '01/04/2026', 'x', $hoje));
