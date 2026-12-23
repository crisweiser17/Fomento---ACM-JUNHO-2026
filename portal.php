<?php
// Portal PÚBLICO do cliente (sem login): o que pagar agora + próximas parcelas. Link assinado: portal.php?c=..&t=..
require_once 'fuso_horario.php';
require_once 'db_connection.php';
require_once 'portal_cliente.php';
require_once 'whatsapp_helpers.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer'); // o token está na URL: não vazar para wa.me/pix.php
header('Cache-Control: no-store');

$clienteId = (int) ($_GET['c'] ?? 0);
$token = (string) ($_GET['t'] ?? '');
$cfg = portal_config();
$cliente = null;
if ($clienteId > 0 && portal_ligado($cfg) && portal_assinatura_valida($clienteId, $token, (string) config_integracoes()['pix_link_secret'])) {
    $stmt = $pdo->prepare('SELECT id, nome FROM clientes WHERE id = ?');
    $stmt->execute([$clienteId]);
    $cliente = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$cliente) {
    http_response_code(404);
}

$empresa = nome_empresa_cobranca($cfg);
$whats = link_whatsapp($cfg['empresa_whatsapp'] ?? '');
$p = $cliente ? portal_montar(portal_parcelas($pdo, $clienteId), date('Y-m-d')) : null;
$pagas = $cliente ? portal_qtd_pagas($pdo, $clienteId) : 0;
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$LISTA_VISIVEL = 3;

function portal_quando(array $l): string
{
    if ($l['atrasada']) {
        return 'Atrasada desde ' . data_br($l['venc']);
    }
    return $l['venc'] === date('Y-m-d') ? 'Vence hoje' : 'Vence dia ' . data_br($l['venc']);
}

