<?php require_once 'auth_check.php'; ?>
<?php
// Funil de prospecção: quantos leads viraram cliente, onde caem e de onde vêm os que fecham.
require_once 'db_connection.php';
require_once 'leads_dados.php';
require_once 'relatorios_dados.php'; // relatorio_periodo

const LEAD_PERIODOS = ['this_month' => 'Este mês', 'last_90' => '90 dias', 'this_year' => 'Este ano', 'all' => 'Tudo'];

$hoje = date('Y-m-d');
$periodo = isset(LEAD_PERIODOS[$_GET['periodo'] ?? '']) ? $_GET['periodo'] : 'this_year';
$range = relatorio_periodo($periodo, $hoje);

$leads = [];
try {
    // 1ª operação do cliente feita depois de o lead entrar (ex-cliente que volta não conta a operação antiga).
    $sql = "SELECT l.estagio, l.canal, l.tipo_operacao, l.visita_realizada_em IS NOT NULL AS teve_visita,
                   u.email AS responsavel, l.motivo_perda_tipo, DATE(l.data_cadastro) AS entrou,
                   (SELECT GROUP_CONCAT(h.estagio_para ORDER BY h.id) FROM leads_historico h WHERE h.lead_id = l.id) AS historico,
                   DATE(op.data_operacao) AS primeira_op, op.total_liquido_pago_calc AS valor_primeira_op
            FROM leads l
            LEFT JOIN usuarios u ON u.id = l.responsavel_id
            LEFT JOIN operacoes op ON op.id = (
                SELECT o2.id FROM operacoes o2
                WHERE l.estagio = 'convertido' AND o2.cedente_id = l.cliente_id AND o2.data_operacao >= DATE(l.data_cadastro)
                ORDER BY o2.data_operacao, o2.id LIMIT 1)
            " . ($range ? 'WHERE l.data_cadastro BETWEEN :ini AND :fim' : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute($range ? [':ini' => $range['ini'] . ' 00:00:00', ':fim' => $range['fim'] . ' 23:59:59'] : []);
    foreach ($stmt as $r) {
        $leads[] = [
            'estagio' => $r['estagio'],
            'historico' => $r['historico'] ? explode(',', $r['historico']) : [],
            'canal' => $r['canal'],
            'tipo_operacao' => $r['tipo_operacao'],
            'teve_visita' => (bool)$r['teve_visita'],
            'responsavel' => $r['responsavel'],
            'motivo_perda_tipo' => $r['motivo_perda_tipo'],
            'dias_ate_operacao' => $r['primeira_op'] ? max(0, (int)((strtotime($r['primeira_op']) - strtotime($r['entrou'])) / 86400)) : null,
            'valor_primeira_op' => $r['valor_primeira_op'] !== null ? (float)$r['valor_primeira_op'] : null,
        ];
    }
} catch (PDOException $e) {
    error_log('relatorio_leads: ' . $e->getMessage());
}
$f = lead_funil($leads);

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$brl = static fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
$rotulos = [
    'canal' => ['Canal', static fn($k) => lead_canal_rotulo($k) ?? 'Não informado'],
    'atendimento' => ['Atendimento', static fn($k) => $k === 'visita' ? 'Com visita' : 'Digital (sem visita)'],
    'tipo_operacao' => ['Produto', static fn($k) => LEAD_TIPOS_OPERACAO[$k] ?? 'Não informado'],
    'responsavel' => ['Responsável', static fn($k) => $k === 'sem' ? 'Sem responsável' : $k],
];
$etapaRotulo = static fn($k) => $k === 'novo' ? 'Entraram' : ($k === 'convertido' ? 'Viraram cliente' : lead_estagio_label($k));

