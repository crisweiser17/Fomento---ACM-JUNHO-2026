<?php require_once 'auth_check.php'; ?>
<?php
// Safras e cobrança: como cada mês de empréstimos está pagando e se o WhatsApp faz o cliente pagar.
// Dados: safras_dados.php
require_once 'db_connection.php';
require_once 'safras_dados.php';

$safras = [];
$efeito = cobranca_efeito_resumo([], date('Y-m-d H:i:s'));
$desde = null;
$erro = false;
try {
    $safras = safras_buscar($pdo);
    $efeito = cobranca_efeito_buscar($pdo);
    $desde = cobranca_efeito_desde($pdo);
} catch (PDOException $e) {
    error_log('relatorio_safras: ' . $e->getMessage());
    $erro = true;
}

$brl = static fn($v) => 'R$ ' . number_format((float) $v, 0, ',', '.');
$pct = static fn($v) => number_format((float) $v, 0, ',', '.') . '%';
$meses = [1 => 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$mesTxt = static fn(string $ym) => $meses[(int) substr($ym, 5, 2)] . '/' . substr($ym, 2, 2);
$NIVEL = ['baixa' => 'sf-ok', 'atencao' => 'sf-warn', 'alta' => 'sf-bad'];

$pageTitle = 'Safras e cobrança';
require_once 'head.php';
?>
    <style>
        .sf-table { width: 100%; border-collapse: collapse; font-size: .88rem; }
        .sf-table th { font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; color: var(--neutral); font-weight: 600; padding: 8px 6px; border-bottom: 1px solid var(--border); text-align: right; white-space: nowrap; }
        .sf-table th:first-child, .sf-table td:first-child { text-align: left; }
        .sf-table td { padding: 9px 6px; border-bottom: 1px solid var(--border); text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .sf-table tr:last-child td { border-bottom: 0; }
        .sf-table .mes { font-weight: 700; }
        .sf-table .mes small { display: block; font-weight: 400; color: var(--neutral); font-size: .74rem; }
        .sf-table tr.comecando td { color: var(--neutral); }
        .sf-pill { display: inline-block; padding: 1px 8px; border-radius: 999px; font-weight: 700; }
        .sf-ok { background: var(--app-profit-soft); color: var(--app-profit); }
        .sf-warn { background: var(--app-warn-soft); color: var(--app-warn); }
        .sf-bad { background: var(--app-danger-soft); color: var(--app-danger); }
        .sf-efeito { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--app-gap, 12px); }
        .sf-card { border: 1px solid var(--border); border-radius: var(--app-radius-lg, 10px); padding: 14px 16px; background: var(--surface); }
        .sf-card .t { font-weight: 700; }
        .sf-card .v { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; margin-top: 4px; }
        .sf-card .d { font-size: .8rem; color: var(--neutral); }
        @media (max-width: 767.98px) {
            /* tabela vira cartão: rótulo em cada célula, sem rolagem lateral */
            .sf-table thead { display: none; }
            .sf-table tr { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 12px; padding: 12px 4px; border-bottom: 1px solid var(--border); }
            .sf-table td { border: 0; padding: 0; text-align: left; white-space: normal; }
            .sf-table td::before { content: attr(data-label); display: block; font-size: .7rem; text-transform: uppercase; letter-spacing: .03em; color: var(--neutral); }
            .sf-table td.mes { grid-column: 1 / -1; }
            .sf-table td.mes::before { content: none; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">
        <div class="page-toolbar">
            <div>
                <h1><i class="bi bi-calendar3-range text-info"></i> Safras e cobrança</h1>
                <div class="text-muted small mt-1">Como os empréstimos de cada mês estão pagando, e se as mensagens de WhatsApp fazem o cliente pagar.</div>
            </div>
        </div>

        <?php if ($erro): ?>
            <div class="alert alert-danger">Não foi possível carregar o relatório. Tente de novo; se continuar, avise o suporte.</div>
        <?php endif; ?>

        <section class="section-card mb-4">
            <div class="section-head">
                <h2>Como cada mês de empréstimos está pagando</h2>
                <span class="head-meta">parcelas já vencidas de cada safra</span>
            </div>
            <div class="section-body">
                <?php if (!$safras): ?>
                    <div class="text-muted small py-2">Nenhuma operação nos últimos <?php echo SAFRAS_MESES; ?> meses.</div>
                <?php else: ?>
                <table class="sf-table">
                    <thead>
                        <tr>
                            <th>Mês da operação</th>
                            <th>Liberado</th>
                            <th>Parcelas vencidas</th>
                            <th>Em dia</th>
                            <th>Com atraso</th>
                            <th>Renovadas</th>
                            <th>Em aberto</th>
                            <th>Perdidas</th>
                            <th>Perdido</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($safras as $s): ?>
                        <tr class="<?php echo $s['comecando'] ? 'comecando' : ''; ?>">
                            <td class="mes"><?php echo $mesTxt($s['mes']); ?><small><?php echo (int) $s['ops']; ?> operaç<?php echo (int) $s['ops'] === 1 ? 'ão' : 'ões'; ?><?php echo $s['comecando'] ? ' · ainda no começo' : ''; ?></small></td>
                            <td data-label="Liberado"><?php echo $brl($s['liberado']); ?></td>
                            <td data-label="Parcelas vencidas"><?php echo (int) $s['vencidas']; ?> de <?php echo (int) $s['parcelas']; ?></td>
                            <td data-label="Em dia"><?php echo $pct($s['pct_em_dia']); ?></td>
                            <td data-label="Com atraso"><?php echo $pct($s['pct_atrasadas']); ?></td>
                            <td data-label="Renovadas"><?php echo $pct($s['pct_renovadas']); ?></td>
                            <td data-label="Em aberto"><?php echo $pct($s['pct_abertas']); ?></td>
                            <td data-label="Perdidas"><?php echo $pct($s['pct_perdidas']); ?></td>
                            <td data-label="Perdido (do liberado)">
                                <?php if ((float) $s['perdido'] > 0): ?>
                                    <?php echo $brl($s['perdido']); ?> <span class="sf-pill <?php echo $NIVEL[$s['nivel_perda']]; ?>"><?php echo number_format($s['pct_perdido'], 1, ',', '.'); ?>%</span>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </section>
        <p class="small text-muted px-1 mb-4">
            Em dia, com atraso, renovadas, em aberto e perdidas somam as parcelas que já venceram. "Perdido" é o saldo marcado como perda
            dividido pelo valor liberado naquele mês: até <?php echo number_format(SAFRAS_PERDA_ATENCAO, 0); ?>% verde,
            até <?php echo number_format(SAFRAS_PERDA_ALTA, 0); ?>% amarelo, acima vermelho. Safra "ainda no começo" tem menos de
            <?php echo (int) (SAFRAS_COMECANDO * 100); ?>% das parcelas vencidas e os números ainda mudam.
        </p>

        <section class="section-card mb-4">
            <div class="section-head">
                <h2>A cobrança pelo WhatsApp funciona?</h2>
                <span class="head-meta">últimos <?php echo EFEITO_DIAS; ?> dias<?php echo $desde ? ' · registros desde ' . date('d/m/Y', strtotime($desde)) : ''; ?></span>
            </div>
            <div class="section-body">
                <div class="sf-efeito">
                <?php foreach (EFEITO_TIPOS as $tipo => [$rotulo, $mede]): $t = $efeito[$tipo]; ?>
                    <div class="sf-card">
                        <div class="t"><?php echo $rotulo; ?></div>
                        <div class="v"><?php echo $t['pct'] === null ? '—' : $pct($t['pct']); ?></div>
                        <div class="d">
                            <?php if ($t['base'] > 0): ?>
                                <?php echo $mede; ?> · <?php echo $t['pagas']; ?> de <?php echo $t['base']; ?> parcela<?php echo $t['base'] === 1 ? '' : 's'; ?>
                            <?php else: ?>
                                ainda sem parcela com o prazo encerrado
                            <?php endif; ?>
                            <?php if ($t['aguardando']): ?><br><?php echo $t['aguardando']; ?> ainda no prazo<?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
        </section>
        <p class="small text-muted px-1">Conta o primeiro envio de cada tipo para cada parcela, só mensagens que a linha confirmou. O registro de mensagens é guardado por 400 dias.</p>
    </div>
</body>
</html>
