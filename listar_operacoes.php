<?php require_once 'auth_check.php'; ?><?php
// Lista de operações: quanto falta receber de cada uma, se está atrasada, quanto foi pago e quanto rende.
// Dados e regras: operacoes_dados.php
require_once 'db_connection.php';
require_once 'ui_helpers.php';
require_once 'operacoes_dados.php';

const OPERACOES_POR_PAGINA = 15;
const OPERACOES_PERIODOS = [
    'hoje' => 'Hoje', 'ontem' => 'Ontem', 'ultimos_7_dias' => 'Últimos 7 dias',
    'mes_atual' => 'Mês atual', 'mes_passado' => 'Mês passado', 'custom' => 'Período personalizado',
];
const OPERACOES_TIPOS = ['antecipacao' => 'Antecipação', 'emprestimo' => 'Empréstimo'];

$q = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'situacao' => array_key_exists($_GET['situacao'] ?? '', OPERACOES_SITUACOES) ? $_GET['situacao'] : '',
    'filter_cedente' => ctype_digit((string) ($_GET['filter_cedente'] ?? '')) ? (int) $_GET['filter_cedente'] : 0,
    'filter_tipo_operacao' => array_values(array_intersect((array) ($_GET['filter_tipo_operacao'] ?? []), array_keys(OPERACOES_TIPOS))),
    'filter_valor_min' => max(0.0, (float) ($_GET['filter_valor_min'] ?? 0)),
    'filter_valor_max' => max(0.0, (float) ($_GET['filter_valor_max'] ?? 0)),
    'filter_data' => array_key_exists($_GET['filter_data'] ?? '', OPERACOES_PERIODOS) ? $_GET['filter_data'] : '',
    'filter_data_inicio' => (string) ($_GET['filter_data_inicio'] ?? ''),
    'filter_data_fim' => (string) ($_GET['filter_data_fim'] ?? ''),
    'sort' => in_array($_GET['sort'] ?? '', OPERACOES_ORDENS, true) ? $_GET['sort'] : 'id',
    'dir' => ($_GET['dir'] ?? '') === 'asc' ? 'asc' : 'desc',
];

$erroDados = false;
$hoje = date('Y-m-d');
try {
    // "Hoje" do banco, igual à Home e à Cobrança (evita divergência de fuso perto da meia-noite).
    $hoje = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
    $todas = operacoes_buscar($pdo, $hoje);
} catch (Throwable $e) {
    error_log('listar_operacoes.php: ' . $e->getMessage());
    $erroDados = true;
    $todas = [];
}

[$dataInicio, $dataFim] = operacoes_periodo($q['filter_data'], $q['filter_data_inicio'], $q['filter_data_fim'], $hoje);

// Abas contam sobre os outros filtros; números do topo e lista seguem também a aba.
$base = operacoes_filtrar($todas, [
    'busca' => $q['search'], 'cliente_id' => $q['filter_cedente'], 'tipos' => $q['filter_tipo_operacao'],
    'valor_min' => $q['filter_valor_min'], 'valor_max' => $q['filter_valor_max'],
    'data_inicio' => $dataInicio, 'data_fim' => $dataFim,
]);
$contagem = operacoes_contar_situacoes($base);
$atrasadoBase = operacoes_resumo($base)['atrasado'];
$lista = operacoes_ordenar(operacoes_filtrar($base, ['situacao' => $q['situacao']]), $q['sort'], $q['dir']);
$resumo = operacoes_resumo($lista);

$total = count($lista);
$totalPaginas = max(1, (int) ceil($total / OPERACOES_POR_PAGINA));
$pagina = min($totalPaginas, max(1, (int) ($_GET['page'] ?? 1)));
$pagLinhas = array_slice($lista, ($pagina - 1) * OPERACOES_POR_PAGINA, OPERACOES_POR_PAGINA);