$pageTitle = 'Funil de leads';
require_once 'head.php';
?>
    <style>
        .view-toggle { display: inline-flex; border: 1px solid var(--border); border-radius: 8px; overflow: hidden; }
        .view-toggle a { padding: 6px 12px; font-size: 0.85rem; color: var(--neutral); text-decoration: none; background: var(--surface); border-right: 1px solid var(--border); }
        .view-toggle a:last-child { border-right: none; }
        .view-toggle a.active { background: var(--info); color: #fff; }
        .fn-bar { height: 8px; background: var(--surface-2); border-radius: 4px; overflow: hidden; flex: 1; min-width: 40px; }
        .fn-bar i { display: block; height: 100%; background: var(--info); border-radius: 4px; }
        .fn-etapa { display: grid; grid-template-columns: minmax(110px, 170px) 1fr 3.5em; gap: 10px; align-items: center; font-size: .86rem; padding: 3px 0; }
        .fn-etapa .num, .fn-table .num { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
        .fn-table { width: 100%; table-layout: fixed; font-size: .86rem; border-collapse: collapse; }
        .fn-table th { font-size: .74rem; text-transform: uppercase; letter-spacing: .03em; color: var(--neutral); font-weight: 600; padding: 6px 4px; border-bottom: 1px solid var(--border); }
        .fn-table td { padding: 7px 4px; border-bottom: 1px solid var(--border); overflow-wrap: anywhere; }
        .fn-table tr:last-child td { border-bottom: 0; }
        .fn-table .col-leads, .fn-table .col-fech { width: 13%; }
        .fn-table .col-taxa { width: 26%; }
        .fn-table .col-valor { width: 20%; }
        .fn-taxa { display: flex; align-items: center; gap: 8px; }
        .fn-taxa .num { width: 3.2em; }
        .fn-table .de-total { display: none; color: var(--neutral); font-weight: 400; }
        .fn-motivo { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; border-bottom: 1px solid var(--border); font-size: .88rem; }
        .fn-motivo:last-child { border-bottom: 0; }
        @media (max-width: 575.98px) {
            /* Leads entra no "Fecharam" como "1 de 2" para caber em 360px. */
            .fn-table .col-leads { display: none; }
            .fn-table .col-fech { width: 24%; }
            .fn-table .col-taxa { width: 16%; }
            .fn-table .col-valor { width: 27%; }
            .fn-table .de-total { display: inline; }
            .fn-taxa .fn-bar { display: none; }
            .fn-table { font-size: .8rem; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">
        <div class="page-toolbar">
            <div>
                <h1><i class="bi bi-funnel-fill text-info"></i> Funil de leads</h1>
                <div class="text-muted small mt-1">Leads que entraram <?php echo $range ? 'de ' . date('d/m/Y', strtotime($range['ini'])) . ' a ' . date('d/m/Y', strtotime(min($range['fim'], $hoje))) : 'desde o início'; ?>.</div>
            </div>
            <div class="view-toggle">
                <a href="listar_leads.php"><i class="bi bi-list-ul"></i> Lista</a>
                <a href="kanban_leads.php"><i class="bi bi-kanban"></i> Esteira</a>
                <a href="relatorio_leads.php" class="active"><i class="bi bi-funnel"></i> Funil</a>
            </div>
        </div>

        <div class="filter-bar">
            <span class="filter-label">Período:</span>
            <?php foreach (LEAD_PERIODOS as $k => $rot): ?>
                <a href="?periodo=<?php echo $k; ?>" class="filter-chip<?php echo $periodo === $k ? ' is-active" aria-current="page' : ''; ?>"><?php echo $rot; ?></a>
            <?php endforeach; ?>
        </div>

        <?php if ($f['total'] === 0): ?>
            <div class="alert alert-light border">Nenhum lead entrou nesse período.</div>
        <?php else: ?>
        <div class="kpi-strip">
            <div class="kpi-card">
                <div class="k-icon b-blue"><i class="bi bi-person-plus"></i></div>
                <div class="k-label">Leads que entraram</div>
                <div class="k-value"><?php echo $f['total']; ?></div>
                <div class="k-trend"><?php echo $f['em_andamento']; ?> em andamento · <?php echo $f['perdidos']; ?> perdido<?php echo $f['perdidos'] === 1 ? '' : 's'; ?></div>
            </div>
            <div class="kpi-card">
                <div class="k-icon b-green"><i class="bi bi-person-check"></i></div>
                <div class="k-label">Viraram cliente</div>
                <div class="k-value"><?php echo $f['convertidos']; ?> <small class="text-muted fs-6"><?php echo number_format($f['taxa'], 0, ',', '.'); ?>%</small></div>
                <div class="k-trend">dos leads que entraram</div>
            </div>
            <div class="kpi-card">
                <div class="k-icon b-warn"><i class="bi bi-hourglass-split"></i></div>
                <div class="k-label">Tempo até a 1ª operação</div>
                <div class="k-value"><?php echo $f['tempo_medio_dias'] === null ? '—' : $f['tempo_medio_dias'] . ($f['tempo_medio_dias'] === 1 ? ' dia' : ' dias'); ?></div>
                <div class="k-trend">média, do cadastro do lead à operação</div>
            </div>
            <div class="kpi-card">
                <div class="k-icon b-blue"><i class="bi bi-cash-stack"></i></div>
                <div class="k-label">Liberado na 1ª operação</div>
                <div class="k-value"><?php echo $brl($f['valor_primeira_op']); ?></div>
                <div class="k-trend">soma dos novos clientes</div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-8">
                <section class="section-card">
                    <div class="section-head"><h2>Até onde chegaram</h2><span class="head-meta">quem chegou a uma etapa conta também nas anteriores</span></div>
                    <div class="section-body">
                        <?php foreach ($f['etapas'] as $k => $qtd): ?>
                            <div class="fn-etapa">
                                <span><?php echo $e($etapaRotulo($k)); ?></span>
                                <span class="fn-bar"><i style="width: <?php echo round($qtd / $f['total'] * 100, 1); ?>%"></i></span>
                                <span class="num fw-semibold"><?php echo $qtd; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <?php foreach ($rotulos as $dim => [$titulo, $rotulo]): ?>
                    <section class="section-card">
                        <div class="section-head"><h2>Por <?php echo mb_strtolower($titulo); ?></h2></div>
                        <div class="section-body py-2">
                            <table class="fn-table">
                                <thead><tr>
                                    <th class="text-start"><?php echo $titulo; ?></th>
                                    <th class="col-leads text-end">Leads</th>
                                    <th class="col-fech text-end">Fecharam</th>
                                    <th class="col-taxa text-end">Taxa</th>
                                    <th class="col-valor text-end">1ª operação</th>
                                </tr></thead>
                                <tbody>
                                    <?php foreach ($f['recortes'][$dim] as $r): ?>
                                        <tr>
                                            <td><?php echo $e($rotulo($r['chave'])); ?></td>
                                            <td class="num col-leads"><?php echo $r['leads']; ?></td>
                                            <td class="num"><?php echo $r['convertidos']; ?><span class="de-total"> de <?php echo $r['leads']; ?></span></td>
                                            <td><div class="fn-taxa"><span class="fn-bar"><i style="width: <?php echo $r['taxa']; ?>%"></i></span><span class="num"><?php echo number_format($r['taxa'], 0); ?>%</span></div></td>
                                            <td class="num"><?php echo $r['valor'] > 0 ? $brl($r['valor']) : '—'; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>

            <div class="col-lg-4">
                <section class="section-card">
                    <div class="section-head"><h2>Por que perdemos</h2><span class="head-meta"><?php echo $f['perdidos']; ?></span></div>
                    <div class="section-body py-2">
                        <?php if (!$f['motivos']): ?>
                            <div class="text-muted small py-2">Nenhum lead perdido no período.</div>
                        <?php endif; ?>
                        <?php foreach ($f['motivos'] as $codigo => $qtd): ?>
                            <div class="fn-motivo"><span><?php echo $e(LEAD_MOTIVOS_PERDA[$codigo] ?? $codigo); ?></span><strong class="num"><?php echo $qtd; ?></strong></div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <p class="small text-muted px-1">"Com visita" = lead com visita marcada como feita. Taxa = viraram cliente ÷ leads que entraram no período (quem ainda está em andamento pesa contra).</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
