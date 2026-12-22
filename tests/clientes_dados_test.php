<?php
require_once __DIR__ . '/../clientes_dados.php';

// Banco local em 22/12/2026. Linhas como clientes_buscar() lê do banco (PDO traz decimal como string).
$hoje = '2026-12-22';
$clientes = [
    ['id' => 4, 'nome' => 'RAVMAQ COMERCIAL LTDA', 'tipo_pessoa' => 'JURIDICA', 'documento_principal' => null, 'whatsapp' => null, 'telefone' => null, 'email' => null, 'data_cadastro' => '2026-07-08 10:32:13'],
    ['id' => 5, 'nome' => 'MMV EQUIPAMENTOS INDUSTRIAIS LTDA', 'tipo_pessoa' => 'JURIDICA', 'documento_principal' => '05270009000136', 'whatsapp' => '', 'telefone' => '(19) 3413-5340', 'email' => 'mmvac@mmvequipamentos.com.br', 'data_cadastro' => '2025-12-31 21:00:00'],
    ['id' => 6, 'nome' => 'ALESANDRO DA ROCHA', 'tipo_pessoa' => 'FISICA', 'documento_principal' => '28816651873', 'whatsapp' => null, 'telefone' => '19998805212', 'email' => 'alesandro@gmail.com', 'data_cadastro' => '2025-12-31 21:00:00'],
    ['id' => 7, 'nome' => 'ANA CATARINA SPEGIORIN FORASTIERI', 'tipo_pessoa' => 'FISICA', 'documento_principal' => '26792979899', 'whatsapp' => null, 'telefone' => '19997387008', 'email' => '', 'data_cadastro' => '2025-12-31 21:00:00'],
    ['id' => 12, 'nome' => 'LA SOARES DE CAMPO', 'tipo_pessoa' => 'JURIDICA', 'documento_principal' => null, 'whatsapp' => null, 'telefone' => null, 'email' => null, 'data_cadastro' => '2026-07-08 10:32:13'],
    ['id' => 27, 'nome' => 'Joana Teste PF', 'tipo_pessoa' => 'FISICA', 'documento_principal' => '52998224725', 'whatsapp' => '19998887777', 'telefone' => null, 'email' => null, 'data_cadastro' => '2026-12-22 11:35:30'],
];
// Parcelas em aberto (valor_atual = com juros de hoje, só nas vencidas).
$parcelas = [
    ['sacado_id' => 12, 'cedente_id' => 4, 'operacao_id' => 14, 'data_vencimento' => '2026-07-17', 'valor_aberto' => '11650.00', 'valor_atual' => 12500.00],
    ['sacado_id' => 12, 'cedente_id' => 4, 'operacao_id' => 14, 'data_vencimento' => '2026-08-17', 'valor_aberto' => '11650.00', 'valor_atual' => 12400.00],
    ['sacado_id' => 12, 'cedente_id' => 4, 'operacao_id' => 14, 'data_vencimento' => '2026-09-17', 'valor_aberto' => '11650.00', 'valor_atual' => 12300.00],
    ['sacado_id' => 12, 'cedente_id' => 4, 'operacao_id' => 14, 'data_vencimento' => '2026-10-17', 'valor_aberto' => '11650.00', 'valor_atual' => 12067.85],
    ['sacado_id' => 5, 'cedente_id' => 2, 'operacao_id' => 3, 'data_vencimento' => '2026-05-04', 'valor_aberto' => '35000.00', 'valor_atual' => 38000.00],
    ['sacado_id' => 5, 'cedente_id' => 3, 'operacao_id' => 4, 'data_vencimento' => '2026-05-05', 'valor_aberto' => '2700.00', 'valor_atual' => 2950.00],
    ['sacado_id' => 5, 'cedente_id' => 3, 'operacao_id' => 4, 'data_vencimento' => '2026-05-05', 'valor_aberto' => '3520.00', 'valor_atual' => 4280.01],
    ['sacado_id' => 6, 'cedente_id' => null, 'operacao_id' => 8, 'data_vencimento' => '2026-04-01', 'valor_aberto' => '1020.01', 'valor_atual' => 1130.00],
    ['sacado_id' => 6, 'cedente_id' => null, 'operacao_id' => 8, 'data_vencimento' => '2026-05-01', 'valor_aberto' => '1020.01', 'valor_atual' => 1120.00],
    ['sacado_id' => 6, 'cedente_id' => null, 'operacao_id' => 9, 'data_vencimento' => '2026-04-17', 'valor_aberto' => '1500.00', 'valor_atual' => 1655.32],
    ['sacado_id' => 6, 'cedente_id' => null, 'operacao_id' => 15, 'data_vencimento' => '2027-01-15', 'valor_aberto' => '800.00', 'valor_atual' => 800.00],
];
// Operações com o cliente de cada uma (cedente; no empréstimo, o devedor).
$ops = [
    ['id' => 14, 'cliente_id' => 4, 'tipo_operacao' => 'antecipacao', 'nominal' => '58250.00', 'data_operacao' => '2026-06-25 00:00:00'],
    ['id' => 8, 'cliente_id' => 6, 'tipo_operacao' => 'emprestimo', 'nominal' => '3060.03', 'data_operacao' => '2026-02-13 00:00:00'],
    ['id' => 9, 'cliente_id' => 6, 'tipo_operacao' => 'emprestimo', 'nominal' => '3000.00', 'data_operacao' => '2026-02-06 00:00:00'],
    ['id' => 10, 'cliente_id' => 7, 'tipo_operacao' => 'emprestimo', 'nominal' => '1500.00', 'data_operacao' => '2026-03-31 00:00:00'],
    ['id' => 12, 'cliente_id' => null, 'tipo_operacao' => 'emprestimo', 'nominal' => null, 'data_operacao' => '2026-04-23 00:00:00'],
];
$todos = clientes_montar($clientes, $parcelas, $ops, $hoje);
$porId = array_column($todos, null, 'id');

