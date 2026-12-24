<?php
require_once __DIR__ . '/../recebiveis_dados.php';

// --- Filtros: normaliza GET, aceita links antigos (?quick_filter=...) ---
$f = recebiveis_filtros([]);
confere('padrao: aba a receber, atrasadas + proximos 7 dias, por vencimento', ['receber', 'foco', 'data_vencimento', 'asc', 1, 25], [$f['aba'], $f['prazo'], $f['sort'], $f['dir'], $f['page'], $f['per_page']]);
confere('padrao foco = vencidas, hoje e proximos 7 dias', 'r.data_vencimento <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)', RECEBIVEIS_PRAZOS['foco']);
confere('busca sem prazo escolhido procura em todas', 'todos', recebiveis_filtros(['search' => 'rocha'])['prazo']);
confere('cliente sem prazo escolhido mostra todas', 'todos', recebiveis_filtros(['cliente_id' => '131'])['prazo']);
confere('periodo sem prazo escolhido mostra todas', 'todos', recebiveis_filtros(['data_inicio' => '2026-01-01'])['prazo']);
confere('prazo escolhido vale mesmo com busca', 'semana', recebiveis_filtros(['search' => 'rocha', 'prazo' => 'semana'])['prazo']);
confere('Todas continua disponivel', 'todos', recebiveis_filtros(['prazo' => 'todos'])['prazo']);
confere('aba invalida cai no padrao', 'receber', recebiveis_filtros(['aba' => 'xpto'])['aba']);
confere('link antigo: perdas', ['perdas', 'todos'], array_values(array_intersect_key(recebiveis_filtros(['quick_filter' => 'perdas']), ['aba' => 1, 'prazo' => 1])));
confere('link antigo: vence em 7 dias', ['receber', 'semana'], [recebiveis_filtros(['quick_filter' => 'vencendo_7_dias'])['aba'], recebiveis_filtros(['quick_filter' => 'vencendo_7_dias'])['prazo']]);
confere('link antigo: inadimplentes = atrasadas', 'atrasadas', recebiveis_filtros(['quick_filter' => 'inadimplentes'])['prazo']);
confere('link antigo: recebidos', 'recebidos', recebiveis_filtros(['quick_filter' => 'recebidos'])['aba']);
confere('ordenacao fora da lista cai no vencimento', 'data_vencimento', recebiveis_filtros(['sort' => 'r.id; DROP'])['sort']);
confere('recebidos: mais recente primeiro', 'desc', recebiveis_filtros(['aba' => 'recebidos'])['dir']);
confere('recebidos: ordem padrao pela data em que entrou', 'data_recebimento', recebiveis_filtros(['aba' => 'recebidos'])['sort']);
confere('recebidos: ultimo pago no topo, empate pelo lancamento mais novo', 'r.data_recebimento DESC, r.id DESC', recebiveis_ordem_sql(recebiveis_filtros(['aba' => 'recebidos'])));
confere('recebidos: ainda da para ordenar por vencimento', 'data_vencimento', recebiveis_filtros(['aba' => 'recebidos', 'sort' => 'data_vencimento'])['sort']);
confere('perdas seguem por vencimento', 'data_vencimento', recebiveis_filtros(['aba' => 'perdas'])['sort']);
[, $pv] = recebiveis_where(recebiveis_filtros(['search' => '1.020,01']));
confere('busca por valor em pt-BR', '%1020.01%', $pv[':busca_valor']);
[, $pv] = recebiveis_where(recebiveis_filtros(['search' => '1020.01']));
confere('busca por valor com ponto decimal', '%1020.01%', $pv[':busca_valor']);
confere('data invalida e descartada', '', recebiveis_filtros(['data_inicio' => '31/12/2026'])['data_inicio']);

// --- WHERE: cada filtro gera seu placeholder e todos os placeholders tem valor (era o bug HY093) ---
[$sql, $params] = recebiveis_where(recebiveis_filtros(['tipo' => 'emprestimo', 'search' => 'rocha', 'data_inicio' => '2026-01-01']));
preg_match_all('/:\w+/', $sql, $m);
confere('todo placeholder do WHERE tem parametro', [], array_values(array_diff(array_unique($m[0]), array_keys($params))));
confere('filtro de tipo entra no WHERE', 'emprestimo', $params[':tipo']);
[$semAba] = recebiveis_where(recebiveis_filtros(['aba' => 'perdas']), false);
confere('contagem das abas ignora a aba atual', false, strpos($semAba, 'Perdido') !== false);

