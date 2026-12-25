<?php require_once 'auth_check.php'; ?><?php
// Home: o que fazer hoje. Atrasado (por devedor) → vence em 7 dias → o que entrou por último → atalhos. Dados: home_dados.php
require_once 'db_connection.php';
require_once 'home_dados.php';
require_once 'leads_dados.php';
require_once 'cobranca_botoes.php';

$homeConfigPath = __DIR__ . '/config.json';
$homeAppCfg = file_exists($homeConfigPath) ? (json_decode(file_get_contents($homeConfigPath), true) ?: []) : [];
$homeAppName = $homeAppCfg['app_name'] ?? 'FACTOR';

$hora = (int) date('H');
$saudacao = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
$usuarioNome = isset($_SESSION['user_email']) ? ucfirst(explode('@', $_SESSION['user_email'])[0]) : null;
$hoje = date('Y-m-d');
$diasSemana = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
$meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$dataExtenso = $diasSemana[(int) date('w')] . ', ' . (int) date('j') . ' de ' . $meses[(int) date('n')];

$erroDados = false;
try {
    $resumo = home_resumo(cobranca_buscar_vencidos($pdo), home_buscar_vencendo($pdo), $hoje);
    $aVencer = home_total_a_vencer($pdo);
} catch (Throwable $e) {
    error_log('home.php: ' . $e->getMessage());
    $erroDados = true;
    $resumo = home_resumo([], [], $hoje);
    $aVencer = ['qtd' => 0, 'total' => 0.0];
}

// Consulta à parte: se falhar, a home segue sem o bloco
$recebimentos = null;
try {
    $recebimentos = home_ultimos_recebimentos($pdo);
} catch (Throwable $e) {
    error_log('home.php recebimentos: ' . $e->getMessage());
}

$leadsAtivos = null;
try {
    $leadsAtivos = (int) $pdo->query(
        "SELECT COUNT(*) FROM leads WHERE estagio IN ('" . implode("','", array_keys(LEAD_ESTAGIOS)) . "')"
    )->fetchColumn();
} catch (Throwable $e) {
    error_log('home.php leads: ' . $e->getMessage());
}

$atrasado = $resumo['atrasado'];
$semana = $resumo['semana'];
$fimSemana = date('d/m', strtotime('+' . HOME_DIAS_SEMANA . ' days'));

function homeMoeda(float $n, int $casas = 2): string
{
    return 'R$ ' . number_format($n, $casas, ',', '.');
}
function homePlural(int $n, string $um, string $varios): string
{
    return $n . ' ' . ($n === 1 ? $um : $varios);
}
/** Nome do cliente com link para a ficha (sem id, só o nome). */
function homeCliente(int $id, ?string $nome): string
{
    $nome = htmlspecialchars($nome ?: '—');
    return $id > 0 ? '<a href="visualizar_cliente.php?id=' . $id . '">' . $nome . '</a>' : $nome;
}

$atalhos = [
    // mesma ordem do menu do topo
    ['url' => 'cobranca.php',          'icon' => 'bi-bell',        'label' => 'Cobrança',        'n' => $atrasado['qtd'], 'tom' => 'danger'],
    ['url' => 'listar_recebiveis.php', 'icon' => 'bi-list-check',  'label' => 'Recebíveis'],
    ['url' => 'listar_operacoes.php',  'icon' => 'bi-journal-text', 'label' => 'Operações'],
    ['url' => 'form_cliente.php',      'icon' => 'bi-person-plus', 'label' => 'Novo cliente'],
    ['url' => 'kanban_leads.php',      'icon' => 'bi-kanban',      'label' => 'Esteira de venda', 'n' => $leadsAtivos, 'tom' => 'neutro'],
    ['url' => 'dashboard_financeiro.php', 'icon' => 'bi-graph-up', 'label' => 'Relatórios'],
];