// Devedor de título cedido por outro: deve, mas nunca operou como cliente
$la = $porId[12];
confere('LA SOARES: atrasado sem juros', 46600.0, $la['atrasado']);
confere('LA SOARES: com juros de hoje', 49267.85, round($la['atrasado_juros'], 2));
confere('LA SOARES: situação e rótulo', ['atrasado', '4 parcelas atrasadas', 'desde 17/07/2026 · 158 dias'],
    [$la['situacao'], $la['situacao_rotulo'], $la['situacao_detalhe']]);
confere('LA SOARES: papel', ['Devedor de títulos'], $la['papeis']);
confere('LA SOARES: não operou como cliente', [0, 0.0, null], [$la['n_ops'], $la['volume'], $la['ultima_op']]);
confere('LA SOARES: sem contato', ['', ''], $la['contato']);

// Cedente: título atrasado aparece como contexto, não como dívida dele
$rav = $porId[4];
confere('RAVMAQ: título cedido atrasado', ['cedido', 'Título cedido atrasado', 'LA SOARES DE CAMPO não pagou · cedente responde'],
    [$rav['situacao'], $rav['situacao_rotulo'], $rav['situacao_detalhe']]);
confere('RAVMAQ: valor cedido atrasado', 46600.0, $rav['cedido_atrasado']);
confere('RAVMAQ: não deve nada direto', [0.0, 0.0], [$rav['atrasado'], $rav['aberto']]);
confere('RAVMAQ: já operou 58.250 em 1 operação', [1, 58250.0, '2026-06-25'], [$rav['n_ops'], $rav['volume'], $rav['ultima_op']]);
confere('RAVMAQ: papel cedente, aba Atrasados', [['Cedente'], 'atrasado'], [$rav['papeis'], $rav['aba']]);