// Clientes que aparecem em alguma operação (empréstimo: o devedor).
$clientes = array_column(array_filter($todas, static fn($o) => $o['cliente_id'] !== null), 'cliente_nome', 'cliente_id');
asort($clientes, SORT_NATURAL | SORT_FLAG_CASE);

/** URL desta tela com os parâmetros atuais trocados por $muda (null remove). Volta à página 1. */
function opUrl(array $muda = []): string
{
    global $q;
    $p = array_merge($q, ['page' => null], $muda);
    $p = array_filter($p, static fn($v) => $v !== null && $v !== '' && $v !== [] && $v !== 0 && $v !== 0.0);
    if (($p['sort'] ?? '') === 'id' && ($p['dir'] ?? '') === 'desc') {
        unset($p['sort'], $p['dir']);
    }
    return 'listar_operacoes.php' . ($p ? '?' . http_build_query($p) : '');
}

function opMoeda(float $v): string
{
    return 'R$ ' . number_format($v, 2, ',', '.');
}

function opOrdem(string $coluna, string $rotulo, string $classe = ''): string
{
    global $q;
    $ativa = $q['sort'] === $coluna;
    $dir = $ativa && $q['dir'] === 'desc' ? 'asc' : 'desc';
    $seta = $ativa ? ' <i class="bi bi-arrow-' . ($q['dir'] === 'asc' ? 'up' : 'down') . '"></i>' : '';
    return '<a class="h ' . $classe . ($ativa ? ' is-on' : '') . '" href="' . htmlspecialchars(opUrl(['sort' => $coluna, 'dir' => $dir])) . '">'
        . $rotulo . $seta . '</a>';
}

const OP_PILL = [
    'atrasada' => ['s-problema', 'exclamation-triangle-fill'],
    'em_dia' => ['s-aberto', 'clock'],
    'quitada' => ['s-concluida', 'check-circle-fill'],
    'sem_parcelas' => ['s-parcial', 'exclamation-circle'],
    'perda' => ['s-neutro', 'x-circle'],
];

// Chips dos filtros ativos (a aba de situação não entra: ela já aparece marcada).
$ativos = [];
if ($q['search'] !== '') $ativos[] = ['Busca: ' . $q['search'], ['search' => null]];
if ($q['filter_cedente']) $ativos[] = ['Cliente: ' . ($clientes[$q['filter_cedente']] ?? '#' . $q['filter_cedente']), ['filter_cedente' => null]];
foreach ($q['filter_tipo_operacao'] as $t) {
    $ativos[] = [OPERACOES_TIPOS[$t], ['filter_tipo_operacao' => array_values(array_diff($q['filter_tipo_operacao'], [$t]))]];
}
if ($q['filter_data'] !== '') {
    $rotulo = $q['filter_data'] === 'custom'
        ? trim(($dataInicio ? 'de ' . operacoes_data($dataInicio) : '') . ($dataFim ? ' até ' . operacoes_data($dataFim) : ''))
        : OPERACOES_PERIODOS[$q['filter_data']];
    $ativos[] = ['Feita ' . ($rotulo !== '' ? mb_strtolower($rotulo) : 'em qualquer data'), ['filter_data' => null, 'filter_data_inicio' => null, 'filter_data_fim' => null]];
}
if ($q['filter_valor_min'] > 0) $ativos[] = ['Pago a partir de ' . opMoeda($q['filter_valor_min']), ['filter_valor_min' => null]];
if ($q['filter_valor_max'] > 0) $ativos[] = ['Pago até ' . opMoeda($q['filter_valor_max']), ['filter_valor_max' => null]];