// --- Faixas de prazo ---
confere('faixa: atrasada', 'atrasadas', recebiveis_faixa('2026-12-21', '2026-12-22'));
confere('faixa: hoje', 'hoje', recebiveis_faixa('2026-12-22', '2026-12-22'));
confere('faixa: 7 dias', 'semana', recebiveis_faixa('2026-12-29', '2026-12-22'));
confere('faixa: depois', 'depois', recebiveis_faixa('2026-12-30', '2026-12-22'));

// --- Resumo da aba (carteira real em 22/12/2026 + 2 a vencer) ---
$linhas = [
    ['data_vencimento' => '2026-04-01', 'valor_original' => 1020.01, 'valor_atual' => 1130.51, 'status' => 'Em Aberto'],
    ['data_vencimento' => '2026-05-04', 'valor_original' => 35000.0, 'valor_atual' => 38406.67, 'status' => 'Em Aberto'],
    ['data_vencimento' => '2026-12-22', 'valor_original' => 6400.0, 'valor_atual' => 6400.0, 'status' => 'Em Aberto'],
    ['data_vencimento' => '2027-01-20', 'valor_original' => 18750.0, 'valor_atual' => 18750.0, 'status' => 'Problema'],
    ['data_vencimento' => '2026-03-01', 'valor_original' => 1020.01, 'valor_atual' => 1020.01, 'status' => 'Recebido', 'valor_recebido' => null],
    ['data_vencimento' => '2026-12-10', 'valor_original' => 12180.0, 'valor_atual' => 12180.0, 'status' => 'Recebido', 'valor_recebido' => 12420.5],
];
$r = recebiveis_resumo($linhas, '2026-12-22');
confere('falta receber com juros de hoje', 64687.18, round($r['falta_atual'], 2));
confere('falta receber em valor de face', 61170.01, round($r['falta_face'], 2));
confere('atrasado: 2 parcelas, com juros', [2, 39537.18], [$r['atrasado_qtd'], round($r['atrasado_atual'], 2)]);
confere('a vencer: 2 parcelas', [2, 25150.0], [$r['a_vencer_qtd'], round($r['a_vencer'], 2)]);
// "Já recebido R$ 0,00": recebido pelo valor cheio deixa valor_recebido vazio — conta o original
confere('recebido: vazio conta o valor de face', 13440.51, round($r['recebido'], 2));
confere('faixas: qtd e total com juros', ['qtd' => 1, 'total' => 6400.0], $r['faixas']['hoje']);

// --- Parcela n/m dentro da operação (ordem de vencimento) ---
$pares = [
    ['id' => 67, 'operacao_id' => 14, 'data_vencimento' => '2026-07-17'],
    ['id' => 69, 'operacao_id' => 14, 'data_vencimento' => '2026-09-17'],
    ['id' => 68, 'operacao_id' => 14, 'data_vencimento' => '2026-08-17'],
    ['id' => 4, 'operacao_id' => 3, 'data_vencimento' => '2026-05-04'],
];
confere('parcela n/m na ordem de vencimento', [67 => '1/3', 68 => '2/3', 69 => '3/3', 4 => '1/1'], recebiveis_parcelas($pares) + []);

// --- Ajuste de lucro: quanto a parcela soma (ou tira) do lucro da operação ---
// Exemplo real: parcela #25 de R$ 1.020,01, 265 dias de atraso, recebida com juros por R$ 1.130,51
confere('recebida com juros soma a diferença', 110.5, recebiveis_ajuste_lucro('Recebido', 1130.51, 1020.01));
confere('recebida com desconto tira a diferença', -20.01, recebiveis_ajuste_lucro('Recebido', 1000.0, 1020.01));
confere('recebida pelo valor cheio (valor vazio) não muda', 0.0, recebiveis_ajuste_lucro('Recebido', null, 1020.01));
confere('de volta em aberto não soma nada', 0.0, recebiveis_ajuste_lucro('Em Aberto', 1130.51, 1020.01));
confere('perda não mexe aqui (tem regra própria)', 0.0, recebiveis_ajuste_lucro('Perdido', null, 1020.01));