$pageTitle = 'Início — ' . $homeAppName;
require_once 'head.php';
?>
    <style>
        .home-head { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: var(--app-gap); }
        .home-head h1 { font-size: 1.45rem; font-weight: 700; margin: 0; }
        .home-head .sub { color: var(--app-neutral); font-size: .9rem; }

        .home-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: var(--app-gap); }
        .home-stat { display: block; background: var(--app-surface); border: 1px solid var(--app-border); border-left: 4px solid var(--app-info);
                     border-radius: var(--app-radius); padding: 14px 16px; text-decoration: none; color: var(--app-ink);
                     transition: box-shadow .15s ease, border-color .15s ease; }
        .home-stat:hover { box-shadow: var(--app-shadow); color: var(--app-ink); }
        .home-stat .l { font-size: .8rem; font-weight: 600; color: var(--app-neutral); }
        .home-stat .v { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.2; margin: 2px 0; }
        .home-stat .d { font-size: .8rem; color: var(--app-neutral); }
        .home-stat.t-danger { border-left-color: var(--app-danger); }
        .home-stat.t-danger .v { color: var(--app-danger); }
        .home-stat.t-warn { border-left-color: var(--app-warn); }
        .home-stat.t-zero { border-left-color: var(--app-border); }
        .home-stat.t-zero .v { color: var(--app-neutral); }

        .home-body { display: grid; grid-template-columns: minmax(0, 1fr) 270px; gap: var(--app-gap); align-items: start; }

        .home-grp { background: var(--app-surface); border: 1px solid var(--app-border); border-radius: var(--app-radius-lg); overflow: hidden; margin-bottom: var(--app-gap); }
        .home-grp-h { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; padding: 12px 16px; border-bottom: 1px solid var(--app-border); background: var(--app-surface-2); }
        .home-grp-h .t { font-weight: 700; }
        .home-grp-h .hint { font-size: .8rem; color: var(--app-neutral); }
        .home-grp-h .tot { margin-left: auto; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .home-grp-h.is-danger { background: var(--app-danger-soft); }
        .home-grp-h.is-danger .t, .home-grp-h.is-danger .tot { color: var(--app-danger); }
        .home-faixas { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 16px; border-bottom: 1px solid var(--app-border); }
        .home-faixas .filter-chip b { font-variant-numeric: tabular-nums; }

        /* linha: quem | ação | valor (valor colado na borda direita, alinhado com o total do cabeçalho) */
        .home-row { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(7.5rem, auto); gap: 6px 14px; align-items: center; padding: 11px 16px; border-bottom: 1px solid var(--app-border); }
        .home-row:last-child { border-bottom: 0; }
        .home-row .who { font-weight: 600; overflow-wrap: anywhere; }
        .home-row .who a { color: inherit; text-decoration: none; }
        .home-receb .home-row .who { font-size: .8rem; }
        .home-row .who a:hover { color: var(--app-info); text-decoration: underline; }
        .home-row .ctx { font-size: .8rem; color: var(--app-neutral); }
        .home-row .ctx a { color: inherit; }
        .home-row .val { font-weight: 700; font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
        .home-row .val.loss { color: var(--app-danger); }
        .home-row .val.gain { color: var(--app-profit); }
        .home-row .act form { margin: 0; }
        .home-grp-foot { padding: 10px 16px; font-size: .85rem; }
        .home-vazio { padding: 16px; color: var(--app-neutral); }
        .home-vazio i { color: var(--app-profit); }

        .home-side { background: var(--app-surface); border: 1px solid var(--app-border); border-radius: var(--app-radius-lg); padding: 12px; }
        .home-side h2 { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--app-neutral); margin: 4px 6px 8px; }
        .home-side a { display: flex; align-items: center; gap: 10px; padding: 8px 6px; border-radius: var(--app-radius-sm); text-decoration: none; color: var(--app-ink); font-weight: 600; }
        .home-side a:hover { background: var(--app-surface-2); }
        .home-side a > i { color: var(--app-info); width: 18px; }
        .home-side .status-pill { margin-left: auto; }
        .home-lado .home-side { margin-bottom: var(--app-gap); }
        /* coluna estreita: valor ao lado do nome, dia embaixo */
        .home-lado .home-row { grid-template-columns: minmax(0, 1fr) auto; padding: 10px 14px; }
        .home-lado .home-row .act { grid-column: 1; grid-row: 2; }
        .home-lado .home-row .val { grid-column: 2; grid-row: 1; }

        @media (max-width: 991.98px) {
            .home-body { grid-template-columns: 1fr; }
        }
        @media (max-width: 575.98px) {
            .home-stats { grid-template-columns: 1fr; gap: 10px; }
            .home-row { grid-template-columns: minmax(0, 1fr) auto; }
            .home-row .act { grid-column: 1; grid-row: 2; }
            .home-row .val { grid-column: 2; grid-row: 1; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">

        <header class="home-head">
            <div>
                <h1><?php echo $saudacao; ?><?php echo $usuarioNome ? ', ' . htmlspecialchars($usuarioNome) : ''; ?></h1>
                <div class="sub"><?php echo $dataExtenso; ?></div>
            </div>
            <a class="btn btn-primary" href="simulacao.php"><i class="bi bi-calculator me-1"></i> Nova simulação</a>
        </header>

        <?php if ($erroDados): ?>
            <div class="alert alert-warning">Não foi possível carregar os vencimentos. Rode a atualização do banco (update.php) e recarregue.</div>
        <?php endif; ?>

        <section class="home-stats">
            <a class="home-stat <?php echo $atrasado['qtd'] ? 't-danger' : 't-zero'; ?>" href="cobranca.php">
                <div class="l">Atrasado</div>
                <div class="v"><?php echo homeMoeda($atrasado['total'], 0); ?></div>
                <div class="d">
                    <?php echo $atrasado['qtd']
                        ? homePlural($atrasado['qtd'], 'parcela', 'parcelas') . ' · ' . homePlural(count($atrasado['devedores']), 'devedor', 'devedores') . ' · com juros de hoje'
                        : 'nenhuma parcela atrasada'; ?>
                </div>
            </a>
            <a class="home-stat <?php echo $semana['qtd'] ? 't-warn' : 't-zero'; ?>" href="listar_recebiveis.php?prazo=semana">
                <div class="l">Vence nos próximos <?php echo HOME_DIAS_SEMANA; ?> dias</div>
                <div class="v"><?php echo homeMoeda($semana['total'], 0); ?></div>
                <div class="d">
                    <?php echo $semana['qtd']
                        ? homePlural($semana['qtd'], 'parcela', 'parcelas') . ($semana['hoje'] ? ' · ' . $semana['hoje'] . ' hoje' : '')
                        : 'nada vence até ' . $fimSemana; ?>
                </div>
            </a>
            <a class="home-stat <?php echo $aVencer['qtd'] ? '' : 't-zero'; ?>" href="listar_recebiveis.php?prazo=a_vencer">
                <div class="l">A vencer</div>
                <div class="v"><?php echo homeMoeda($aVencer['total'], 0); ?></div>
                <div class="d"><?php echo $aVencer['qtd'] ? homePlural($aVencer['qtd'], 'parcela', 'parcelas') . ' de hoje em diante' : 'nada a vencer'; ?></div>
            </a>
        </section>

        <div class="home-body">
            <div>
                <section class="home-grp">
                    <?php if ($atrasado['qtd']): ?>
                        <div class="home-grp-h is-danger">
                            <span class="t"><i class="bi bi-exclamation-octagon me-1"></i> Atrasado — cobrar</span>
                            <span class="hint">maior valor primeiro</span>
                            <span class="tot"><?php echo homeMoeda($atrasado['total']); ?></span>
                        </div>
                        <div class="home-faixas">
                            <?php foreach ($atrasado['faixas'] as $faixa => $qtd): ?>
                                <a class="filter-chip" href="cobranca.php?faixa=<?php echo urlencode($faixa); ?>"><?php echo $faixa; ?> dias · <b><?php echo $qtd; ?></b></a>
                            <?php endforeach; ?>
                        </div>
                        <?php foreach ($atrasado['devedores'] as $g): ?>
                            <?php $p = $g['linhas'][0]; $ops = home_operacoes_do_grupo($g); ?>
                            <div class="home-row">
                                <div>
                                    <div class="who"><?php echo homeCliente((int) $g['chave'], $p['devedor_nome'] ?? null); ?></div>
                                    <div class="ctx">
                                        <?php echo homePlural($g['qtd'], 'parcela', 'parcelas'); ?> ·
                                        <?php echo count($ops) > 1 ? 'ops' : 'op'; ?>
                                        <?php echo implode(', ', array_map(static fn($op) => '<a href="detalhes_operacao.php?id=' . $op . '">' . $op . '</a>', $ops)); ?>
                                        · até <?php echo homePlural($g['dias_max'], 'dia', 'dias'); ?> de atraso
                                    </div>
                                </div>
                                <div class="act"><?php echo botao_whatsapp('sacado_id', (int) $g['chave'], $p['telefone_cobranca'], 'Cobrar', (int) $g['chave']); ?></div>
                                <div class="val loss"><?php echo homeMoeda($g['total_atual']); ?></div>
                            </div>
                        <?php endforeach; ?>
                        <div class="home-grp-foot"><a href="cobranca.php">Abrir a cobrança completa <i class="bi bi-arrow-right"></i></a></div>
                    <?php else: ?>
                        <div class="home-grp-h"><span class="t"><i class="bi bi-exclamation-octagon me-1"></i> Atrasado</span></div>
                        <div class="home-vazio"><i class="bi bi-check2-circle me-1"></i> Nenhuma parcela atrasada.</div>
                    <?php endif; ?>
                </section>

                <section class="home-grp">
                    <div class="home-grp-h">
                        <span class="t"><i class="bi bi-calendar-week me-1"></i> Vence nos próximos <?php echo HOME_DIAS_SEMANA; ?> dias</span>
                        <span class="tot"><?php echo homeMoeda($semana['total']); ?></span>
                    </div>
                    <?php if (!$semana['qtd']): ?>
                        <div class="home-vazio"><i class="bi bi-check2-circle me-1"></i> Nada vence até <?php echo $fimSemana; ?>.</div>
                    <?php endif; ?>
                    <?php foreach ($semana['linhas'] as $r): ?>
                        <div class="home-row">
                            <div>
                                <div class="who"><?php echo homeCliente((int) ($r['sacado_id'] ?? 0), $r['devedor_nome'] ?? null); ?></div>
                                <div class="ctx">
                                    <?php echo $r['tipo_operacao'] === 'emprestimo' ? 'empréstimo' : 'antecipação' . ($r['cedente_nome'] ? ' de ' . htmlspecialchars($r['cedente_nome']) : ''); ?>
                                    · <a href="detalhes_operacao.php?id=<?php echo (int) $r['operacao_id']; ?>">op <?php echo (int) $r['operacao_id']; ?></a>
                                    · parcela <?php echo (int) $r['numero_parcela']; ?>/<?php echo (int) $r['total_parcelas']; ?>
                                </div>
                            </div>
                            <div class="act">
                                <span class="status-pill <?php echo $r['data_vencimento'] === $hoje ? 's-parcial' : 's-neutro'; ?>"><?php echo home_dia_relativo($r['data_vencimento'], $hoje); ?></span>
                            </div>
                            <div class="val"><?php echo homeMoeda($r['valor_aberto']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </section>
            </div>

            <div class="home-lado">
                <nav class="home-side" aria-label="Atalhos">
                    <h2>Ir para</h2>
                    <?php foreach ($atalhos as $a): ?>
                        <a href="<?php echo $a['url']; ?>">
                            <i class="bi <?php echo $a['icon']; ?>"></i> <?php echo $a['label']; ?>
                            <?php if (!empty($a['n'])): ?>
                                <span class="status-pill <?php echo $a['tom'] === 'danger' ? 's-problema' : 's-neutro'; ?>"><?php echo (int) $a['n']; ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <?php if ($recebimentos !== null): ?>
                <section class="home-grp home-receb">
                    <div class="home-grp-h">
                        <span class="t"><i class="bi bi-check-circle me-1"></i> Últimos recebimentos</span>
                        <span class="hint">o mais recente primeiro</span>
                    </div>
                    <?php if (!$recebimentos): ?>
                        <div class="home-vazio">Nenhum pagamento recebido ainda.</div>
                    <?php endif; ?>
                    <?php foreach ($recebimentos as $r):
                        $dia = home_dia_relativo($r['data_recebimento'], $hoje);
                        // "Hoje"/"Ontem" sozinhos não dizem a data; os outros dias já vêm como "sex 18/12"
                        $diaTxt = in_array($dia, ['Hoje', 'Ontem'], true) ? $dia . ' · ' . date('d/m', strtotime($r['data_recebimento'])) : $dia; ?>
                        <div class="home-row">
                            <div>
                                <div class="who"><?php echo homeCliente((int) ($r['sacado_id'] ?? 0), $r['devedor_nome'] ?? null); ?></div>
                                <div class="ctx">
                                    <?php echo $r['baixa_por'] === 'pix' ? 'Pix automático' : htmlspecialchars($r['forma_recebimento'] ?: 'baixa manual'); ?>
                                    · <a href="detalhes_operacao.php?id=<?php echo (int) $r['operacao_id']; ?>">op <?php echo (int) $r['operacao_id']; ?></a>
                                    · parcela <?php echo (int) $r['numero_parcela']; ?>/<?php echo (int) $r['total_parcelas']; ?>
                                </div>
                            </div>
                            <div class="act">
                                <span class="status-pill <?php echo substr($r['data_recebimento'], 0, 10) === $hoje ? 's-recebido' : 's-neutro'; ?>" title="Recebido em <?php echo date('d/m/Y', strtotime($r['data_recebimento'])); ?>"><?php echo $diaTxt; ?></span>
                            </div>
                            <div class="val gain"><?php echo homeMoeda((float) $r['valor_pago']); ?></div>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($recebimentos): ?>
                        <div class="home-grp-foot"><a href="listar_recebiveis.php?aba=recebidos">Ver todos os recebidos <i class="bi bi-arrow-right"></i></a></div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </div>
        </div>

    </div>
</body>
</html>