$pageTitle = 'Operações';
require_once 'head.php';
?>
    <style>
        .op-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: var(--app-gap); }
        .op-stat { background: var(--app-surface); border: 1px solid var(--app-border); border-left: 4px solid var(--app-info); border-radius: var(--app-radius); padding: 14px 16px; }
        .op-stat .l { font-size: .8rem; font-weight: 600; color: var(--app-neutral); }
        .op-stat .v { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.2; margin: 2px 0; }
        .op-stat .d { font-size: .8rem; color: var(--app-neutral); }
        .op-stat.t-danger { border-left-color: var(--app-danger); }
        .op-stat.t-profit { border-left-color: var(--app-profit); }
        .op-stat.t-profit .v { color: var(--app-profit); }
        .op-stat .loss, .op-row .falta.loss { color: var(--app-danger); font-weight: 600; }
        .op-row .profit { color: var(--app-profit); font-weight: 600; }
        .op-busca { width: 240px; }
        .op-escopo { font-size: .8rem; color: var(--app-neutral); margin: -8px 0 8px; }

        .op-card { background: var(--app-surface); border: 1px solid var(--app-border); border-radius: var(--app-radius-lg); overflow: hidden; }
        .op-card-h { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--app-border); }
        .op-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
        .op-tab { border: 1px solid var(--app-border); border-radius: 999px; padding: 4px 12px; font-size: .85rem; color: var(--app-ink); text-decoration: none; background: var(--app-surface); white-space: nowrap; }
        .op-tab b { font-variant-numeric: tabular-nums; }
        .op-tab:hover { border-color: var(--app-info); color: var(--app-info); }
        .op-tab.is-on { background: var(--app-info); border-color: var(--app-info); color: #fff; }
        .op-tab.t-danger:not(.is-on) { border-color: var(--app-danger-border); color: var(--app-danger); }
        .op-tab.t-danger.is-on { background: var(--app-danger); border-color: var(--app-danger); }
        .op-card-h .btn-filtros { margin-left: auto; }
        .op-ativos { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; padding: 10px 16px; border-bottom: 1px solid var(--app-border); background: var(--app-surface-2); }
        .op-ativos .filter-chip { background: var(--app-info-soft); color: var(--app-info); border-color: var(--app-info-border); }
        .op-filtros { padding: 16px; border-bottom: 1px solid var(--app-border); background: var(--app-surface-2); }
        .op-filtros .form-label { font-size: .8rem; font-weight: 600; color: var(--app-neutral); margin-bottom: 4px; }

        /* lista: operação | situação | pago | lucro | falta receber | ações — vira cartão no celular */
        .op-grid { display: grid; grid-template-columns: minmax(14rem, 1.6fr) minmax(12rem, 1.3fr) repeat(3, minmax(8rem, auto)) auto; }
        .op-grid > .h { font-size: .72rem; letter-spacing: .04em; text-transform: uppercase; font-weight: 700; color: var(--app-neutral); padding: 9px 12px;
                        background: var(--app-surface-2); border-bottom: 1px solid var(--app-border); text-decoration: none; white-space: nowrap; }
        .op-grid > a.h:hover, .op-grid > a.h.is-on { color: var(--app-info); }
        .op-grid > .h.n { text-align: right; }
        .op-row { display: contents; }
        .op-row > div { display: flex; flex-direction: column; justify-content: center; padding: 11px 12px; border-bottom: 1px solid var(--app-border); min-width: 0; }
        .op-row:hover > div { background: var(--app-surface-2); }
        .op-row .who { font-weight: 600; color: var(--app-ink); text-decoration: none; overflow-wrap: anywhere; }
        .op-row .who:hover { color: var(--app-info); }
        .op-row .meta, .op-row .sub { font-size: .8rem; color: var(--app-neutral); }
        .op-row .sub { margin-top: 3px; }
        .op-row .status-pill { align-self: flex-start; }
        .op-row .n { text-align: right; align-items: flex-end; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .op-row .falta { font-weight: 700; }
        .op-row .lbl { display: none; }
        .op-row .zero { color: var(--app-neutral); }
        .op-vazio { padding: 8px 0; }

        @media (max-width: 991.98px) {
            .op-stats { grid-template-columns: 1fr; gap: 10px; }
        }
        @media (max-width: 767.98px) {
            .op-card-h .btn-filtros { margin-left: 0; }
            .op-busca { width: 100%; }
            .page-toolbar form { flex: 1 1 100%; }
            .op-grid { display: block; }
            .op-grid > .h { display: none; }
            .op-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "op op" "sit falta" "pago lucro"; position: relative;
                      gap: 6px 12px; padding: 12px 16px; border-bottom: 1px solid var(--app-border); }
            .op-row > div { padding: 0; border: 0; }
            .op-row:hover > div { background: none; }
            .op-row .c-op { grid-area: op; }
            .op-row .c-sit { grid-area: sit; }
            .op-row .c-pago { grid-area: pago; align-items: flex-start; }
            .op-row .c-lucro { grid-area: lucro; }
            .op-row .c-falta { grid-area: falta; }
            .op-row .c-pago, .op-row .c-lucro { flex-direction: row; gap: 4px; font-size: .8rem; white-space: normal; }
            .op-row .c-pago { justify-content: flex-start; }
            .op-row .c-lucro { justify-content: flex-end; }
            .op-row .c-pago .lbl, .op-row .c-lucro .lbl { display: inline; color: var(--app-neutral); }
            .op-row .c-op { padding-right: 36px; }
            .op-row .c-act { position: absolute; top: 8px; right: 10px; }
            .op-row .c-act .btn-ico:not(.danger) { display: none; }
            .op-row .c-falta .falta { font-size: 1.05rem; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">

        <div class="page-toolbar">
            <div>
                <h1><i class="bi bi-cash-stack text-primary"></i> Operações</h1>
                <div class="text-muted small mt-1">Antecipações e empréstimos</div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <form method="GET" action="listar_operacoes.php" role="search">
                    <?php foreach (['situacao', 'sort', 'dir'] as $k): if ($q[$k] !== '' && !($k === 'sort' && $q[$k] === 'id')): ?>
                        <input type="hidden" name="<?php echo $k; ?>" value="<?php echo htmlspecialchars($q[$k]); ?>">
                    <?php endif; endforeach; ?>
                    <div class="input-group input-group-sm op-busca">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" name="search" aria-label="Buscar operação"
                               placeholder="Buscar nº ou nome" value="<?php echo htmlspecialchars($q['search']); ?>">
                    </div>
                </form>
                <a href="simulacao.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Nova operação</a>
            </div>
        </div>

        <?php if (($_GET['status'] ?? '') === 'deleted'): ?>
            <div class="alert alert-success">Operação excluída.</div>
        <?php elseif (($_GET['status'] ?? '') === 'error'): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars((string) ($_GET['msg'] ?? 'Não foi possível concluir.')); ?></div>
        <?php endif; ?>
        <?php if ($erroDados): ?>
            <div class="alert alert-warning">Não foi possível carregar as operações. Rode a atualização do banco (update.php) e recarregue.</div>
        <?php endif; ?>

        <?php if ($ativos || $q['situacao'] !== ''): ?>
            <div class="op-escopo">Números <?php echo $total === 1 ? 'da operação filtrada' : "das {$total} operações filtradas"; ?></div>
        <?php endif; ?>
        <section class="op-stats">
            <div class="op-stat <?php echo $resumo['atrasado'] > 0 ? 't-danger' : ''; ?>">
                <div class="l">Falta receber</div>
                <div class="v"><?php echo opMoeda($resumo['falta_receber']); ?></div>
                <div class="d">
                    <?php if ($resumo['atrasado'] > 0): ?>
                        <span class="loss"><?php echo opMoeda($resumo['atrasado']); ?> atrasado</span> (sem juros)
                        em <?php echo $resumo['n_atrasadas']; ?> operaç<?php echo $resumo['n_atrasadas'] === 1 ? 'ão' : 'ões'; ?>
                    <?php else: ?>
                        nada atrasado
                    <?php endif; ?>
                </div>
            </div>
            <div class="op-stat">
                <div class="l">Pago aos clientes</div>
                <div class="v"><?php echo opMoeda($resumo['pago']); ?></div>
                <div class="d">volta <?php echo opMoeda($resumo['nominal']); ?> no total</div>
            </div>
            <div class="op-stat t-profit">
                <div class="l">Lucro</div>
                <div class="v"><?php echo opMoeda($resumo['lucro']); ?></div>
                <div class="d"><?php echo $resumo['nominal'] > 0
                    ? 'margem ' . number_format($resumo['lucro'] / $resumo['nominal'] * 100, 1, ',', '.') . '% sobre o que volta'
                    : 'sem operações'; ?></div>
            </div>
        </section>

        <section class="op-card">
            <div class="op-card-h">
                <nav class="op-tabs" aria-label="Situação">
                    <a class="op-tab <?php echo $q['situacao'] === '' ? 'is-on' : ''; ?>" href="<?php echo htmlspecialchars(opUrl(['situacao' => null])); ?>">Todas <b><?php echo count($base); ?></b></a>
                    <?php foreach (OPERACOES_SITUACOES as $chave => $rotulo):
                        if ($contagem[$chave] === 0 && $q['situacao'] !== $chave) continue; ?>
                        <a class="op-tab <?php echo $chave === 'atrasada' ? 't-danger' : ''; ?> <?php echo $q['situacao'] === $chave ? 'is-on' : ''; ?>"
                           href="<?php echo htmlspecialchars(opUrl(['situacao' => $chave])); ?>">
                            <?php echo $rotulo; ?> <b><?php echo $contagem[$chave]; ?></b><?php
                            if ($chave === 'atrasada' && $atrasadoBase > 0) echo ' · ' . opMoeda($atrasadoBase) . ' sem juros'; ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
                <button class="btn btn-sm btn-outline-secondary btn-filtros" type="button" data-bs-toggle="collapse" data-bs-target="#opFiltros"
                        aria-expanded="false" aria-controls="opFiltros">
                    <i class="bi bi-funnel"></i> Filtrar por cliente, tipo, data ou valor
                </button>
            </div>

            <?php if ($ativos): ?>
                <div class="op-ativos">
                    <?php foreach ($ativos as [$rotulo, $remove]): ?>
                        <span class="filter-chip"><?php echo htmlspecialchars($rotulo); ?>
                            <a href="<?php echo htmlspecialchars(opUrl($remove)); ?>" class="x" title="Tirar filtro" aria-label="Tirar filtro <?php echo htmlspecialchars($rotulo); ?>"><i class="bi bi-x"></i></a>
                        </span>
                    <?php endforeach; ?>
                    <a class="filter-chip btn-clear" href="<?php echo htmlspecialchars(opUrl(array_fill_keys(['search', 'filter_cedente', 'filter_tipo_operacao', 'filter_valor_min', 'filter_valor_max', 'filter_data', 'filter_data_inicio', 'filter_data_fim'], null))); ?>">
                        <i class="bi bi-x-circle"></i> Limpar filtros
                    </a>
                </div>
            <?php endif; ?>

            <div class="collapse" id="opFiltros">
                <form method="GET" action="listar_operacoes.php" class="op-filtros">
                    <?php foreach (['search', 'situacao', 'sort', 'dir'] as $k): if ($q[$k] !== ''): ?>
                        <input type="hidden" name="<?php echo $k; ?>" value="<?php echo htmlspecialchars($q[$k]); ?>">
                    <?php endif; endforeach; ?>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="filter_cedente" class="form-label">Cliente</label>
                            <select class="form-select" id="filter_cedente" name="filter_cedente">
                                <option value="">Todos os clientes</option>
                                <?php foreach ($clientes as $id => $nome): ?>
                                    <option value="<?php echo (int) $id; ?>" <?php echo $q['filter_cedente'] === (int) $id ? 'selected' : ''; ?>><?php echo htmlspecialchars($nome); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <span class="form-label d-block">Tipo</span>
                            <div class="d-flex flex-wrap gap-3 pt-1">
                                <?php foreach (OPERACOES_TIPOS as $val => $lab): ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="filter_tipo_operacao[]" value="<?php echo $val; ?>" id="to_<?php echo $val; ?>"
                                            <?php echo in_array($val, $q['filter_tipo_operacao'], true) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="to_<?php echo $val; ?>"><?php echo $lab; ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label for="filter_data" class="form-label">Feita em</label>
                            <select class="form-select" id="filter_data" name="filter_data">
                                <option value="">Qualquer data</option>
                                <?php foreach (OPERACOES_PERIODOS as $val => $lab): ?>
                                    <option value="<?php echo $val; ?>" <?php echo $q['filter_data'] === $val ? 'selected' : ''; ?>><?php echo $lab; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8" id="custom_dates_wrap" <?php echo $q['filter_data'] === 'custom' ? '' : 'hidden'; ?>>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="filter_data_inicio" class="form-label">De</label>
                                    <input type="date" class="form-control" id="filter_data_inicio" name="filter_data_inicio" value="<?php echo htmlspecialchars((string) $dataInicio); ?>">
                                </div>
                                <div class="col-6">
                                    <label for="filter_data_fim" class="form-label">Até</label>
                                    <input type="date" class="form-control" id="filter_data_fim" name="filter_data_fim" value="<?php echo htmlspecialchars((string) $dataFim); ?>">
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="filter_valor_min" class="form-label">Pago ao cliente, a partir de</label>
                            <div class="input-group"><span class="input-group-text">R$</span>
                                <input type="number" class="form-control" id="filter_valor_min" name="filter_valor_min" step="0.01" min="0" placeholder="10000"
                                       value="<?php echo $q['filter_valor_min'] > 0 ? $q['filter_valor_min'] : ''; ?>"></div>
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="filter_valor_max" class="form-label">até</label>
                            <div class="input-group"><span class="input-group-text">R$</span>
                                <input type="number" class="form-control" id="filter_valor_max" name="filter_valor_max" step="0.01" min="0" placeholder="50000"
                                       value="<?php echo $q['filter_valor_max'] > 0 ? $q['filter_valor_max'] : ''; ?>"></div>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Filtrar</button>
                        </div>
                    </div>
                </form>
            </div>

            <?php if (!$pagLinhas): ?>
                <div class="op-vazio">
                    <?php echo !$todas
                        ? ui_empty_state('bi-inbox', 'Nenhuma operação registrada', 'Ainda não há operações cadastradas.', ['label' => 'Nova operação', 'href' => 'simulacao.php', 'icon' => 'bi-plus-circle'])
                        : ui_empty_state('bi-search', 'Nenhuma operação encontrada', 'Nada bate com a busca ou os filtros escolhidos.', ['label' => 'Ver todas', 'href' => 'listar_operacoes.php', 'icon' => 'bi-x-circle']); ?>
                </div>
            <?php else: ?>
                <div class="op-grid">
                    <?php echo opOrdem('id', 'Operação'); ?>
                    <?php echo opOrdem('situacao', 'Situação'); ?>
                    <?php echo opOrdem('pago', 'Pago ao cliente', 'n'); ?>
                    <?php echo opOrdem('lucro', 'Lucro', 'n'); ?>
                    <?php echo opOrdem('falta_receber', 'Falta receber', 'n'); ?>
                    <span class="h"></span>
                    <?php foreach ($pagLinhas as $op):
                        [$pillCls, $pillIco] = OP_PILL[$op['situacao']];
                        $url = 'detalhes_operacao.php?id=' . $op['id']; ?>
                        <div class="op-row">
                            <div class="c-op">
                                <a class="who" href="<?php echo $url; ?>">#<?php echo $op['id']; ?> · <?php echo htmlspecialchars($op['cliente_nome']); ?></a>
                                <span class="meta"><?php echo OPERACOES_TIPOS[$op['tipo_operacao']]; ?> · <?php echo operacoes_data($op['data']); ?> · <?php echo number_format($op['taxa_mensal'] * 100, 2, ',', '.'); ?>% a.m.</span>
                            </div>
                            <div class="c-sit">
                                <span class="status-pill <?php echo $pillCls; ?>"><i class="bi bi-<?php echo $pillIco; ?>"></i> <?php echo htmlspecialchars($op['situacao_rotulo']); ?></span>
                                <?php if ($op['situacao_detalhe'] !== ''): ?><span class="sub"><?php echo htmlspecialchars($op['situacao_detalhe']); ?></span><?php endif; ?>
                            </div>
                            <div class="n c-pago"><span class="lbl">Pago</span><?php echo opMoeda($op['pago']); ?></div>
                            <div class="n c-lucro"><span class="lbl">Lucro</span><?php echo $op['lucro'] !== null ? '<span class="profit">' . opMoeda($op['lucro']) . '</span>' : '<span class="zero">—</span>'; ?></div>
                            <div class="n c-falta">
                                <?php if ($op['falta_receber'] > 0): ?>
                                    <span class="falta <?php echo $op['atrasado'] > 0 ? 'loss' : ''; ?>"><?php echo opMoeda($op['falta_receber']); ?></span>
                                    <span class="sub">de <?php echo opMoeda($op['nominal']); ?></span>
                                <?php else: ?>
                                    <span class="zero">—</span>
                                <?php endif; ?>
                            </div>
                            <div class="c-act">
                                <div class="row-actions">
                                    <a href="<?php echo $url; ?>" class="btn-ico" title="Abrir operação" aria-label="Abrir operação #<?php echo $op['id']; ?>"><i class="bi bi-chevron-right"></i></a>
                                    <a href="excluir_operacao.php?id=<?php echo $op['id']; ?>" class="btn-ico danger delete-operacao-btn" data-operacao-id="<?php echo $op['id']; ?>"
                                       title="Excluir" aria-label="Excluir operação #<?php echo $op['id']; ?>"><i class="bi bi-trash3"></i></a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="pagination-bar">
                    <div class="info">Mostrando <strong><?php echo ($pagina - 1) * OPERACOES_POR_PAGINA + 1; ?>–<?php echo ($pagina - 1) * OPERACOES_POR_PAGINA + count($pagLinhas); ?></strong>
                        de <strong><?php echo $total; ?></strong> operaç<?php echo $total === 1 ? 'ão' : 'ões'; ?></div>
                    <?php if ($totalPaginas > 1): ?>
                        <ul class="pagination">
                            <li class="page-item <?php echo $pagina <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo htmlspecialchars(opUrl(['page' => $pagina - 1])); ?>" aria-label="Anterior">«</a></li>
                            <?php for ($i = max(1, $pagina - 2); $i <= min($totalPaginas, $pagina + 2); $i++): ?>
                                <li class="page-item <?php echo $i === $pagina ? 'active' : ''; ?>"><a class="page-link" href="<?php echo htmlspecialchars(opUrl(['page' => $i])); ?>"><?php echo $i; ?></a></li>
                            <?php endfor; ?>
                            <li class="page-item <?php echo $pagina >= $totalPaginas ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo htmlspecialchars(opUrl(['page' => $pagina + 1])); ?>" aria-label="Próxima">»</a></li>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const periodo = document.getElementById('filter_data');
            const datas = document.getElementById('custom_dates_wrap');
            periodo.addEventListener('change', () => { datas.hidden = periodo.value !== 'custom'; });

            document.querySelectorAll('.delete-operacao-btn').forEach(btn => {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    const id = this.dataset.operacaoId;
                    const url = this.href;
                    if (confirm(`ATENÇÃO!\n\nExcluir Operação #${id}?\n\n- Esta ação NÃO pode ser desfeita.\n- Todos os recebíveis associados serão EXCLUÍDOS.`)) {
                        if (confirm(`CONFIRMAÇÃO FINAL:\n\nExcluir PERMANENTEMENTE a Operação #${id}?`)) {
                            window.location.href = url;
                        }
                    }
                });
            });
        });
    </script>
</body>
</html>
