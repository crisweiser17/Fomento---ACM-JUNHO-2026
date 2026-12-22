<?php
// Página PÚBLICA de pagamento de uma parcela (sem login). Link assinado: pix.php?id=..&t=..
require_once 'fuso_horario.php';
require_once 'db_connection.php';
require_once 'pix_cobranca.php';
require_once 'functions.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$id = (int) ($_GET['id'] ?? 0);
$token = (string) ($_GET['t'] ?? '');
$segredo = (string) config_integracoes()['pix_link_secret'];

$res = null;
$erro = '';
if ($id <= 0 || !pix_assinatura_valida($id, $token, $segredo)) {
    http_response_code(404);
    $erro = 'Link de pagamento inválido ou expirado.';
} else {
    $res = pix_cobranca_recebivel($pdo, $id);
    $erro = $res['erro'];
}
$r = $res['recebivel'] ?? null;
$primeiroNome = $r ? explode(' ', trim((string) $r['devedor_nome']))[0] : '';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pagamento Pix</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #f3f5f9; }
        .pix-card { max-width: 440px; margin: 24px auto; padding: 0 16px; }
        .pix-card .card { border: 0; border-radius: 16px; box-shadow: 0 6px 24px rgba(15, 23, 42, .08); }
        .valor { font-size: 2rem; font-weight: 700; }
        #qrcode { display: flex; justify-content: center; margin: 16px 0; }
        #qrcode img, #qrcode canvas { max-width: 100%; height: auto; }
        .copia { font-family: ui-monospace, monospace; font-size: .75rem; word-break: break-all; background: #f8fafc; border-radius: 8px; padding: 10px; }
    </style>
</head>
<body>
<main class="pix-card">
    <div class="card">
        <div class="card-body p-4">
            <?php if ($erro !== ''): ?>
                <div class="text-center py-4">
                    <i class="bi bi-exclamation-circle text-danger" style="font-size:2.5rem"></i>
                    <p class="mt-3 mb-0"><?php echo htmlspecialchars($erro); ?></p>
                </div>
            <?php elseif ($res['pago']): ?>
                <div class="text-center py-4" id="pago">
                    <i class="bi bi-check-circle-fill text-success" style="font-size:3rem"></i>
                    <h1 class="h4 mt-3">Pagamento confirmado</h1>
                    <p class="text-muted mb-0">Obrigado<?php echo $primeiroNome ? ', ' . htmlspecialchars($primeiroNome) : ''; ?>! Esta parcela está quitada.</p>
                </div>
            <?php else: ?>
                <div id="aguardando">
                    <p class="text-muted mb-1">Olá<?php echo $primeiroNome ? ', ' . htmlspecialchars($primeiroNome) : ''; ?></p>
                    <h1 class="h5 mb-3">Parcela <?php echo (int) $r['numero_parcela']; ?> de <?php echo (int) $r['total_parcelas']; ?> · vence <?php echo htmlspecialchars(formatDate($r['data_vencimento'])); ?></h1>
                    <div class="valor"><?php echo htmlspecialchars(formatCurrency($res['valor'])); ?></div>
                    <?php $saldo = (float) $r['valor_original'] - (float) $r['valor_pago_parcial']; ?>
                    <?php if ($saldo < (float) $r['valor_original'] - 0.009): ?>
                        <div class="small text-muted">Saldo da parcela: <?php echo htmlspecialchars(formatCurrency($r['valor_original'])); ?> − <?php echo htmlspecialchars(formatCurrency($r['valor_pago_parcial'])); ?> já pago</div>
                    <?php endif; ?>
                    <?php if ($res['valor'] > $saldo + 0.009): ?>
                        <div class="small text-muted">Valor <?php echo htmlspecialchars(formatCurrency($saldo)); ?> + multa e juros de atraso até hoje</div>
                    <?php endif; ?>

                    <div id="qrcode" aria-label="QR Code Pix"></div>

                    <label class="form-label small text-muted mb-1" for="copia">Pix copia e cola</label>
                    <div class="copia" id="copia"><?php echo htmlspecialchars($res['copia_cola']); ?></div>
                    <button type="button" class="btn btn-primary w-100 mt-3" id="btn-copiar"><i class="bi bi-clipboard"></i> Copiar código Pix</button>

                    <?php if ($res['modo'] === 'dinamico'): ?>
                        <p class="small text-muted text-center mt-3 mb-0"><span class="spinner-border spinner-border-sm"></span> Esperando o pagamento — esta página confirma sozinha.</p>
                    <?php elseif ($res['aviso'] !== ''): ?>
                        <p class="small text-warning-emphasis text-center mt-3 mb-0"><?php echo htmlspecialchars($res['aviso']); ?></p>
                    <?php endif; ?>
                </div>
                <div class="text-center py-4 d-none" id="pago">
                    <i class="bi bi-check-circle-fill text-success" style="font-size:3rem"></i>
                    <h1 class="h4 mt-3">Pagamento confirmado</h1>
                    <p class="text-muted mb-0">Obrigado! Esta parcela está quitada.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php if ($erro === '' && $res && !$res['pago']): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(function () {
    const codigo = <?php echo json_encode($res['copia_cola']); ?>;
    if (window.QRCode) new QRCode(document.getElementById('qrcode'), { text: codigo, width: 240, height: 240, correctLevel: QRCode.CorrectLevel.M });

    const btn = document.getElementById('btn-copiar');
    btn.addEventListener('click', async function () {
        try { await navigator.clipboard.writeText(codigo); }
        catch (e) { const r = document.createRange(); r.selectNodeContents(document.getElementById('copia')); getSelection().removeAllRanges(); getSelection().addRange(r); document.execCommand('copy'); }
        btn.innerHTML = '<i class="bi bi-check2"></i> Código copiado';
        setTimeout(() => { btn.innerHTML = '<i class="bi bi-clipboard"></i> Copiar código Pix'; }, 2500);
    });

    <?php if ($res['modo'] === 'dinamico'): ?>
    const url = 'pix_status.php?' + new URLSearchParams({ id: <?php echo (int) $id; ?>, t: <?php echo json_encode($token); ?> });
    let tentativas = 0;
    const timer = setInterval(async function () {
        if (++tentativas > 180) return clearInterval(timer); // ~15 min
        try {
            const j = await (await fetch(url, { cache: 'no-store' })).json();
            if (j.pago) {
                clearInterval(timer);
                document.getElementById('aguardando').classList.add('d-none');
                document.getElementById('pago').classList.remove('d-none');
            }
        } catch (e) { /* tenta de novo no próximo ciclo */ }
    }, 5000);
    <?php endif; ?>
})();
</script>
<?php endif; ?>
</body>
</html>
