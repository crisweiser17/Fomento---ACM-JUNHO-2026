<?php
require_once __DIR__ . '/../parentes.php';

[$lista, $erro] = normalizarParentes([]);
confere('sem parentes e valido', [[], null], [$lista, $erro]);

[$lista, $erro] = normalizarParentes([
    ['nome' => '  Maria Silva ', 'relacao' => 'Mãe', 'telefone' => '(19) 99888-7777', 'rede_social' => ' @maria ', 'id' => '5'],
    ['nome' => '', 'relacao' => '', 'telefone' => '', 'rede_social' => ''],
]);
confere('linha toda vazia e ignorada', 1, count($lista));
confere('nome aparado', 'Maria Silva', $lista[0]['nome']);
confere('telefone so digitos', '19998887777', $lista[0]['telefone']);
confere('rede social aparada', '@maria', $lista[0]['rede_social']);
confere('id vira inteiro', 5, $lista[0]['id']);
confere('ordem comeca em 1', 1, $lista[0]['ordem']);
confere('sem erro', null, $erro);

[, $erro] = normalizarParentes([['nome' => '', 'telefone' => '(19) 99888-7777']]);
confere('telefone sem nome da erro', true, is_string($erro) && strpos($erro, 'nome') !== false);

[, $erro] = normalizarParentes([['nome' => 'A'], ['nome' => 'B'], ['nome' => 'C'], ['nome' => 'D']]);
confere('mais de 3 da erro', true, is_string($erro) && strpos($erro, '3') !== false);

[$lista] = normalizarParentes([['nome' => 'A', 'relacao' => 'Hacker']]);
confere('relacao fora da lista vira Outro', 'Outro', $lista[0]['relacao']);

[, $erro] = normalizarParentes([['nome' => 'A', 'telefone' => '1234']]);
confere('telefone incompleto da erro', true, is_string($erro) && strpos($erro, 'telefone') !== false);

// Contato de referência: obrigatório no cadastro novo de pessoa física (cliente que some)
$comTel = [['nome' => 'Maria', 'telefone' => '19998887777']];
$semTel = [['nome' => 'Maria', 'telefone' => null]];
confere('referencia: PF novo sem ninguem bloqueia', true, is_string(parentes_erro_referencia([], true, true)));
confere('referencia: PF novo com parente sem telefone bloqueia', true, is_string(parentes_erro_referencia($semTel, true, true)));
confere('referencia: PF novo com telefone passa', null, parentes_erro_referencia($comTel, true, true));
confere('referencia: edicao de cliente antigo nao trava', null, parentes_erro_referencia([], true, false));
confere('referencia: PJ nao exige', null, parentes_erro_referencia([], false, true));
confere('referencia: falta em quem ja existe vira aviso', true, parentes_falta_referencia($semTel) && !parentes_falta_referencia($comTel));