// Tomador de empréstimo: operou e deve; parcela a vencer soma no aberto, não no atrasado
$ale = $porId[6];
confere('Alesandro: atrasado e aberto', [3540.02, 4340.02], [round($ale['atrasado'], 2), round($ale['aberto'], 2)]);
confere('Alesandro: 2 empréstimos, 6.060,03', [2, 6060.03], [$ale['n_ops'], round($ale['volume'], 2)]);
confere('Alesandro: papel', ['Empréstimo'], $ale['papeis']);
confere('Alesandro: celular vira WhatsApp', ['whatsapp', '19998805212'], $ale['contato']);

confere('MMV: três parcelas, desde 04/05', ['3 parcelas atrasadas', 'desde 04/05/2026 · 232 dias'], [$porId[5]['situacao_rotulo'], $porId[5]['situacao_detalhe']]);
confere('Ana: quitada', ['quitado', 'Nada em aberto', 'última operação há 9 meses'],
    [$porId[7]['situacao'], $porId[7]['situacao_rotulo'], $porId[7]['situacao_detalhe']]);
confere('Joana: nunca operou, whatsapp vira contato', ['nunca', 'cadastro em 22/12/2026', '19998887777'],
    [$porId[27]['situacao'], $porId[27]['situacao_detalhe'], $porId[27]['contato'][1]]);

$emDia = clientes_montar([['id' => 30, 'nome' => 'X', 'tipo_pessoa' => 'JURIDICA', 'data_cadastro' => '2026-01-01']],
    [['sacado_id' => 30, 'cedente_id' => null, 'operacao_id' => 20, 'data_vencimento' => '2027-02-10', 'valor_aberto' => '500', 'valor_atual' => 500.0]],
    [['id' => 20, 'cliente_id' => 30, 'tipo_operacao' => 'emprestimo', 'nominal' => '500', 'data_operacao' => '2026-12-01']], $hoje)[0];
confere('em dia: próxima parcela', ['em_dia', 'Em dia', 'próxima 10/02/2027', 500.0], [$emDia['situacao'], $emDia['situacao_rotulo'], $emDia['situacao_detalhe'], $emDia['aberto']]);

// Ordem padrão: atrasados primeiro (maior valor), depois cedidos, em dia, quitados, nunca
confere('ordem por situação', [12, 5, 6, 4, 7, 27], array_column(clientes_ordenar($todos, 'situacao'), 'id'));
confere('ordem por nome', [6, 7, 27, 12, 5, 4], array_column(clientes_ordenar($todos, 'nome'), 'id'));

// Resumo: o cedido não soma de novo (é o mesmo dinheiro do devedor)
$r = clientes_resumo($todos);
confere('resumo: atrasado sem juros', 91360.02, round($r['atrasado'], 2));
confere('resumo: com juros', 98403.18, round($r['atrasado_juros'], 2));
confere('resumo: a vencer', 800.0, round($r['a_vencer'], 2));
confere('resumo: devedores e cedentes', [3, 1], [$r['n_devedores'], $r['n_cedentes']]);
confere('abas', ['atrasado' => 4, 'em_dia' => 0, 'quitado' => 1, 'nunca' => 1], clientes_contar_abas($todos));

// Busca e aba
$ids = fn(array $l) => array_column($l, 'id');
confere('busca por nome', [12], $ids(clientes_filtrar($todos, ['busca' => 'soares'])));
confere('busca por CNPJ com máscara', [5], $ids(clientes_filtrar($todos, ['busca' => '05.270.009/0001'])));
confere('busca por telefone sem máscara', [6], $ids(clientes_filtrar($todos, ['busca' => '99880-5212'])));
confere('busca por e-mail', [6], $ids(clientes_filtrar($todos, ['busca' => 'alesandro@'])));