// Filtro por cliente (botão da ficha do cliente): pega o cliente como cedente ou como devedor.
confere('cliente_id vem como número', 131, recebiveis_filtros(['cliente_id' => '131'])['cliente_id']);
confere('cliente_id inválido é ignorado', 0, recebiveis_filtros(['cliente_id' => '1 OR 1=1'])['cliente_id']);
[$wc, $pc] = recebiveis_where(recebiveis_filtros(['cliente_id' => '131', 'aba' => 'todos']));
confere('filtro de cliente olha cedente e devedor', true, str_contains($wc, 'o.cedente_id = :cliente_ced') && str_contains($wc, 'r.sacado_id = :cliente_sac'));
confere('filtro de cliente passa o id nos dois', [':cliente_ced' => 131, ':cliente_sac' => 131], $pc);

// Quem deu a baixa (colunas baixa_por / baixa_usuario_id, e-mail do usuário vem do JOIN).
confere('baixa automática do Pix', 'baixa automática Santander', recebiveis_baixa_texto(['baixa_por' => 'pix']));
confere('baixa manual mostra o usuário', 'baixa manual por admin@admin.com', recebiveis_baixa_texto(['baixa_por' => 'manual', 'baixa_usuario' => 'admin@admin.com']));
confere('baixa manual do sistema antigo mostra o nome', 'baixa manual por Danilo Baio', recebiveis_baixa_texto(['baixa_por' => 'manual', 'baixa_usuario' => null, 'baixa_usuario_nome' => 'Danilo Baio']));
confere('baixa manual sem usuário (apagado)', 'baixa manual', recebiveis_baixa_texto(['baixa_por' => 'manual']));
confere('renovação mostra o usuário', 'baixa na renovação por danilo@x.com', recebiveis_baixa_texto(['baixa_por' => 'renovacao', 'baixa_usuario' => 'danilo@x.com']));
confere('veio da migração sem registro', 'baixa no sistema antigo, sem registro de quem fez', recebiveis_baixa_texto(['baixa_por' => 'migracao']));
confere('baixa antiga sem registro', '', recebiveis_baixa_texto([]));

// Linha da planilha (exportar_csv.php): datas dd/mm/aaaa e dinheiro com vírgula, como o Excel em português lê.
$base = ['data_vencimento' => '2026-12-20', 'sacado_nome' => 'LILIANE LIMA', 'telefone' => '(11) 97108-8843', 'operacao_id' => 966,
    'numero_parcela' => 2, 'total_parcelas' => 6, 'tipo_operacao' => 'emprestimo', 'status' => 'Em Aberto', 'valor_original' => '360.00',
    'valor_atual' => 367.44, 'data_recebimento' => null, 'valor_recebido' => null, 'forma_recebimento' => null,
    'baixa_por' => null, 'baixa_usuario' => null, 'cedente_nome' => null];
confere('planilha: parcela atrasada', ['20/12/2026', 'LILIANE LIMA', '(11) 97108-8843', 966, '2/6', 'Empréstimo', 'Atrasada', 2, '360,00', '367,44', '', '', '', '', ''],
    recebiveis_linha_planilha($base, '2026-12-22'));
$paga = ['status' => 'Recebido', 'data_vencimento' => '2027-01-20', 'valor_atual' => 360.0, 'data_recebimento' => '2026-12-22 00:00:00',
    'valor_recebido' => '360.00', 'forma_recebimento' => 'Pix', 'baixa_por' => 'pix'] + $base;
confere('planilha: parcela paga pelo Pix', ['Recebida', '', '360,00', '360,00', '22/12/2026', '360,00', 'Pix', 'baixa automática Santander'],
    array_slice(recebiveis_linha_planilha($paga, '2026-12-22'), 6, 8));
confere('planilha: a vencer não tem atraso', ['A vencer', ''], array_slice(recebiveis_linha_planilha(['data_vencimento' => '2027-01-20'] + $base, '2026-12-22'), 6, 2));
confere('planilha: antecipação mostra o cedente', ['Antecipação', 'ACME LTDA'], (static fn($l) => [$l[5], $l[14]])(recebiveis_linha_planilha(['tipo_operacao' => 'antecipacao', 'cedente_nome' => 'ACME LTDA'] + $base, '2026-12-22')));

// Data do recebimento escolhida na baixa manual: vazia = hoje; futuro ou inválida é recusada.
confere('data vazia vira hoje', '2026-12-22', recebiveis_data_recebimento('', '2026-12-22'));
confere('data passada aceita', '2026-12-10', recebiveis_data_recebimento('2026-12-10', '2026-12-22'));
confere('data de hoje aceita', '2026-12-22', recebiveis_data_recebimento('2026-12-22', '2026-12-22'));
confere('data no futuro recusada', null, recebiveis_data_recebimento('2026-12-23', '2026-12-22'));
confere('data inválida recusada', null, recebiveis_data_recebimento('2026-02-30', '2026-12-22'));
confere('formato errado recusado', null, recebiveis_data_recebimento('10/12/2026', '2026-12-22'));

