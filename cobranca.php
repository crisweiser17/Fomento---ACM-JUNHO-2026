<?php require_once 'auth_check.php'; ?>
<?php
// Cobrança: parcelas vencidas em aberto, por cliente / por operação / lista, com botão de WhatsApp.
require_once 'db_connection.php';
require_once 'functions.php';
require_once 'csrf.php';
require_once 'cobranca_dados.php';
require_once 'cobranca_mensagens.php';
require_once 'whatsapp_helpers.php';

$abas = [
    'clientes' => ['icone' => 'bi-people-fill', 'titulo' => 'Por cliente'],
    'operacoes' => ['icone' => 'bi-receipt', 'titulo' => 'Por operação'],
    'parcelas' => ['icone' => 'bi-list-ul', 'titulo' => 'Parcelas'],
];
$aba = isset($abas[$_GET['aba'] ?? '']) ? $_GET['aba'] : 'clientes';
$filtros = [
    'faixa' => isset(COBRANCA_FAIXAS[$_GET['faixa'] ?? '']) ? $_GET['faixa'] : '',
    'tipo' => in_array($_GET['tipo'] ?? '', ['emprestimo', 'antecipacao'], true) ? $_GET['tipo'] : '',
    'busca' => trim((string) ($_GET['busca'] ?? '')),
];

try {
    $linhas = cobranca_buscar_vencidos($pdo, $filtros);
    $perdasMes = cobranca_perdas_mes($pdo);
} catch (PDOException $e) {
    error_log('cobranca.php: ' . $e->getMessage());
    die('Erro ao carregar a cobrança. Rode a atualização do banco (update.php) e tente de novo.');
}
$porCliente = cobranca_agrupar($linhas, 'sacado_id');
$porOperacao = cobranca_agrupar($linhas, 'operacao_id');
$totais = [
    'atual' => array_sum(array_column($linhas, 'valor_atual')),
    'original' => array_sum(array_column($linhas, 'valor_original')),
    'capital' => array_sum(array_column($linhas, 'capital')),
];
$contagem = ['clientes' => count($porCliente), 'operacoes' => count($porOperacao), 'parcelas' => count($linhas)];

/** URL desta tela trocando só alguns parâmetros. */
function cobranca_url(array $troca): string
{
    global $aba, $filtros;
    $q = array_filter(array_merge(['aba' => $aba] + $filtros, $troca), static fn($v) => $v !== '' && $v !== null);
    return 'cobranca.php' . ($q ? '?' . http_build_query($q) : '');
}

function pill_atraso(int $dias): string
{
    $classe = $dias > 90 ? 'at-grave' : ($dias > 30 ? 'at-alto' : 'at-leve');
    return '<span class="atraso-pill ' . $classe . '">' . $dias . ($dias === 1 ? ' dia' : ' dias') . '</span>';
}

/** Botão que abre o WhatsApp com a mensagem pronta (form POST em aba nova). */
function botao_whatsapp(string $campo, int $id, ?string $telefone, string $rotulo, int $clienteId): string
{
    if (whatsapp_telefone_envio($telefone) === '') {
        return '<a href="form_cliente.php?id=' . $clienteId . '" class="btn btn-sm btn-outline-secondary" title="Cadastre o WhatsApp do cliente">'
            . '<i class="bi bi-telephone-x"></i> Sem WhatsApp</a>';
    }
    return '<form method="post" action="cobranca_whatsapp.php" target="_blank" class="d-inline form-cobrar">'
        . csrf_field()
        . '<input type="hidden" name="' . $campo . '" value="' . $id . '">'
        . '<button type="submit" class="btn btn-sm btn-success" data-no-loading><i class="bi bi-whatsapp"></i> ' . htmlspecialchars($rotulo) . '</button>'
        . '</form>';
}

function botao_perda_parcela(array $l): string
{
    $desc = 'Parcela ' . $l['numero_parcela'] . '/' . $l['total_parcelas'] . ' · ' . $l['devedor_nome']
        . ' · ' . moeda_br($l['valor_original']) . ' · venc. ' . data_br($l['data_vencimento']);
    return '<button type="button" class="btn-ico danger" data-perda-recebivel="' . (int) $l['id'] . '" data-perda-descricao="'
        . htmlspecialchars($desc) . '" title="Marcar como perda" aria-label="Marcar como perda"><i class="bi bi-x-octagon"></i></button>';
}