// Contato: WhatsApp só para o campo WhatsApp ou celular; fixo liga; sem telefone, e-mail
confere('contato: campo whatsapp', ['whatsapp', '19998887777'], clientes_contato(['whatsapp' => '(19) 99888-7777', 'telefone' => '1933334444', 'email' => 'a@b.com']));
confere('contato: celular no telefone vira whatsapp', ['whatsapp', '19998805212'], clientes_contato(['whatsapp' => '', 'telefone' => '19998805212', 'email' => '']));
confere('contato: fixo liga', ['telefone', '1934135340'], clientes_contato(['whatsapp' => null, 'telefone' => '(19) 3413-5340', 'email' => 'x@y.com']));
confere('contato: só e-mail', ['email', 'x@y.com'], clientes_contato(['whatsapp' => null, 'telefone' => '', 'email' => 'x@y.com']));
confere('contato: nada', ['', ''], clientes_contato(['whatsapp' => null, 'telefone' => null, 'email' => null]));
confere('MMV: contato é telefone fixo', ['telefone', '1934135340'], $porId[5]['contato']);

// Devedor de título que já pagou tudo: nada em aberto, não "nunca operou"
$pagou = clientes_montar([['id' => 40, 'nome' => 'PAGADOR LTDA', 'tipo_pessoa' => 'JURIDICA', 'data_cadastro' => '2026-01-01']], [], [], $hoje, [40])[0];
confere('devedor que pagou tudo', [['Devedor de títulos'], 'quitado', 'Nada em aberto', 'títulos pagos'],
    [$pagou['papeis'], $pagou['situacao'], $pagou['situacao_rotulo'], $pagou['situacao_detalhe']]);
confere('aba atrasados inclui cedente', [12, 5, 6, 4], $ids(clientes_ordenar(clientes_filtrar($todos, ['aba' => 'atrasado']), 'situacao')));

// Ficha do cliente: operações como operacoes_buscar() devolve + recebido/perdido de cada uma.
$opsFicha = [
    ['id' => 10, 'data' => '2026-01-10', 'pago' => 1000.0, 'nominal' => 2160.0, 'lucro' => 1160.0, 'falta_receber' => 0.0, 'atrasado' => 0.0],
    ['id' => 20, 'data' => '2026-09-01', 'pago' => 1500.0, 'nominal' => 3360.0, 'lucro' => 1860.0, 'falta_receber' => 2240.0, 'atrasado' => 560.0],
    ['id' => 30, 'data' => '2026-03-01', 'pago' => 500.0, 'nominal' => 1080.0, 'lucro' => 580.0, 'falta_receber' => 0.0, 'atrasado' => 0.0],
];
$porOpFicha = [
    10 => ['recebido' => '2160.00', 'perdido' => '0.00'],
    20 => ['recebido' => '1120.00', 'perdido' => '0.00'],
    30 => ['recebido' => '360.00', 'perdido' => '720.00'],
];
$ficha = clientes_ficha_montar($opsFicha, $porOpFicha);
confere('ficha: emprestado soma o pago ao cliente', 3000.0, $ficha['totais']['emprestado']);
confere('ficha: recebido soma as parcelas recebidas', 3640.0, $ficha['totais']['recebido']);
confere('ficha: falta receber e atrasado', [2240.0, 560.0], [$ficha['totais']['falta_receber'], $ficha['totais']['atrasado']]);
confere('ficha: perdido', 720.0, $ficha['totais']['perdido']);
confere('ficha: resultado de hoje = recebido - emprestado', 640.0, $ficha['totais']['resultado']);
confere('ficha: resultado se receber o que falta', 2880.0, $ficha['totais']['resultado_previsto']);
confere('ficha: última operação', '2026-09-01', $ficha['totais']['ultima_op']);
confere('ficha: cada operação ganha o recebido', 1120.0, $ficha['ops'][1]['recebido']);
confere('ficha: operação sem parcela recebida fica com zero', 0.0, clientes_ficha_montar([$opsFicha[0]], [])['ops'][0]['recebido']);
confere('ficha: cliente sem operações', [0, 0.0, null], (static fn($t) => [$t['n_ops'], $t['resultado'], $t['ultima_op']])(clientes_ficha_montar([], [])['totais']));
