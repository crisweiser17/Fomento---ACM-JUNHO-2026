<?php
// Portado de DanilinhoCred tests/whatsapp_lib_test.php
require_once __DIR__ . '/../whatsapp_linha.php';

$atual = ['zapi_instancia' => 'INST-VELHA', 'zapi_token' => 'TOK-VELHO', 'zapi_client_token' => 'CT-VELHO'];

confere('campos em branco mantem tudo', $atual, whatsapp_mesclar_credenciais($atual, ['instancia' => '', 'token' => ' ', 'client_token' => '']));
confere('troca so o que veio preenchido', ['zapi_instancia' => 'INST-NOVA', 'zapi_token' => 'TOK-VELHO', 'zapi_client_token' => 'CT-VELHO'],
    whatsapp_mesclar_credenciais($atual, ['instancia' => ' INST-NOVA ', 'token' => '', 'client_token' => '']));
confere('checkbox remove o client-token', ['zapi_instancia' => 'INST-VELHA', 'zapi_token' => 'TOK-VELHO', 'zapi_client_token' => ''],
    whatsapp_mesclar_credenciais($atual, ['client_token' => 'CT-NOVO', 'limpar_client_token' => '1']));
confere('config vazia sem POST fica vazia', ['zapi_instancia' => '', 'zapi_token' => '', 'zapi_client_token' => ''],
    whatsapp_mesclar_credenciais([], []));

confere('200 nao e erro', null, whatsapp_erro_credencial(200));
confere('400 = instancia/token errados', true, strpos(whatsapp_erro_credencial(400), 'instância') !== false);
confere('403 = client-token recusado', true, strpos(whatsapp_erro_credencial(403), 'Client-Token') !== false);
confere('0 = sem resposta', true, strpos(whatsapp_erro_credencial(0), 'sem resposta') !== false);
confere('500 cai no generico', true, strpos(whatsapp_erro_credencial(500), 'HTTP 500') !== false);

confere('final do token mostra so 4', '…CDEF', whatsapp_final_token('ABCDEF'));
confere('final do token vazio', '', whatsapp_final_token(''));
