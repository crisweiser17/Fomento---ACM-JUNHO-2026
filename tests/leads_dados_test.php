<?php
require_once __DIR__ . '/../leads_dados.php';

// Título: pessoa física é o próprio nome; empresa mostra a razão social e o contato embaixo.
$pf = ['tipo_pessoa' => 'FISICA', 'empresa' => null, 'nome_contato' => 'Marcos Vinícius Pereira'];
$pj = ['tipo_pessoa' => 'JURIDICA', 'empresa' => 'Padaria Pão Dourado Ltda', 'nome_contato' => 'Rogério Lima'];
confere('titulo PF = nome', 'Marcos Vinícius Pereira', lead_titulo($pf));
confere('titulo PJ = empresa', 'Padaria Pão Dourado Ltda', lead_titulo($pj));
confere('subtitulo PJ = contato', 'Rogério Lima', lead_subtitulo($pj));
confere('subtitulo PF vazio', '', lead_subtitulo($pf));
confere('lead antigo sem tipo e sem empresa cai no contato', 'XX', lead_titulo(['empresa' => '', 'nome_contato' => 'XX']));

// Estágios: os antigos de visita continuam com nome (histórico), os novos são neutros.
confere('estagios ativos na ordem', ['novo', 'em_conversa', 'documentos', 'proposta', 'aprovado'], array_keys(LEAD_ESTAGIOS));
confere('label antigo', 'Visita feita', lead_estagio_label('visita_feita'));
confere('label final', 'Virou cliente', lead_estagio_label('convertido'));

// Validação do formulário.
$base = ['tipo_pessoa' => 'FISICA', 'nome_contato' => ' Marcos Vinícius Pereira ', 'documento' => '529.982.247-25',
    'telefone' => '(65) 99812-3344', 'tipo_operacao' => 'emprestimo', 'valor_pretendido' => '5.000,00', 'prazo_meses' => '10',
    'canal' => 'indicacao', 'indicado_por_cliente_id' => '88', 'canal_detalhe' => '', 'estagio' => 'em_conversa',
    'responsavel_id' => '4', 'proximo_contato' => '2026-12-23', 'proximo_passo' => 'Mandar simulação 10x', 'observacoes' => ''];
[$d, $erro] = lead_validar($base);
confere('PF digital valido', null, $erro);
confere('PF guarda so digitos de CPF e telefone', ['52998224725', '65998123344'], [$d['documento'], $d['telefone']]);
confere('PF sem empresa', null, $d['empresa']);
confere('valor em reais vira numero', 5000.0, $d['valor_pretendido']);
confere('indicacao guarda o cliente', 88, $d['indicado_por_cliente_id']);
confere('sem visita = tudo nulo (processo digital)', [null, null, null], [$d['data_visita_agendada'], $d['visita_realizada_em'], $d['visita_por_id']]);

confere('CPF invalido barra', 'O CPF informado é inválido.', lead_validar(['documento' => '111.222.333-44'] + $base)[1]);
confere('PJ sem empresa barra', 'Informe o nome da empresa.', lead_validar(['tipo_pessoa' => 'JURIDICA', 'documento' => ''] + $base)[1]);
confere('PJ com CNPJ valido passa', null, lead_validar(['tipo_pessoa' => 'JURIDICA', 'empresa' => 'Padaria', 'documento' => '11.222.333/0001-81'] + $base)[1]);
confere('nome obrigatorio', 'Informe o nome.', lead_validar(['nome_contato' => ''] + $base)[1]);
confere('canal fora da lista vira nulo', null, lead_validar(['canal' => 'tiktok'] + $base)[0]['canal']);
confere('cliente indicador so vale em indicacao', null, lead_validar(['canal' => 'whatsapp'] + $base)[0]['indicado_por_cliente_id']);
confere('estagio de fim nao entra pelo form', 'novo', lead_validar(['estagio' => 'convertido'] + $base)[0]['estagio']);
confere('estagio de fim mantido quando ja era', 'convertido', lead_validar(['estagio' => 'convertido'] + $base, 'convertido')[0]['estagio']);
confere('data invalida de retorno vira nula', null, lead_validar(['proximo_contato' => '31/12/2026'] + $base)[0]['proximo_contato']);
[$dv] = lead_validar(['teve_visita' => '1', 'data_visita_agendada' => '2026-12-26T14:00', 'visita_realizada_em' => '', 'visita_por_id' => '4'] + $base);
confere('visita agendada guardada', ['2026-12-26 14:00:00', null, 4], [$dv['data_visita_agendada'], $dv['visita_realizada_em'], $dv['visita_por_id']]);
confere('valor vazio = nulo', null, lead_valor_br(''));
confere('valor com R$ e milhar', 120000.5, lead_valor_br('R$ 120.000,50'));

// Próximo contato: atrasado/hoje/futuro em relação a hoje.
confere('retorno atrasado 2 dias', ['situacao' => 'atrasado', 'dias' => 2], lead_retorno('2026-12-21', '2026-12-23'));
confere('retorno hoje', ['situacao' => 'hoje', 'dias' => 0], lead_retorno('2026-12-23', '2026-12-23'));
confere('retorno futuro', ['situacao' => 'futuro', 'dias' => 4], lead_retorno('2026-12-27', '2026-12-23'));
confere('sem retorno', null, lead_retorno(null, '2026-12-23'));

