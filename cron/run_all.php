<?php
/**
 * Cron único do ACM. UMA linha no crontab do app (Cloudways > Cron Job Management), a cada 5 min:
 *   (minuto = barra-5) * * * *  php /home/master/applications/<APP>/public_html/cron/run_all.php >> /tmp/acm_cron.log 2>&1
 *
 *   - Reconciliação Pix (baixa automática): toda execução
 *   - Avisos de cobrança por WhatsApp:       a cada 30 min, das 06h às 20h (quando a Z-API está configurada)
 *   - Recibo de parcela quitada por WhatsApp: toda execução (mesma chave dos avisos)
 *   - Resumo diário para quem opera:          1x por dia a partir das 08h (número em Configurações)
 *   - Limpeza do log de envios (> 400 dias):  toda execução
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/fuso_horario.php'; // sem isso o PHP de linha de comando roda em UTC

// Trava e marcas ficam no próprio app (não no /tmp compartilhado com outros apps do servidor).
$estado = dirname(__DIR__) . '/storage/cron';
if (!is_dir($estado) && !mkdir($estado, 0770, true) && !is_dir($estado)) {
    fwrite(STDERR, "não foi possível criar $estado\n");
    exit(1);
}
$trava = fopen($estado . '/run_all.lock', 'c');
if ($trava === false || !flock($trava, LOCK_EX | LOCK_NB)) {
    echo '[' . date('Y-m-d H:i:s') . "] já em execução — abortando.\n";
    exit(0);
}

require_once dirname(__DIR__) . '/db_connection.php';
require_once dirname(__DIR__) . '/pix_cobranca.php';
require_once dirname(__DIR__) . '/cobranca_automatica.php';
require_once dirname(__DIR__) . '/zapi.php';
require_once dirname(__DIR__) . '/cobranca_recibos.php';
require_once dirname(__DIR__) . '/whatsapp_log.php';
require_once dirname(__DIR__) . '/resumo_diario.php';

function cron_log(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n";
}

function cron_etapa(string $nome, callable $fn): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        cron_log("ERRO em $nome: " . $e->getMessage());
    }
}

// Avisos de WhatsApp: 1x por janela de 30 min (o cron roda a cada 5).
$slot = date('Y-m-d H:') . ((int) date('i') < 30 ? '00' : '30');
$marcaAvisos = $estado . '/avisos.slot';
if (trim((string) @file_get_contents($marcaAvisos)) !== $slot) {
    file_put_contents($marcaAvisos, $slot, LOCK_EX);
    cron_etapa('avisos_whatsapp', function () use ($pdo) {
        if (!cobranca_avisos_ligados()) {
            cron_log('avisos: desligados em Configurações');
            return;
        }
        if (!zapi_configurada()) {
            cron_log('avisos: pulado — Z-API não configurada');
            return;
        }
        if (pix_link_publico(1) === '') {
            cron_log('avisos: pulado — app_url/pix_link_secret não configurados (mensagem sairia sem link de pagamento)');
            return;
        }
        $r = cobranca_enviar_avisos($pdo, 'enviarMensagemZApi', nome_empresa_config(), 'pix_link_publico');
        cron_log("avisos: {$r['enviados']} enviados, {$r['falhas']} falhas" . ($r['motivo'] ? " — {$r['motivo']}" : ''));
    });
}

cron_etapa('reconciliar_pix', function () use ($pdo) {
    $r = pix_reconciliar($pdo, 200);
    cron_log($r['ok']
        ? "pix: {$r['verificados']} consultados, " . count($r['baixados']) . ' baixados ' . json_encode($r['baixados'])
        : 'pix: pulado — ' . $r['motivo']);
});

// Depois da reconciliação: Pix baixado agora já sai com recibo nesta mesma execução.
cron_etapa('recibos_whatsapp', function () use ($pdo) {
    if (!cobranca_avisos_ligados() || !zapi_configurada()) {
        return; // o log de avisos (a cada 30 min) já diz o motivo
    }
    $r = recibo_enviar_pendentes($pdo, 'enviarDocumentoZApi', nome_empresa_config(), recibo_rodape(cobranca_config()));
    if ($r['enviados'] + $r['falhas'] > 0) {
        cron_log("recibos: {$r['enviados']} enviados, {$r['falhas']} falhas");
    }
});

cron_etapa('resumo_diario', function () use ($pdo, $estado) {
    if (!zapi_configurada()) {
        return;
    }
    $r = resumo_enviar_se_hora($pdo, $estado . '/resumo.dia', 'enviarMensagemZApi', cobranca_config(), nome_empresa_config(), config_integracoes()['app_url']);
    if ($r !== '') {
        cron_log($r);
    }
});

cron_etapa('limpar_log_whatsapp', function () use ($pdo) {
    $n = whatsapp_log_limpar($pdo);
    if ($n > 0) {
        cron_log("log whatsapp: $n envios com mais de " . WHATSAPP_LOG_GUARDAR_DIAS . ' dias apagados');
    }
});