// Reprogramar parcela em aberto (novo vencimento e/ou valor, sem dar baixa).
confere('reprogramar: valor e data válidos', [1100.0, '2027-02-10', ''], recebiveis_reprogramacao('1100.00', '2027-02-10', '2026-11-01'));
confere('reprogramar: data passada depois da operação aceita', [500.0, '2026-12-01', ''], recebiveis_reprogramacao('500', '2026-12-01', '2026-11-01'));
confere('reprogramar: valor zero recusado', true, recebiveis_reprogramacao('0', '2027-02-10', '2026-11-01')[2] !== '');
confere('reprogramar: valor não numérico recusado', true, recebiveis_reprogramacao('abc', '2027-02-10', '2026-11-01')[2] !== '');
confere('reprogramar: data inválida recusada', true, recebiveis_reprogramacao('100', '2027-02-30', '2026-11-01')[2] !== '');
confere('reprogramar: antes da operação recusada', true, recebiveis_reprogramacao('100', '2026-10-31', '2026-11-01')[2] !== '');
confere('reprogramar: só aberta ou com problema', [true, true, false, false, false, false],
    array_map('recebiveis_reprogramavel', ['Em Aberto', 'Problema', 'Recebido', 'Perdido', 'Compensado', 'Parcialmente Compensado']));
confere('reprogramar: anotação conta o antes e o depois',
    'Parcela reprogramada: vencimento 10/01/2027 → 10/02/2027, valor R$ 1.000,00 → R$ 1.100,00.',
    recebiveis_texto_reprogramacao('2027-01-10', 1000.0, '2027-02-10', 1100.0));
confere('reprogramar: anotação só da data quando o valor não muda',
    'Parcela reprogramada: vencimento 10/01/2027 → 10/02/2027.',
    recebiveis_texto_reprogramacao('2027-01-10', 1000.0, '2027-02-10', 1000.0));

// --- Baixa abaixo da parcela: por padrão é pagamento parcial (o resto continua em aberto), não desconto ---
confere('pagou 200 de 870: 670 continua em aberto', [200.0, 670.0], recebiveis_pagamento_parcial('Em Aberto', 200.0, 870.0, false));
confere('parcela com problema também fica com saldo', [100.0, 50.0], recebiveis_pagamento_parcial('Problema', 100.0, 150.0, false));
confere('desconto escolhido: quita a parcela', null, recebiveis_pagamento_parcial('Em Aberto', 200.0, 870.0, true));
confere('valor cheio quita', null, recebiveis_pagamento_parcial('Em Aberto', 870.0, 870.0, false));
confere('com juros quita', null, recebiveis_pagamento_parcial('Em Aberto', 900.0, 870.0, false));
confere('editar recebimento já baixado não divide', null, recebiveis_pagamento_parcial('Recebido', 200.0, 870.0, false));
confere('zero não é pagamento', null, recebiveis_pagamento_parcial('Em Aberto', 0.0, 870.0, false));
confere('sem valor informado quita como antes', null, recebiveis_pagamento_parcial('Em Aberto', null, 870.0, false));
confere('centavos: resto arredondado', [100.1, 0.2], recebiveis_pagamento_parcial('Em Aberto', 100.1, 100.3, false));
confere('segunda parte sobre o saldo de 670', [300.0, 370.0], recebiveis_pagamento_parcial('Em Aberto', 300.0, 670.0, false));
confere('quitação soma os parciais', 870.0, recebiveis_total_recebido(670.0, 200.0, 870.0));
confere('quitação sem parciais', 270.0, recebiveis_total_recebido(270.0, 0.0, 270.0));
confere('quitação sem valor e sem parciais fica vazia', null, recebiveis_total_recebido(null, 0.0, 270.0));
confere('quitação sem valor com parciais = contrato', 870.0, recebiveis_total_recebido(null, 200.0, 870.0));
confere('saldo da parcela aberta', 670.0, recebiveis_saldo(['status' => 'Em Aberto', 'valor_original' => '870.00', 'valor_pago_parcial' => '200.00']));
confere('saldo de parcela recebida = contrato', 870.0, recebiveis_saldo(['status' => 'Recebido', 'valor_original' => '870.00', 'valor_pago_parcial' => '200.00']));
confere('saldo usa status_real quando vem', 670.0, recebiveis_saldo(['status' => 'X', 'status_real' => 'Problema', 'valor_original' => 870, 'valor_pago_parcial' => 200]));