// Conversão: PF vira cliente FISICA com CPF (antes ia sempre como JURIDICA).
$cli = lead_dados_cliente(['tipo_pessoa' => 'FISICA', 'empresa' => null, 'nome_contato' => 'Marcos Vinícius Pereira', 'documento' => '52998224725', 'telefone' => '65998123344']);
confere('conversao PF', ['FISICA', 'PF', 'Marcos Vinícius Pereira', '52998224725', 'Marcos Vinícius Pereira', '52998224725'],
    [$cli['tipo_pessoa'], $cli['porte'], $cli['empresa'], $cli['documento_principal'], $cli['representante_nome'], $cli['representante_cpf']]);
$cliPj = lead_dados_cliente($pj + ['documento' => '11222333000181', 'telefone' => '6533214455']);
confere('conversao PJ', ['JURIDICA', null, 'Padaria Pão Dourado Ltda', 'Rogério Lima', '11222333000181', null],
    [$cliPj['tipo_pessoa'], $cliPj['porte'], $cliPj['empresa'], $cliPj['nome'], $cliPj['documento_principal'], $cliPj['representante_cpf']]);
confere('lead antigo sem tipo converte como empresa', 'JURIDICA', lead_dados_cliente(['empresa' => 'X', 'nome_contato' => 'Y'])['tipo_pessoa']);

// Funil: quatro leads do mesmo período.
$leads = [
    // PF digital por indicação: passou por tudo e fez a 1ª operação 9 dias depois.
    ['estagio' => 'convertido', 'historico' => ['novo', 'em_conversa', 'documentos', 'proposta', 'aprovado', 'convertido'], 'canal' => 'indicacao',
     'tipo_operacao' => 'emprestimo', 'teve_visita' => false, 'responsavel' => 'danilo', 'motivo_perda_tipo' => null, 'dias_ate_operacao' => 9, 'valor_primeira_op' => 5000.0],
    // Empresa com visita (estágio antigo no histórico), perdida na proposta por taxa.
    ['estagio' => 'perdido', 'historico' => ['novo', 'visita_agendada', 'visita_feita', 'documentos', 'proposta', 'perdido'], 'canal' => 'google',
     'tipo_operacao' => 'antecipacao', 'teve_visita' => true, 'responsavel' => 'danilo', 'motivo_perda_tipo' => 'taxa', 'dias_ate_operacao' => null, 'valor_primeira_op' => null],
    // Parou de responder logo no começo.
    ['estagio' => 'perdido', 'historico' => ['novo', 'perdido'], 'canal' => 'instagram', 'tipo_operacao' => 'emprestimo', 'teve_visita' => false,
     'responsavel' => null, 'motivo_perda_tipo' => 'sem_resposta', 'dias_ate_operacao' => null, 'valor_primeira_op' => null],
    // Em andamento, sem canal informado; histórico vazio (lead antigo): conta pelo estágio atual.
    ['estagio' => 'em_conversa', 'historico' => [], 'canal' => null, 'tipo_operacao' => null, 'teve_visita' => false,
     'responsavel' => 'danilo', 'motivo_perda_tipo' => null, 'dias_ate_operacao' => null, 'valor_primeira_op' => null],
];
$f = lead_funil($leads);
confere('funil: totais', [4, 1, 2, 1], [$f['total'], $f['convertidos'], $f['perdidos'], $f['em_andamento']]);
confere('funil: taxa 25%', 25.0, $f['taxa']);
confere('funil: tempo e valor da 1a operacao', [9, 5000.0], [$f['tempo_medio_dias'], $f['valor_primeira_op']]);
confere('funil: ate onde chegaram (visita antiga conta como conversa)',
    ['novo' => 4, 'em_conversa' => 3, 'documentos' => 2, 'proposta' => 2, 'aprovado' => 1, 'convertido' => 1], $f['etapas']);
confere('funil: atendimento digital x visita', [['digital', 3, 1, 33.3], ['visita', 1, 0, 0.0]],
    array_map(static fn($r) => [$r['chave'], $r['leads'], $r['convertidos'], $r['taxa']], $f['recortes']['atendimento']));
confere('funil: canal sem informacao vira "sem"', ['google', 'indicacao', 'instagram', 'sem'], (function () use ($f) {
    $c = array_column($f['recortes']['canal'], 'chave');
    sort($c);
    return $c;
})());
confere('funil: valor da 1a op por canal', 5000.0, array_values(array_filter($f['recortes']['canal'], static fn($r) => $r['chave'] === 'indicacao'))[0]['valor']);
confere('funil: motivos de perda', ['taxa' => 1, 'sem_resposta' => 1], $f['motivos']);
confere('funil vazio nao divide por zero', [0, 0.0, null], (function () {
    $v = lead_funil([]);
    return [$v['total'], $v['taxa'], $v['tempo_medio_dias']];
})());

// PHP 8.5 reclama de null como índice de array (lead sem canal/estágio): tem que ficar quieto.
set_error_handler(static function (int $nivel, string $msg): bool { throw new ErrorException($msg, 0, $nivel); });
confere('label de estagio nulo sem aviso', '', lead_estagio_label(null));
confere('rotulo de canal nulo sem aviso', null, lead_canal_rotulo(null));
confere('rotulo de canal conhecido', 'Indicação', lead_canal_rotulo('indicacao'));
restore_error_handler();
