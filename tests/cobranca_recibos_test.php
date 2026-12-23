<?php
require_once __DIR__ . '/../cobranca_recibos.php';
require_once __DIR__ . '/../whatsapp_log.php';

$msg = mensagem_recibo_parcela(['nome' => 'MARIA SOUZA', 'empresa' => 'LCMX', 'numero' => 3, 'total' => 10,
    'valor_pago' => 870.0, 'data' => '2026-12-22 00:00:00', 'forma' => 'Pix']);
confere('recibo: texto aprovado', "Oi, Maria! Recebemos o pagamento da parcela 3/10 com a LCMX.\n"
    . "R\$ 870,00 · 22/12/2026 · Pix\n\nO recibo vai em PDF aqui. Obrigado!", $msg);

$semForma = mensagem_recibo_parcela(['nome' => '', 'empresa' => '', 'numero' => 1, 'total' => 1,
    'valor_pago' => 50.0, 'data' => '2026-12-22', 'forma' => null]);
confere('recibo sem forma, sem nome e sem empresa', "Oi! Recebemos o pagamento da parcela 1/1.\n"
    . "R\$ 50,00 · 22/12/2026\n\nO recibo vai em PDF aqui. Obrigado!", $semForma);

$base = ['devedor_nome' => 'JOSE', 'numero_parcela' => 1, 'total_parcelas' => 2, 'valor_recebido' => '100.00',
    'data_recebimento' => '2026-12-22 00:00:00', 'forma_recebimento' => 'Pix'];
$plano = recibo_planejar([
    array_merge($base, ['id' => 7, 'telefone_cobranca' => '(19) 99888-7777']),
    array_merge($base, ['id' => 8, 'telefone_cobranca' => '123']),
], 'LCMX');
confere('telefone inválido fica de fora', [7], array_column($plano, 'id'));
confere('telefone normalizado no recibo', '5519998887777', $plano[0]['telefone']);
confere('valor vindo do banco como string vira moeda', true, strpos($plano[0]['mensagem'], 'R$ 100,00') !== false);
confere('nome do arquivo do PDF leva a parcela', 'Recibo_Parcela_1-2.pdf', $plano[0]['arquivo']);
confere('dados do PDF: valor e data em pt-BR', ['R$ 100,00', '22/12/2026', 'Parcela 1/2'],
    [$plano[0]['recibo']['valor'], $plano[0]['recibo']['data'], $plano[0]['recibo']['parcela']]);

$pdf = recibo_pdf($plano[0]['recibo'] + ['empresa' => 'LCMX CRED', 'rodape' => 'CNPJ 1']);
confere('recibo_pdf gera um PDF', '%PDF-', substr($pdf, 0, 5));
confere('PDF de uma página', 1, preg_match_all('#/Type /Page\b#', $pdf));

confere('rodapé com CNPJ e WhatsApp formatado', 'CNPJ 63.671.708/0001-94 · (19) 99657-2765',
    recibo_rodape(['empresa_documento' => '63.671.708/0001-94', 'empresa_whatsapp' => '19996572765']));
confere('rodapé vazio', 'Recibo digital', recibo_rodape([]));

confere('rótulo do recibo', 'Recibo', whatsapp_log_tipo('auto_recibo')[0]);
confere('tipo desconhecido aparece como veio', 'outro', whatsapp_log_tipo('outro')[0]);
confere('200 = enviado', 'Enviado', whatsapp_log_situacao('auto_atraso', 200)[0]);
confere('erro mostra o HTTP', 'Falhou (HTTP 400)', whatsapp_log_situacao('auto_atraso', 400)[0]);
confere('sem resposta = falhou sem conexão', 'Falhou (sem resposta)', whatsapp_log_situacao('auto_recibo', 0)[0]);
confere('manual = só abriu o WhatsApp', 'Aberto no WhatsApp', whatsapp_log_situacao('manual', null)[0]);
confere('manual enviado pela linha = enviado', 'Enviado', whatsapp_log_situacao('manual', 200)[0]);
confere('manual que falhou mostra o HTTP', 'Falhou (HTTP 500)', whatsapp_log_situacao('manual', 500)[0]);
