<?php
require_once __DIR__ . '/../resumo_diario.php';

$dados = [
    'entrou' => ['valor' => 3240.0, 'qtd' => 6, 'pix' => 5],
    'vence_hoje' => ['valor' => 1120.0, 'qtd' => 2],
    'atrasado' => ['total' => 5300.0, 'qtd' => 4, 'devedores' => [
        ['linhas' => [['devedor_nome' => 'SAMARA BUZZONI']], 'qtd' => 2, 'total_atual' => 4400.0, 'dias_max' => 2],
        ['linhas' => [['devedor_nome' => 'JONATAS NOLASCO']], 'qtd' => 1, 'total_atual' => 560.0, 'dias_max' => 4],
        ['linhas' => [['devedor_nome' => 'LUANA MARIANO']], 'qtd' => 1, 'total_atual' => 340.0, 'dias_max' => 1],
    ]],
];
$msg = mensagem_resumo_diario($dados, 'LCMX', '2026-12-24', 'https://app.test/', 2);
confere('resumo: titulo com dia e empresa', true, str_starts_with($msg, 'Resumo de qui, 24/12 · LCMX'));
confere('resumo: entrou ontem com Pix automatico', true, str_contains($msg, 'Entrou ontem: R$ 3.240,00 (6 parcelas, 5 pelo Pix automático)'));
confere('resumo: vence hoje', true, str_contains($msg, 'Vence hoje: R$ 1.120,00 (2 parcelas)'));
confere('resumo: atraso com totais', true, str_contains($msg, 'Em atraso: R$ 5.300,00 · 4 parcelas · 3 clientes'));
confere('resumo: lista quem nao pagou, maior primeiro', true, str_contains($msg, "• SAMARA BUZZONI: R\$ 4.400,00 · 2 parcelas · 2 dias\n• JONATAS NOLASCO: R\$ 560,00 · 1 parcela · 4 dias"));
confere('resumo: corta a lista e diz quantos faltam', true, str_contains($msg, '+1 cliente') && !str_contains($msg, 'LUANA'));
confere('resumo: link da cobranca', true, str_ends_with($msg, 'Cobrança completa: https://app.test/cobranca.php'));

$vazio = mensagem_resumo_diario(['entrou' => ['valor' => 0.0, 'qtd' => 0, 'pix' => 0], 'vence_hoje' => ['valor' => 0.0, 'qtd' => 0],
    'atrasado' => ['total' => 0.0, 'qtd' => 0, 'devedores' => []]], '', '2026-12-25', '', 10);
confere('resumo vazio: frases curtas, sem link sem app_url', true,
    str_contains($vazio, 'Entrou ontem: nada') && str_contains($vazio, 'Vence hoje: nada') && str_contains($vazio, 'Em atraso: ninguém') && !str_contains($vazio, 'cobranca.php'));
confere('resumo vazio sem empresa: titulo so com o dia', true, str_starts_with($vazio, "Resumo de sex, 25/12\n"));

confere('hora: antes das 8h nao manda', false, resumo_hora_de_enviar('07:59', '2026-12-24', null));
confere('hora: 8h manda', true, resumo_hora_de_enviar('08:00', '2026-12-24', null));
confere('hora: ja mandou hoje nao repete', false, resumo_hora_de_enviar('09:00', '2026-12-24', '2026-12-24'));
confere('hora: depois das 20h nao manda mais (servidor estava fora)', false, resumo_hora_de_enviar('20:00', '2026-12-24', '2026-12-23'));
confere('telefone guardado so com digitos', '19996572765', resumo_telefone_config('(19) 99657-2765'));