// Tipo do recebível: nome em português + ícone, resumo para o topo da tabela
confere('tipo: fatura com nome e ícone', ['Fatura', 'faturas', 'bi-receipt'], tipo_recebivel_ui('fatura'));
confere('tipo: desconhecido vira Outros', 'Outros', tipo_recebivel_ui('xyz')[0]);
confere('tipo: vazio vira Outros', 'Outros', tipo_recebivel_ui(null)[0]);
confere('resumo: 5 faturas', [['tipo' => 'fatura', 'texto' => '5 faturas', 'icone' => 'bi-receipt', 'rotulo' => 'Fatura']],
    recebiveis_resumo_tipos(array_fill(0, 5, 'fatura')));
confere('resumo: singular e mais frequente primeiro', ['2 cheques', '1 duplicata'],
    array_column(recebiveis_resumo_tipos(['duplicata', 'cheque', 'cheque']), 'texto'));
confere('resumo: plural irregular', '2 notas promissórias', recebiveis_resumo_tipos(['nota_promissoria', 'nota_promissoria'])[0]['texto']);
confere('sacado único devolve id e nome', ['id' => 9, 'nome' => 'LA SOARES'],
    recebiveis_sacado_unico([['sacado_id' => 9, 'sacado_nome' => 'LA SOARES'], ['sacado_id' => '9', 'sacado_nome' => 'LA SOARES']]));
confere('sacados diferentes: null', null, recebiveis_sacado_unico([['sacado_id' => 9, 'sacado_nome' => 'A'], ['sacado_id' => 10, 'sacado_nome' => 'B']]));
confere('sem sacado: null', null, recebiveis_sacado_unico([['sacado_id' => null, 'sacado_nome' => null]]));

// Mês da operação (link das Safras): só YYYY-MM válido; com ele, todas as parcelas do mês
confere('mes da operacao valido', '2026-09', recebiveis_filtros(['mes_op' => '2026-09'])['mes_op']);
confere('mes da operacao invalido e ignorado', '', recebiveis_filtros(['mes_op' => '2026-13'])['mes_op']);
confere('mes da operacao com lixo e ignorado', '', recebiveis_filtros(['mes_op' => "2026-09' OR 1=1"])['mes_op']);
confere('mes da operacao sem prazo escolhido mostra todas', 'todos', recebiveis_filtros(['mes_op' => '2026-09'])['prazo']);
[$wMes, $pMes] = recebiveis_where(recebiveis_filtros(['aba' => 'perdas', 'mes_op' => '2026-12']));
confere('mes da operacao filtra do dia 1 ao dia 1 do mes seguinte', true,
    str_contains($wMes, 'o.data_operacao >= :mes_ini AND o.data_operacao < :mes_fim') && $pMes[':mes_ini'] === '2026-12-01' && $pMes[':mes_fim'] === '2027-01-01');

// Agrupado por cliente: subtotal de cada devedor na lista inteira (mesma regra de valor dos totais)
$porDevedor = recebiveis_por_devedor([
    ['sacado_id' => 7, 'status' => 'Perdido', 'valor_original' => 300.0, 'valor_atual' => 300.0, 'valor_recebido' => null],
    ['sacado_id' => 7, 'status' => 'Perdido', 'valor_original' => 200.0, 'valor_atual' => 200.0, 'valor_recebido' => null],
    ['sacado_id' => 9, 'status' => 'Recebido', 'valor_original' => 100.0, 'valor_atual' => 100.0, 'valor_recebido' => 110.0],
    ['sacado_id' => 9, 'status' => 'Em Aberto', 'valor_original' => 100.0, 'valor_atual' => 104.0, 'valor_recebido' => null],
]);
confere('por devedor: soma as perdas do cliente', ['qtd' => 2, 'total' => 500.0], $porDevedor[7]);
confere('por devedor: recebida pelo recebido, aberta com juros de hoje', ['qtd' => 2, 'total' => 214.0], $porDevedor[9]);
confere('ordem por devedor: dentro do cliente pelo vencimento', true,
    str_starts_with(recebiveis_ordem_sql(recebiveis_filtros(['sort' => 'sacado_nome', 'dir' => 'asc'])), 'sacado_nome ASC, r.sacado_id, r.data_vencimento'));
