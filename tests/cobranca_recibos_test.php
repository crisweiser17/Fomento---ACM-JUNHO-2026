<?php
require_once __DIR__ . '/../cobranca_recibos.php';
require_once __DIR__ . '/../whatsapp_log.php';

$msg = mensagem_recibo_parcela(['nome' => 'MARIA SOUZA', 'empresa' => 'LCMX', 'numero' => 3, 'total' => 10,
    'valor_pago' => 870.0, 'data' => '2026-12-22 00:00:00', 'forma' => 'Pix']);
confere('recibo cumprimenta pelo primeiro nome', true, strpos($msg, 'Olá, Maria!') === 0);
confere('recibo diz a parcela e a empresa', true, strpos($msg, 'parcela 3/10 do seu contrato com a LCMX') !== false);
confere('recibo leva valor pago', true, strpos($msg, 'Valor pago: R$ 870,00') !== false);
confere('recibo leva a data em pt-BR', true, strpos($msg, 'Data do pagamento: 22/12/2026') !== false);
confere('recibo leva a forma', true, strpos($msg, 'Forma: Pix') !== false);

$semForma = mensagem_recibo_parcela(['nome' => '', 'empresa' => '', 'numero' => 1, 'total' => 1,
    'valor_pago' => 50.0, 'data' => '2026-12-22', 'forma' => null]);
confere('sem forma, linha some', false, strpos($semForma, 'Forma:') !== false);
confere('sem empresa, sem "com a"', false, strpos($semForma, 'com a') !== false);

$base = ['devedor_nome' => 'JOSE', 'numero_parcela' => 1, 'total_parcelas' => 2, 'valor_recebido' => '100.00',
    'data_recebimento' => '2026-12-22 00:00:00', 'forma_recebimento' => 'Pix'];
$plano = recibo_planejar([
    array_merge($base, ['id' => 7, 'telefone_cobranca' => '(19) 99888-7777']),
    array_merge($base, ['id' => 8, 'telefone_cobranca' => '123']),
], 'LCMX');
confere('telefone inválido fica de fora', [7], array_column($plano, 'id'));
confere('telefone normalizado no recibo', '5519998887777', $plano[0]['telefone']);
confere('valor vindo do banco como string vira moeda', true, strpos($plano[0]['mensagem'], 'R$ 100,00') !== false);

confere('rótulo do recibo', 'Recibo', whatsapp_log_tipo('auto_recibo')[0]);
confere('tipo desconhecido aparece como veio', 'outro', whatsapp_log_tipo('outro')[0]);
confere('200 = enviado', 'Enviado', whatsapp_log_situacao('auto_atraso', 200)[0]);
confere('erro mostra o HTTP', 'Falhou (HTTP 400)', whatsapp_log_situacao('auto_atraso', 400)[0]);
confere('sem resposta = falhou sem conexão', 'Falhou (sem resposta)', whatsapp_log_situacao('auto_recibo', 0)[0]);
confere('manual = só abriu o WhatsApp', 'Aberto no WhatsApp', whatsapp_log_situacao('manual', null)[0]);
confere('manual enviado pela linha = enviado', 'Enviado', whatsapp_log_situacao('manual', 200)[0]);
confere('manual que falhou mostra o HTTP', 'Falhou (HTTP 500)', whatsapp_log_situacao('manual', 500)[0]);
