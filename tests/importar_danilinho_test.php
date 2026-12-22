<?php
require_once __DIR__ . '/../scripts/importar_danilinho.php';

confere('paga vira Recebido', 'Recebido', dan_status('Paga'));
confere('vencida segue Em Aberto', 'Em Aberto', dan_status('Vencida'));
confere('perdida vira Perdido', 'Perdido', dan_status('Perdida (em aberto)'));
confere('pix minusculo normalizado', 'Pix', dan_forma('pix'));
confere('forma vazia vira null', null, dan_forma(' '));
confere('abatimento mantido', 'Abatimento em Renovação', dan_forma('Abatimento em Renovação'));

confere('usa parte sem juros quando soma o emprestado', [166.67, 166.67, 166.67, 166.67, 166.67, 166.65],
    dan_capital(1000, array_fill(0, 6, 360.0), array_fill(0, 6, 166.67)));
confere('baixa sem parte sem juros reparte pelo valor', [142.86, 857.14],
    dan_capital(1000, [360.0, 2160.0], [166.67, 0.0]));
confere('parcelas zeradas repartem igual', [500.0, 500.0], dan_capital(1000, [0.0, 0.0], [0.0, 0.0]));
confere('sem parcelas', [], dan_capital(1000, [], []));

confere('116% em 6x de 360 ~ 27,7% a.m.', 0.277, round(dan_taxa_mensal(1000, 6, 360, 'Mensal'), 3));
confere('juros zero', 0.0, dan_taxa_mensal(1200, 4, 300, 'Semanal'));

$c = ['Data de nascimento' => '1988-07-23', 'Indicação' => '', 'Grupo' => '', 'Endereço secundário' => '',
    'Observação' => 'pagadora', 'Status' => 'Inativo'];
confere('anotacoes guardam o que nao tem campo', "Nascimento: 1988-07-23\nObservação: pagadora\nSituação no Danilinho: Inativo", dan_anotacoes($c));

// Quem deu a baixa no Danilinho (receber.usuario_pgto: 0 = o próprio sistema pelo Pix do Santander).
confere('usuário 0 = baixa automática Santander', ['pix', null], dan_baixa(['usuario_pgto' => '0', 'tem_e2e' => '0', 'forma' => 'Pix', 'nome' => '']));
confere('sem usuário mas com E2E = Santander', ['pix', null], dan_baixa(['usuario_pgto' => 'NULL', 'tem_e2e' => '1', 'forma' => 'Pix', 'nome' => '']));
confere('sem usuário e sem E2E = sem registro', ['migracao', null], dan_baixa(['usuario_pgto' => 'NULL', 'tem_e2e' => '0', 'forma' => 'pix', 'nome' => '']));
confere('usuário com nome = manual', ['manual', 'Danilo Baio'], dan_baixa(['usuario_pgto' => '15', 'tem_e2e' => '0', 'forma' => 'Pix', 'nome' => 'Danilo Baio']));
confere('usuário apagado vira número', ['manual', 'usuário #11 do sistema antigo'], dan_baixa(['usuario_pgto' => '11', 'tem_e2e' => '0', 'forma' => 'Dinheiro', 'nome' => 'NULL']));
confere('abatimento = renovação', ['renovacao', 'Danilo Baio'], dan_baixa(['usuario_pgto' => '15', 'tem_e2e' => '0', 'forma' => 'Abatimento em Renovação', 'nome' => 'Danilo Baio']));