function pill_tipo(string $tipo): string
{
    return $tipo === 'emprestimo'
        ? '<span class="pill-tipo empr"><i class="bi bi-cash-coin"></i> Empréstimo</span>'
        : '<span class="pill-tipo antecip"><i class="bi bi-arrow-return-left"></i> Antecipação</span>';
}

$pageTitle = 'Cobrança';
require_once 'head.php';
?>
<style>
    .atraso-pill { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: .76rem; font-weight: 600; white-space: nowrap; }
    .atraso-pill.at-leve  { background: var(--app-warn-soft); color: var(--app-warn); }
    .atraso-pill.at-alto  { background: var(--app-danger-soft); color: var(--app-danger); }
    .atraso-pill.at-grave { background: var(--app-danger); color: #fff; }

    /* Abas em formato de pasta, grudadas no painel de filtros + lista */
    .pasta-abas { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: -1px; position: relative; z-index: 1; }
    .pasta-aba { display: flex; align-items: center; gap: 10px; padding: 10px 16px; border: 1px solid var(--app-border); border-bottom: 0;
                 border-radius: 12px 12px 0 0; background: var(--app-surface-2); color: var(--app-neutral); text-decoration: none; flex: 1 1 160px; }
    .pasta-aba i { font-size: 1.2rem; }
    .pasta-aba .t { font-weight: 600; color: var(--app-text, #1f2937); line-height: 1.1; }
    .pasta-aba .s { font-size: .76rem; }
    .pasta-aba.ativa { background: #fff; color: var(--app-info); box-shadow: inset 0 3px 0 var(--app-info); }
    .pasta-painel { background: #fff; border: 1px solid var(--app-border); border-radius: 0 12px 12px 12px; }
    .painel-filtros { padding: 14px 16px; border-bottom: 1px solid var(--app-border); display: grid; gap: 10px; }
    .filtro-linha { display: grid; grid-template-columns: 110px 1fr; align-items: center; gap: 8px; }
    .filtro-linha > .rot { font-size: .74rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--app-neutral); }
    .filtro-linha .opcoes { display: flex; flex-wrap: wrap; gap: 6px; }
    .filtro-linha .filter-chip.is-active { background: var(--app-info); color: #fff; border-color: var(--app-info); }

    .cb-table { width: 100%; }
    .cb-table td, .cb-table th { vertical-align: middle; }
    .cb-sub td { background: #fbfcfe !important; }
    .cb-sub .mini { width: 100%; font-size: .85rem; }
    .cb-sub .mini td { padding: 6px 8px; border-top: 1px solid var(--app-border); }
    .cb-nome { font-weight: 600; }
    .cb-meta { font-size: .78rem; color: var(--app-neutral); }
    .cb-acoes { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; justify-content: flex-end; }
    .cb-table .num, .cb-table strong { white-space: nowrap; }

    @media (max-width: 767.98px) {
        .filtro-linha { grid-template-columns: 1fr; }
        .pasta-aba { flex: 1 1 0; min-width: 0; padding: 8px 10px; gap: 6px; }
        .pasta-aba > i { display: none; }
        .pasta-aba .t { font-size: .85rem; }
        .pasta-aba .s { font-size: .7rem; }
        .cb-table thead { display: none; }
        .cb-table, .cb-table tbody, .cb-table tr, .cb-table td { display: block; width: 100%; }
        .cb-table > tbody > tr { border-bottom: 1px solid var(--app-border); padding: 10px 12px; }
        .cb-table > tbody > tr > td { border: 0 !important; padding: 3px 0 !important; display: flex; justify-content: space-between; gap: 12px; text-align: right; }
        .cb-table > tbody > tr > td::before { content: attr(data-label); font-size: .74rem; font-weight: 600; color: var(--app-neutral); text-align: left; }
        .cb-table > tbody > tr > td.cb-titulo { display: block; text-align: left; }
        .cb-table > tbody > tr > td.cb-titulo::before { content: none; }
        .cb-table > tbody > tr > td.cb-acoes-td::before { content: none; }
        .cb-acoes { justify-content: flex-start; width: 100%; }
        .cb-sub .mini tr { display: block; padding: 6px 0; }
        .cb-sub .mini td { display: inline-block; border: 0; padding: 2px 6px 2px 0; }
    }
</style>

<div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">
    <div class="page-toolbar">
        <div>
            <h1><i class="bi bi-bell text-danger"></i> Cobrança</h1>
            <div class="text-muted small mt-1">Parcelas vencidas e em aberto: quem cobrar hoje e quanto.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="listar_recebiveis.php?quick_filter=perdas" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-octagon"></i> Ver perdas</a>
        </div>
    </div>

    <div class="kpi-strip">
        <div class="kpi-card">
            <div class="k-icon b-danger"><i class="bi bi-exclamation-triangle-fill"></i></div>
            <div class="k-label">Vencido em aberto</div>
            <div class="k-value"><?php echo moeda_br($totais['atual']); ?></div>
            <div class="k-trend">atualizado hoje · face <?php echo moeda_br($totais['original']); ?></div>
        </div>
        <div class="kpi-card">
            <div class="k-icon b-warn"><i class="bi bi-people-fill"></i></div>
            <div class="k-label">Clientes inadimplentes</div>
            <div class="k-value"><?php echo $contagem['clientes']; ?></div>
            <div class="k-trend"><?php echo $contagem['parcelas']; ?> parcela(s) vencida(s)</div>
        </div>
        <div class="kpi-card">
            <div class="k-icon b-blue"><i class="bi bi-safe"></i></div>
            <div class="k-label">Capital em risco</div>
            <div class="k-value"><?php echo moeda_br($totais['capital']); ?></div>
            <div class="k-trend">valor adiantado ainda não recuperado</div>
        </div>
        <div class="kpi-card">
            <div class="k-icon b-danger"><i class="bi bi-x-octagon"></i></div>
            <div class="k-label">Perdas no mês</div>
            <div class="k-value"><?php echo moeda_br($perdasMes); ?></div>
            <div class="k-trend">capital marcado como perdido</div>
        </div>
    </div>

    <nav class="pasta-abas mt-3" aria-label="Visões da cobrança">
        <?php foreach ($abas as $chave => $a): ?>
            <a href="<?php echo htmlspecialchars(cobranca_url(['aba' => $chave])); ?>" class="pasta-aba <?php echo $aba === $chave ? 'ativa' : ''; ?>" <?php echo $aba === $chave ? 'aria-current="page"' : ''; ?>>
                <i class="bi <?php echo $a['icone']; ?>"></i>
                <span><span class="t d-block"><?php echo $a['titulo']; ?></span><span class="s"><?php echo $contagem[$chave]; ?> com atraso</span></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="pasta-painel mb-4">
        <div class="painel-filtros">
            <div class="filtro-linha">
                <span class="rot">Atraso</span>
                <div class="opcoes">
                    <a class="filter-chip <?php echo $filtros['faixa'] === '' ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(cobranca_url(['faixa' => ''])); ?>">Todos</a>
                    <?php foreach (array_keys(COBRANCA_FAIXAS) as $f): ?>
                        <a class="filter-chip <?php echo $filtros['faixa'] === $f ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(cobranca_url(['faixa' => $f])); ?>"><?php echo $f; ?> dias</a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="filtro-linha">
                <span class="rot">Tipo</span>
                <div class="opcoes">
                    <?php foreach (['' => 'Todos', 'emprestimo' => 'Empréstimo', 'antecipacao' => 'Antecipação'] as $v => $rot): ?>
                        <a class="filter-chip <?php echo $filtros['tipo'] === $v ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(cobranca_url(['tipo' => $v])); ?>"><?php echo $rot; ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <form class="filtro-linha" method="get" action="cobranca.php" role="search">
                <label class="rot" for="busca">Buscar</label>
                <div class="d-flex gap-2">
                    <input type="hidden" name="aba" value="<?php echo htmlspecialchars($aba); ?>">
                    <?php if ($filtros['faixa'] !== ''): ?><input type="hidden" name="faixa" value="<?php echo htmlspecialchars($filtros['faixa']); ?>"><?php endif; ?>
                    <?php if ($filtros['tipo'] !== ''): ?><input type="hidden" name="tipo" value="<?php echo htmlspecialchars($filtros['tipo']); ?>"><?php endif; ?>
                    <input type="search" class="form-control form-control-sm" id="busca" name="busca" value="<?php echo htmlspecialchars($filtros['busca']); ?>" placeholder="Nome do cliente ou nº da operação">
                    <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-search"></i></button>
                </div>
            </form>
        </div>

        <?php if (!$linhas): ?>
            <div class="empty-state p-5 text-center text-muted">
                <i class="bi bi-emoji-smile" style="font-size:2.2rem"></i>
                <p class="mt-2 mb-0">Nenhuma parcela vencida <?php echo array_filter($filtros) ? 'com esses filtros' : 'em aberto'; ?>.</p>
            </div>
        <?php elseif ($aba === 'clientes'): ?>
            <div class="table-responsive-md">
            <table class="table data-table cb-table mb-0">
                <thead><tr>
                    <th>Cliente</th><th class="text-center">Parcelas</th><th>Maior atraso</th>
                    <th class="text-end">Em aberto (hoje)</th><th>Última cobrança</th><th class="text-end">Ações</th>
                </tr></thead>
                <tbody>
                <?php foreach ($porCliente as $g): $p = $g['linhas'][0]; $sub = 'sub-cli-' . (int) $g['chave']; ?>
                    <tr>
                        <td class="cb-titulo">
                            <a class="cb-nome text-decoration-none" href="visualizar_cliente.php?id=<?php echo (int) $g['chave']; ?>"><?php echo htmlspecialchars($p['devedor_nome'] ?? 'Sem nome'); ?></a>
                            <div class="cb-meta"><?php echo htmlspecialchars(telefone_formatado($p['telefone_cobranca']) ?: 'sem telefone'); ?></div>
                        </td>
                        <td data-label="Parcelas" class="text-md-center"><?php echo $g['qtd']; ?></td>
                        <td data-label="Maior atraso"><?php echo pill_atraso($g['dias_max']); ?></td>
                        <td data-label="Em aberto (hoje)" class="text-end">
                            <div class="cb-valor">
                            <div class="num"><?php echo moeda_br($g['total_atual']); ?></div>
                            <div class="cb-meta">face <?php echo moeda_br($g['total_original']); ?></div>
                            </div>
                        </td>
                        <td data-label="Última cobrança" class="ultima-cobranca"><?php echo cobranca_quando($g['ultima_cobranca']); ?></td>
                        <td class="cb-acoes-td">
                            <div class="cb-acoes">
                                <?php echo botao_whatsapp('sacado_id', (int) $g['chave'], $p['telefone_cobranca'], 'Cobrar', (int) $g['chave']); ?>
                                <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo $sub; ?>" aria-expanded="false" aria-controls="<?php echo $sub; ?>">
                                    <i class="bi bi-chevron-down"></i> Parcelas
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr class="collapse cb-sub" id="<?php echo $sub; ?>">
                        <td colspan="6" class="cb-titulo">
                            <table class="mini">
                                <?php foreach ($g['linhas'] as $l): ?>
                                    <tr>
                                        <td><a href="detalhes_operacao.php?id=<?php echo (int) $l['operacao_id']; ?>">Op. #<?php echo (int) $l['operacao_id']; ?></a> · parcela <?php echo $l['numero_parcela']; ?>/<?php echo $l['total_parcelas']; ?></td>
                                        <td>venceu <?php echo data_br($l['data_vencimento']); ?> <?php echo pill_atraso($l['dias_atraso']); ?></td>
                                        <td class="text-md-end"><strong><?php echo moeda_br($l['valor_atual']); ?></strong></td>
                                        <td class="text-md-end"><div class="cb-acoes">
                                            <?php echo botao_whatsapp('recebivel_id', (int) $l['id'], $l['telefone_cobranca'], 'Cobrar com Pix', (int) $l['sacado_id']); ?>
                                            <?php echo botao_perda_parcela($l); ?>
                                        </div></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php elseif ($aba === 'operacoes'): ?>
            <div class="table-responsive-md">
            <table class="table data-table cb-table mb-0">
                <thead><tr>
                    <th>Operação</th><th>Devedor</th><th class="text-center">Vencidas</th><th>Maior atraso</th>
                    <th class="text-end">Em aberto (hoje)</th><th class="text-end">Ações</th>
                </tr></thead>
                <tbody>
                <?php foreach ($porOperacao as $g): $p = $g['linhas'][0]; ?>
                    <tr>
                        <td class="cb-titulo">
                            <a class="cb-nome text-decoration-none" href="detalhes_operacao.php?id=<?php echo (int) $g['chave']; ?>">Operação #<?php echo (int) $g['chave']; ?></a>
                            <div><?php echo pill_tipo($p['tipo_operacao']); ?></div>
                        </td>
                        <td data-label="Devedor"><?php echo htmlspecialchars($p['devedor_nome'] ?? '—'); ?></td>
                        <td data-label="Vencidas" class="text-md-center"><?php echo $g['qtd']; ?> de <?php echo (int) $p['total_parcelas']; ?></td>
                        <td data-label="Maior atraso"><?php echo pill_atraso($g['dias_max']); ?></td>
                        <td data-label="Em aberto (hoje)" class="text-end">
                            <div class="cb-valor">
                            <div class="num"><?php echo moeda_br($g['total_atual']); ?></div>
                            <div class="cb-meta">capital <?php echo moeda_br($g['capital']); ?></div>
                            </div>
                        </td>
                        <td class="cb-acoes-td"><div class="cb-acoes">
                            <?php echo botao_whatsapp('sacado_id', (int) $p['sacado_id'], $p['telefone_cobranca'], 'Cobrar', (int) $p['sacado_id']); ?>
                            <a class="btn btn-sm btn-outline-secondary" href="detalhes_operacao.php?id=<?php echo (int) $g['chave']; ?>"><i class="bi bi-eye"></i> Ver</a>
                            <button type="button" class="btn-ico danger" data-perda-operacao="<?php echo (int) $g['chave']; ?>"
                                    data-perda-descricao="Operação #<?php echo (int) $g['chave']; ?> · <?php echo htmlspecialchars((string) $p['devedor_nome']); ?>: todas as parcelas em aberto viram perda."
                                    title="Marcar operação como perda" aria-label="Marcar operação como perda"><i class="bi bi-x-octagon"></i></button>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php else: ?>
            <div class="table-responsive-md">
            <table class="table data-table cb-table mb-0">
                <thead><tr>
                    <th>Parcela</th><th>Devedor</th><th>Vencimento</th><th class="text-end">Valor</th>
                    <th>Última cobrança</th><th class="text-end">Ações</th>
                </tr></thead>
                <tbody>
                <?php foreach ($linhas as $l): ?>
                    <tr>
                        <td class="cb-titulo">
                            <a class="cb-nome text-decoration-none" href="detalhes_operacao.php?id=<?php echo (int) $l['operacao_id']; ?>">Op. #<?php echo (int) $l['operacao_id']; ?> · <?php echo $l['numero_parcela']; ?>/<?php echo $l['total_parcelas']; ?></a>
                            <div><?php echo pill_tipo($l['tipo_operacao']); ?></div>
                        </td>
                        <td data-label="Devedor"><a href="visualizar_cliente.php?id=<?php echo (int) $l['sacado_id']; ?>" class="text-decoration-none"><?php echo htmlspecialchars($l['devedor_nome'] ?? '—'); ?></a></td>
                        <td data-label="Vencimento"><?php echo data_br($l['data_vencimento']); ?> <?php echo pill_atraso($l['dias_atraso']); ?></td>
                        <td data-label="Valor" class="text-end">
                            <div class="cb-valor">
                            <div class="num"><?php echo moeda_br($l['valor_atual']); ?></div>
                            <div class="cb-meta">original <?php echo moeda_br($l['valor_original']); ?></div>
                            </div>
                        </td>
                        <td data-label="Última cobrança" class="ultima-cobranca"><?php echo cobranca_quando($l['ultima_cobranca']); ?></td>
                        <td class="cb-acoes-td"><div class="cb-acoes">
                            <?php echo botao_whatsapp('recebivel_id', (int) $l['id'], $l['telefone_cobranca'], 'Cobrar com Pix', (int) $l['sacado_id']); ?>
                            <?php echo botao_perda_parcela($l); ?>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Depois de abrir o WhatsApp, a linha passa a mostrar "hoje" na última cobrança.
document.addEventListener('submit', function (e) {
    const form = e.target.closest('.form-cobrar');
    if (!form) return;
    const linha = form.closest('tr');
    const celula = linha && linha.querySelector('.ultima-cobranca');
    if (celula) celula.textContent = 'hoje';
});
</script>
<?php require 'modal_perda.php'; ?>
</body>
</html>