function portal_detalhe(array $l): string
{
    if ($l['juros'] > 0.009) {
        return 'com ' . moeda_br($l['juros']) . ' de juros por atraso';
    }
    return $l['parcial'] > 0.009 ? 'você já pagou ' . moeda_br($l['parcial']) . ' desta parcela' : '';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $h($empresa !== '' ? "Suas parcelas · {$empresa}" : 'Suas parcelas'); ?></title>
    <style>
        :root { --bg: #f6f8fb; --card: #fff; --line: #e3e8ef; --soft: #eef2f7; --txt: #0f172a; --muted: #64748b;
                --ok: #198754; --bad: #b02a37; --bad-bg: #fff6f6; --bad-line: #f3c2c7; --link: #0a4ea8; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0f1520; --card: #172031; --line: #2a3548; --soft: #1e293b; --txt: #e8edf5; --muted: #94a3b8;
                    --ok: #1f9d63; --bad: #f08a94; --bad-bg: #2a1a20; --bad-line: #6b2e37; --link: #7fb0ff; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--txt); font: 16px/1.4 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 480px; margin: 0 auto; padding: 20px 16px 32px; }
        .emp { font-size: 14px; color: var(--muted); }
        h1 { font-size: 24px; margin: 2px 0 8px; }
        h2 { font-size: 17px; margin: 20px 0 8px; }
        .agora { background: var(--card); border: 2px solid var(--line); border-radius: 16px; padding: 16px; margin-bottom: 12px; text-align: center; }
        .agora.atrasada { border-color: var(--bad-line); background: var(--bad-bg); }
        .agora .quando { color: var(--muted); }
        .agora.atrasada .quando { color: var(--bad); font-weight: 700; }
        .agora .valor { font-size: 32px; font-weight: 800; margin: 4px 0 2px; font-variant-numeric: tabular-nums; }
        .agora .det { font-size: 13px; color: var(--muted); min-height: 1.2em; margin-bottom: 12px; }
        .pagar { display: block; border-radius: 12px; padding: 15px; font-size: 18px; font-weight: 700; background: var(--ok); color: #fff; text-decoration: none; }
        .lista { background: var(--card); border: 1px solid var(--line); border-radius: 16px; overflow: hidden; }
        .linha { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; gap: 12px; align-items: center; padding: 14px 16px; font-size: 17px; color: inherit; text-decoration: none; }
        .linha + .linha, details .linha:first-child, summary { border-top: 1px solid var(--soft); }
        .linha .valor { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .linha .ir { color: var(--ok); font-weight: 700; font-size: 16px; white-space: nowrap; }
        .linha.atrasada .data { color: var(--bad); font-weight: 600; }
        summary { list-style: none; cursor: pointer; text-align: center; padding: 14px; font-weight: 600; color: var(--link); }
        summary::-webkit-details-marker { display: none; }
        details[open] summary { display: none; }
        .vazio { background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 24px 16px; text-align: center; }
        .vazio b { display: block; font-size: 18px; margin-bottom: 4px; }
        .resumo { text-align: center; color: var(--muted); padding: 20px 0 8px; font-size: 15px; }
        .whats { display: block; border: 2px solid var(--line); border-radius: 12px; padding: 13px; text-align: center; font-weight: 600; color: var(--txt); text-decoration: none; background: var(--card); margin-top: 8px; }
    </style>
</head>
<body>
<main>
<?php if (!$cliente): ?>
    <div class="vazio" style="margin-top:24px"><b>Link inválido ou expirado</b>Peça um link novo para quem te atende.</div>
<?php else: ?>
    <?php if ($empresa !== ''): ?><div class="emp"><?php echo $h($empresa); ?></div><?php endif; ?>
    <h1>Olá<?php echo primeiro_nome($cliente['nome']) !== '' ? ', ' . $h(primeiro_nome($cliente['nome'])) : ''; ?></h1>

    <?php if (!$p['cartoes']): ?>
        <div class="vazio"><b>Você não tem parcelas em aberto</b>Está tudo pago. Obrigado!</div>
    <?php else: ?>
        <h2><?php echo $h($p['titulo']); ?></h2>
        <?php foreach ($p['cartoes'] as $l): $link = pix_link_publico($l['id']); ?>
            <div class="agora<?php echo $l['atrasada'] ? ' atrasada' : ''; ?>">
                <div class="quando"><?php echo $h(portal_quando($l)); ?></div>
                <div class="valor"><?php echo $h(moeda_br($l['valor'])); ?></div>
                <div class="det"><?php echo $h(portal_detalhe($l)); ?></div>
                <?php if ($link !== ''): ?><a class="pagar" href="<?php echo $h($link); ?>">Pagar com Pix</a><?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php if ($p['lista']): ?>
            <h2>Depois</h2>
            <div class="lista">
                <?php foreach ($p['lista'] as $i => $l): $link = pix_link_publico($l['id']); ?>
                    <?php if ($i === $LISTA_VISIVEL): ?><details><summary>Ver todas (<?php echo count($p['lista']); ?>)</summary><?php endif; ?>
                    <a class="linha<?php echo $l['atrasada'] ? ' atrasada' : ''; ?>" href="<?php echo $h($link ?: '#'); ?>">
                        <span class="data"><?php echo $h(data_br($l['venc'])); ?></span>
                        <span class="valor"><?php echo $h(moeda_br($l['valor'])); ?></span>
                        <?php if ($link !== ''): ?><span class="ir">Pagar ›</span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <?php if (count($p['lista']) > $LISTA_VISIVEL): ?></details><?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="resumo">
            <?php if ($pagas > 0): ?>Você já pagou <?php echo $pagas . ($pagas === 1 ? ' parcela' : ' parcelas'); ?>.<br><?php endif; ?>
            Falta pagar <?php echo $h(moeda_br($p['falta'])); ?> no total.
        </div>
    <?php endif; ?>

    <?php if ($whats !== ''): ?>
        <a class="whats" href="<?php echo $h($whats); ?>" target="_blank" rel="noopener">Dúvida? Fale com <?php echo $empresa !== '' ? 'a ' . $h($empresa) : 'a gente'; ?> no WhatsApp</a>
    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
