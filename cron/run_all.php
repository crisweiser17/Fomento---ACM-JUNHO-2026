<?php
/**
 * Cron único do ACM. UMA linha no crontab do app (Cloudways > Cron Job Management), a cada 5 min:
 *   (minuto = barra-5) * * * *  php /home/master/applications/<APP>/public_html/cron/run_all.php >> /tmp/acm_cron.log 2>&1
 *
 *   - Reconciliação Pix (baixa automática): toda execução
 *   - Avisos de cobrança por WhatsApp:       a cada 30 min (quando configurado)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__));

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

cron_etapa('reconciliar_pix', function () use ($pdo) {
    $r = pix_reconciliar($pdo, 200);
    cron_log($r['ok']
        ? "pix: {$r['verificados']} consultados, " . count($r['baixados']) . ' baixados ' . json_encode($r['baixados'])
        : 'pix: pulado — ' . $r['motivo']);
});
