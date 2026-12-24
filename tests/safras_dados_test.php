<?php
require_once __DIR__ . '/../safras_dados.php';

// --- Safra: cada mês de operações, como as parcelas já vencidas terminaram ---
$parcelas = [
    ['mes' => '2026-06', 'ops' => 2, 'parcelas' => 12, 'vencidas' => 10, 'em_dia' => 6, 'atrasadas' => 2, 'renovadas' => 1, 'abertas' => 0, 'perdidas' => 1, 'perdido' => 500.0],
    ['mes' => '2026-11', 'ops' => 1, 'parcelas' => 6, 'vencidas' => 1, 'em_dia' => 1, 'atrasadas' => 0, 'renovadas' => 0, 'abertas' => 0, 'perdidas' => 0, 'perdido' => 0.0],
];
$liberado = ['2026-06' => 2000.0, '2026-11' => 1500.0];
$s = safras_montar($parcelas, $liberado);
confere('safra: mais recente primeiro', ['2026-11', '2026-06'], array_column($s, 'mes'));
$jun = $s[1];
confere('safra: % em dia sobre as vencidas', 60.0, $jun['pct_em_dia']);
confere('safra: % com atraso', 20.0, $jun['pct_atrasadas']);
confere('safra: % renovadas', 10.0, $jun['pct_renovadas']);
confere('safra: % perdidas entre as vencidas', 10.0, $jun['pct_perdidas']);
confere('safra: pagas = em dia + com atraso (renovada nao e dinheiro)', 80.0, $jun['pct_pagas']);
confere('safra: perdido sobre o liberado', 25.0, $jun['pct_perdido']);
confere('safra: alerta de perda alta', 'alta', $jun['nivel_perda']);
confere('safra recente com poucas vencidas fica marcada', true, $s[0]['comecando']);
confere('safra madura nao fica marcada', false, $jun['comecando']);
confere('safra sem nada vencido nao divide por zero', 0.0, safras_montar([['mes' => '2026-12', 'ops' => 1, 'parcelas' => 6, 'vencidas' => 0, 'em_dia' => 0, 'atrasadas' => 0, 'renovadas' => 0, 'abertas' => 0, 'perdidas' => 0, 'perdido' => 0.0]], [])[0]['pct_em_dia']);
confere('nivel de perda: baixa / atencao / alta', ['baixa', 'atencao', 'alta'], [safras_nivel_perda(1.0), safras_nivel_perda(3.0), safras_nivel_perda(5.0)]);

// --- A cobrança funciona? Primeiro envio de cada tipo por parcela ---
$agora = '2026-12-24 10:00:00';
$envios = [
    // lembrete na véspera: pagou no dia, pagou depois, ainda não venceu (não entra na conta)
    ['tipo' => 'auto_vespera', 'enviado_em' => '2026-12-20 09:00:00', 'data_vencimento' => '2026-12-21', 'status' => 'Recebido', 'data_recebimento' => '2026-12-21 00:00:00'],
    ['tipo' => 'auto_vespera', 'enviado_em' => '2026-12-20 09:00:00', 'data_vencimento' => '2026-12-21', 'status' => 'Recebido', 'data_recebimento' => '2026-12-23 00:00:00'],
    ['tipo' => 'auto_vespera', 'enviado_em' => '2026-12-24 09:00:00', 'data_vencimento' => '2026-12-25', 'status' => 'Em Aberto', 'data_recebimento' => null],
    // atraso: pagou em 2 dias, não pagou, mandado ontem (ainda sem 3 dias, não entra)
    ['tipo' => 'auto_atraso', 'enviado_em' => '2026-12-10 09:00:00', 'data_vencimento' => '2026-12-09', 'status' => 'Recebido', 'data_recebimento' => '2026-12-12 00:00:00'],
    ['tipo' => 'auto_atraso', 'enviado_em' => '2026-12-10 09:00:00', 'data_vencimento' => '2026-12-09', 'status' => 'Em Aberto', 'data_recebimento' => null],
    ['tipo' => 'auto_atraso', 'enviado_em' => '2026-12-23 09:00:00', 'data_vencimento' => '2026-12-20', 'status' => 'Em Aberto', 'data_recebimento' => null],
];
$ef = cobranca_efeito_resumo($envios, $agora);
confere('lembrete: conta so as que ja venceram', [2, 1, 50.0, 1], [$ef['auto_vespera']['base'], $ef['auto_vespera']['pagas'], $ef['auto_vespera']['pct'], $ef['auto_vespera']['aguardando']]);
confere('atraso: pagou em ate 3 dias da mensagem', [2, 1, 50.0, 1], [$ef['auto_atraso']['base'], $ef['auto_atraso']['pagas'], $ef['auto_atraso']['pct'], $ef['auto_atraso']['aguardando']]);
confere('tipo sem envio aparece zerado', [0, null], [$ef['manual']['base'], $ef['manual']['pct']]);
