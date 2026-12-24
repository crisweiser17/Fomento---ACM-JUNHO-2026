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
$pctBarra = static fn($v) => $v > 0 && $v < 0.5 ? '<1%' : $pct($v); // "0% devendo" com parcela devendo confunde
$meses = [1 => 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$mesTxt = static fn(string $ym) => $meses[(int) substr($ym, 5, 2)] . '/' . substr($ym, 2, 2);
$NIVEL = ['baixa' => 'sf-ok', 'atencao' => 'sf-warn', 'alta' => 'sf-bad'];
// Pedaços da barra de cada mês, na ordem do melhor para o pior desfecho:
// [campo do %, legenda, texto curto, classe, campo da quantidade, filtro de Recebíveis que lista essas parcelas ou null]
$FAIXAS = [
    ['pct_em_dia', 'Pagas em dia', 'em dia', 'f-dia', 'em_dia', null],
    ['pct_atrasadas', 'Pagas com atraso', 'com atraso', 'f-atraso', 'atrasadas', null],
    ['pct_renovadas', 'Renovadas', 'renovadas', 'f-renov', 'renovadas', null],
    ['pct_abertas', 'Ainda devendo', 'devendo', 'f-aberto', 'abertas', ['aba' => 'receber', 'prazo' => 'atrasadas']],
    ['pct_perdidas', 'Viraram perda', 'perda', 'f-perda', 'perdidas', ['aba' => 'perdas']],
];
// Parcelas de um mês de empréstimos na tela Recebíveis
$linkMes = static fn(string $ym, array $filtro) => 'listar_recebiveis.php?' . http_build_query($filtro + ['mes_op' => $ym]);

$pageTitle = 'Safras e cobrança';
require_once 'head.php';
?>
    <style>
        .sf-table { width: 100%; border-collapse: collapse; font-size: .88rem; }
        .sf-table th { font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; color: var(--neutral); font-weight: 600; padding: 8px 6px; border-bottom: 1px solid var(--border); text-align: right; white-space: nowrap; }
        .sf-table th small { display: block; text-transform: none; letter-spacing: 0; font-weight: 400; font-size: .72rem; }
        .sf-table th:first-child, .sf-table td:first-child, .sf-table .sf-barcell { text-align: left; }
        .sf-barcell { width: 42%; }
        .sf-barlinha { display: flex; align-items: center; gap: 10px; }
        .sf-barlinha .sf-bar { flex: 1; }
        .sf-pago { min-width: 5.5em; text-align: right; font-weight: 700; line-height: 1.1; }
        .sf-pago-h { min-width: 7em; text-align: right; }
        @media (min-width: 768px) { .sf-pago small { display: none; } } /* o título da coluna já diz */
        .sf-pago small { display: block; font-weight: 400; font-size: .7rem; color: var(--neutral); }
        .sf-bar { display: flex; height: 14px; border-radius: 4px; overflow: hidden; background: var(--app-border); }
        .sf-bar i { display: block; height: 100%; }
        .sf-bartxt { font-size: .74rem; color: var(--neutral); margin-top: 3px; white-space: normal; }
        .sf-table tr.comecando .sf-bar { opacity: .5; }
        .f-dia { background: var(--app-profit); }
        .f-atraso { background: var(--app-warn); }
        .f-renov { background: var(--app-info); }
        .f-aberto { background: var(--neutral); }
        .f-perda { background: var(--app-danger); }
        .sf-leg { display: flex; flex-wrap: wrap; gap: 4px 14px; font-size: .8rem; margin-bottom: 8px; }
        .sf-leg span { display: inline-flex; align-items: center; gap: 5px; }
        .sf-leg i { width: 10px; height: 10px; border-radius: 2px; display: inline-block; }
        .sf-ler { font-size: .84rem; color: var(--neutral); margin-bottom: 10px; }
        .sf-table td { padding: 9px 6px; border-bottom: 1px solid var(--border); text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .sf-table tr:last-child td { border-bottom: 0; }
        .sf-table .mes { font-weight: 700; }
        .sf-table .mes a { color: inherit; text-decoration: none; }
        .sf-table .mes a:hover { text-decoration: underline; }
        .sf-bartxt a, a.sf-pill { color: inherit; text-decoration: underline; text-underline-offset: 2px; }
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
            .sf-table td.mes, .sf-table td.sf-barcell { grid-column: 1 / -1; width: auto; }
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
            </div>
            <div class="section-body">
                <?php if (!$safras): ?>
                    <div class="text-muted small py-2">Nenhuma operação nos últimos <?php echo SAFRAS_MESES; ?> meses.</div>
                <?php else: ?>
                <p class="sf-ler">Cada barra são as parcelas daquele mês que já chegaram no dia de pagar (100%), separadas pelo que aconteceu com elas.
                    Prejuízo é o que virou perda, em % do valor emprestado no mês: até <?php echo number_format(SAFRAS_PERDA_ATENCAO, 0); ?>% verde,
                    até <?php echo number_format(SAFRAS_PERDA_ALTA, 0); ?>% amarelo, acima disso vermelho.
                    Mês "ainda no começo" (em cinza): menos de <?php echo (int) (SAFRAS_COMECANDO * 100); ?>% das parcelas venceram, os números ainda vão mudar.
                    Clique no mês, em "devendo", em "perda" ou no prejuízo para ver as parcelas.</p>
                <div class="sf-leg" aria-hidden="true">
                    <?php foreach ($FAIXAS as [, $legenda, , $classe]): ?><span><i class="<?php echo $classe; ?>"></i><?php echo $legenda; ?></span><?php endforeach; ?>
                </div>
                <table class="sf-table">
                    <thead>
                        <tr>
                            <th>Mês do empréstimo</th>
                            <th>Emprestado</th>
                            <th>Parcelas<small>que já venceram</small></th>
                            <th class="sf-barcell"><div class="sf-barlinha"><span class="flex-grow-1">Como essas parcelas terminaram</span><span class="sf-pago-h">Pagas<small>em dia + atraso</small></span></div></th>
                            <th>Prejuízo<small>R$ e % do emprestado</small></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($safras as $s): ?>
                        <tr class="<?php echo $s['comecando'] ? 'comecando' : ''; ?>">
                            <td class="mes"><a href="<?php echo htmlspecialchars($linkMes($s['mes'], ['aba' => 'todos'])); ?>" title="Ver todas as parcelas dos empréstimos de <?php echo $mesTxt($s['mes']); ?>"><?php echo $mesTxt($s['mes']); ?> <i class="bi bi-chevron-right small"></i></a><small><?php echo (int) $s['ops']; ?> operaç<?php echo (int) $s['ops'] === 1 ? 'ão' : 'ões'; ?><?php echo $s['comecando'] ? ' · ainda no começo' : ''; ?></small></td>
                            <td data-label="Emprestado"><?php echo $brl($s['liberado']); ?></td>
                            <td data-label="Parcelas que já venceram"><?php echo (int) $s['vencidas']; ?> de <?php echo (int) $s['parcelas']; ?></td>
                            <td class="sf-barcell" data-label="Como essas parcelas terminaram">
                                <?php
                                // texto embaixo da barra: só os pedaços que existem, sempre com "em dia" para dar a referência
                                $partes = array_filter($FAIXAS, static fn($f) => $f[0] === 'pct_em_dia' || $s[$f[0]] > 0);
                                $texto = implode(' · ', array_map(static fn($f) => $pctBarra($s[$f[0]]) . ' ' . $f[2], $partes));
                                // devendo e perda viram link para a lista dessas parcelas
                                $textoHtml = implode(' · ', array_map(static fn($f) => $f[5] === null
                                    ? htmlspecialchars($pctBarra($s[$f[0]]) . ' ' . $f[2])
                                    : '<a href="' . htmlspecialchars($linkMes($s['mes'], $f[5])) . '">' . htmlspecialchars($pctBarra($s[$f[0]]) . ' ' . $f[2]) . '</a>', $partes));
                                ?>
                                <?php if ((int) $s['vencidas'] > 0): ?>
                                    <div class="sf-barlinha">
                                    <div class="sf-bar" role="img" aria-label="<?php echo htmlspecialchars($texto); ?>">
                                        <?php foreach ($partes as [$campo, $legenda, , $classe, $qtd]): $n = (int) $s[$qtd]; ?><i class="<?php echo $classe; ?>" style="width: <?php echo (float) $s[$campo]; ?>%" title="<?php echo $legenda . ': ' . $n . ' parcela' . ($n === 1 ? '' : 's'); ?>"></i><?php endforeach; ?>
                                    </div>
                                    <div class="sf-pago" title="Pagas em dia + pagas com atraso"><?php echo $pct($s['pct_pagas']); ?><small>pagas</small></div>
                                    </div>
                                    <div class="sf-bartxt"><?php echo $textoHtml; ?></div>
                                <?php else: ?>
                                    <span class="sf-bartxt">nenhuma parcela venceu ainda</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Prejuízo (% do emprestado)">
                                <?php if ((float) $s['perdido'] > 0): ?>
                                    <?php echo $brl($s['perdido']); ?> <a class="sf-pill <?php echo $NIVEL[$s['nivel_perda']]; ?>" href="<?php echo htmlspecialchars($linkMes($s['mes'], ['aba' => 'perdas'])); ?>" title="Ver as parcelas que viraram perda"><?php echo number_format($s['pct_perdido'], 1, ',', '.'); ?>%</a>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </section>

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
