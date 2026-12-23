<?php require_once 'auth_check.php'; ?>
<?php
require_once 'db_connection.php';
require_once 'leads_dados.php';
require_once 'csrf.php';
require_once 'whatsapp_helpers.php';
require_once 'ui_helpers.php';

$results_per_page = 25;
$hoje = date('Y-m-d');
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort = $_GET['sort'] ?? 'proximo_contato';
$dir = isset($_GET['dir']) && in_array(strtolower($_GET['dir']), ['asc', 'desc'], true) ? strtolower($_GET['dir']) : 'asc';
$quick = $_GET['quick'] ?? 'ativos';

$ativosSql = "('" . implode("','", array_keys(LEAD_ESTAGIOS)) . "')";
$allowed_sort = [
    'id' => 'l.id',
    'nome' => "COALESCE(NULLIF(l.empresa, ''), l.nome_contato)",
    'estagio' => "FIELD(l.estagio, '" . implode("','", array_keys(LEAD_ESTAGIOS + LEAD_ESTAGIOS_FINAIS)) . "')",
    'valor' => 'l.valor_pretendido',
    'proximo_contato' => 'l.proximo_contato IS NULL, l.proximo_contato',
    'data_atualizacao' => 'l.data_atualizacao',
];
if (!array_key_exists($sort, $allowed_sort)) $sort = 'proximo_contato';
// "IS NULL, coluna": sem data vai sempre para o fim, nos dois sentidos.
$sort_sql = $sort === 'proximo_contato' ? "l.proximo_contato IS NULL, l.proximo_contato {$dir}" : "{$allowed_sort[$sort]} {$dir}";

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(l.empresa LIKE :s1 OR l.nome_contato LIKE :s2 OR l.telefone LIKE :s3 OR l.documento LIKE :s4)';
    $digitos = lead_so_digitos($search);
    $params += [':s1' => "%{$search}%", ':s2' => "%{$search}%", ':s3' => '%' . ($digitos ?: $search) . '%', ':s4' => '%' . ($digitos ?: $search) . '%'];
}
if ($quick === 'ativos') {
    $where[] = "l.estagio IN {$ativosSql}";
} elseif (isset(LEAD_ESTAGIOS[$quick])) {
    $where[] = 'l.estagio = :q_estagio';
    $params[':q_estagio'] = $quick;
} elseif ($quick === 'retorno') {
    $where[] = "l.estagio IN {$ativosSql} AND l.proximo_contato <= :hoje";
    $params[':hoje'] = $hoje;
} elseif ($quick === 'perdidos') {
    $where[] = "l.estagio = 'perdido'";
} elseif ($quick === 'convertidos') {
    $where[] = "l.estagio = 'convertido'";
} elseif ($quick !== 'todos') {
    $quick = 'ativos';
    $where[] = "l.estagio IN {$ativosSql}";
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total_results = 0;
$leads = [];
$counts = array_fill_keys(array_merge(['ativos', 'retorno', 'perdido', 'convertido', 'total'], array_keys(LEAD_ESTAGIOS)), 0);
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM leads l {$whereSql}");
    $stmt->execute($params);
    $total_results = (int)$stmt->fetchColumn();

    $total_pages = max(1, (int)ceil($total_results / $results_per_page));
    $page = min($page, $total_pages);
    $offset = ($page - 1) * $results_per_page;

    $stmt = $pdo->prepare("SELECT l.*, u.email AS responsavel_email FROM leads l LEFT JOIN usuarios u ON l.responsavel_id = u.id
                           {$whereSql} ORDER BY {$sort_sql}, l.id DESC LIMIT :limit OFFSET :offset");
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':limit', $results_per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $leads = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmtC = $pdo->prepare("SELECT estagio, COUNT(*) AS qtd, SUM(estagio IN {$ativosSql} AND proximo_contato <= :hoje) AS retorno FROM leads GROUP BY estagio");
    $stmtC->execute([':hoje' => $hoje]);
    foreach ($stmtC as $r) {
        $counts[$r['estagio']] = ($counts[$r['estagio']] ?? 0) + (int)$r['qtd'];
        $counts['total'] += (int)$r['qtd'];
        $counts['retorno'] += (int)$r['retorno'];
        if (isset(LEAD_ESTAGIOS[$r['estagio']])) $counts['ativos'] += (int)$r['qtd'];
    }
} catch (PDOException $e) {
    error_log('listar_leads: ' . $e->getMessage());
    echo "<div class='alert alert-danger'>Erro ao carregar os leads.</div>";
    $total_pages = 1;
    $offset = 0;
}

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$csrfCampo = csrf_field();
function estagioBadge(string $estagio): string {
    $cls = ['novo' => 's-neutro', 'em_conversa' => 's-aberto', 'documentos' => 's-parcial', 'proposta' => 's-parcial',
            'aprovado' => 's-ativo', 'convertido' => 's-concluida', 'perdido' => 's-problema'];
    return '<span class="status-pill ' . ($cls[$estagio] ?? 's-neutro') . '">' . htmlspecialchars(lead_estagio_label($estagio)) . '</span>';
}
function iniciais(string $nome): string {
    $r = '';
    foreach (preg_split('/\s+/', trim($nome)) as $p) {
        if (mb_strlen($r) >= 2) break;
        $r .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $r ?: '?';
}
function getSortLink($column, $text, $currentSort, $currentDir, $params) {
    $newDir = ($currentSort === $column && $currentDir === 'asc') ? 'desc' : 'asc';
    $arrow = $currentSort === $column ? ($currentDir === 'asc' ? ' <i class="bi bi-arrow-up"></i>' : ' <i class="bi bi-arrow-down"></i>') : '';
    $params = array_filter(['sort' => $column, 'dir' => $newDir] + $params, fn($v) => $v !== '' && $v !== null);
    unset($params['page']);
    return '<a href="?' . http_build_query($params) . '">' . htmlspecialchars($text) . $arrow . '</a>';
}
$baseParams = ['search' => $search, 'quick' => $quick];
$quickLink = static fn($k) => '?' . http_build_query(array_filter(['quick' => $k, 'search' => $search]));
$chips = ['ativos' => 'Em andamento', 'retorno' => 'Retorno atrasado ou hoje'] + array_map(static fn($c) => $c[0], LEAD_ESTAGIOS)
    + ['perdidos' => 'Perdidos', 'convertidos' => 'Viraram cliente'];
$chipCount = static fn($k) => $counts[['perdidos' => 'perdido', 'convertidos' => 'convertido'][$k] ?? $k] ?? 0;

$pageTitle = 'Leads';
require_once 'head.php';
?>
    <style>
        body { font-size: 0.95rem; }
        .view-toggle { display: inline-flex; border: 1px solid var(--border); border-radius: 8px; overflow: hidden; }
        .view-toggle a { padding: 6px 12px; font-size: 0.85rem; color: var(--neutral); text-decoration: none; background: var(--surface); border-right: 1px solid var(--border); }
        .view-toggle a:last-child { border-right: none; }
        .view-toggle a.active { background: var(--info); color: #fff; }
        .filter-bar { flex-wrap: wrap; }
        .lead-pill { display: inline-flex; align-items: center; gap: 3px; padding: 1px 7px; border-radius: 6px; font-size: 0.72rem; font-weight: 600; background: #eef0f3; color: #4a5560; white-space: nowrap; }
        .lead-pill.p-danger { background: var(--danger-soft); color: var(--danger); }
        .lead-pill.p-warn { background: var(--warn-soft); color: var(--warn); }
        .lead-pill.p-empr { background: var(--profit-soft); color: #146c43; }
        .lead-pill.p-antecip { background: #efe8fa; color: #6f42c1; }
        .motivo-perda { font-size: 0.78rem; color: var(--danger); margin-top: 3px; }
        .passo { font-size: .76rem; color: var(--neutral); margin-top: 2px; }
        .lead-table .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        @media (max-width: 767.98px) {
            .lead-table thead { display: none; }
            .lead-table, .lead-table tbody, .lead-table tr, .lead-table td { display: block; width: 100%; }
            .lead-table > tbody > tr { border-bottom: 1px solid var(--border); padding: 10px 12px; }
            .lead-table > tbody > tr > td { border: 0 !important; padding: 3px 0 !important; display: flex; justify-content: space-between; gap: 12px; text-align: right; }
            .lead-table > tbody > tr > td::before { content: attr(data-label); font-size: .74rem; font-weight: 600; color: var(--neutral); text-align: left; flex-shrink: 0; }
            .lead-table > tbody > tr > td.td-lead { display: block; text-align: left; }
            .lead-table > tbody > tr > td.td-lead::before, .lead-table > tbody > tr > td.td-acoes::before { content: none; }
            .lead-table .row-actions { justify-content: flex-start; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">
        <div class="page-toolbar">
            <div>
                <h1><i class="bi bi-funnel-fill text-info"></i> Leads <span class="id-pill"><?php echo $counts['total']; ?> no total</span></h1>
                <div class="text-muted small mt-1">Prospecção: de quem chega até virar cliente.</div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="view-toggle">
                    <a href="listar_leads.php" class="active"><i class="bi bi-list-ul"></i> Lista</a>
                    <a href="kanban_leads.php"><i class="bi bi-kanban"></i> Esteira</a>
                    <a href="relatorio_leads.php"><i class="bi bi-funnel"></i> Funil</a>
                </div>
                <form method="GET" action="listar_leads.php" class="d-flex gap-2 flex-grow-1">
                    <input type="hidden" name="quick" value="<?php echo $e($quick); ?>">
                    <div class="input-group input-group-sm" style="max-width: 300px;">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" name="search" aria-label="Buscar" placeholder="Nome, empresa, telefone, CPF/CNPJ" value="<?php echo $e($search); ?>">
                    </div>
                </form>
                <a href="form_lead.php" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i> Novo lead</a>
            </div>
        </div>

        <?php if (($_GET['status'] ?? '') !== '' && trim($_GET['msg'] ?? '') !== ''): ?>
            <div class="alert alert-<?php echo $_GET['status'] === 'success' ? 'success' : 'danger'; ?> py-2"><?php echo $e($_GET['msg']); ?></div>
        <?php endif; ?>

        <div class="filter-bar">
            <?php foreach ($chips as $k => $rotulo): ?>
                <a href="<?php echo $quickLink($k); ?>" class="filter-chip<?php echo $quick === $k ? ' is-active" aria-current="page' : ''; ?>">
                    <?php echo $e($rotulo); ?> <span class="ms-1 opacity-75">(<?php echo $chipCount($k); ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if (empty($leads)): ?>
            <?php echo ui_empty_state('bi-funnel', 'Nenhum lead encontrado',
                $search !== '' ? 'Não encontramos leads para "' . $search . '".' : 'Cadastre um lead ou troque o filtro.',
                ['label' => 'Novo lead', 'href' => 'form_lead.php', 'icon' => 'bi-plus-lg']); ?>
        <?php else: ?>
            <div class="data-table-wrap">
                <div class="data-table-head">
                    <h3><?php echo $total_results; ?> lead<?php echo $total_results === 1 ? '' : 's'; ?></h3>
                    <div class="meta">Página <?php echo $page; ?> de <?php echo $total_pages; ?></div>
                </div>
                <table class="data-table lead-table">
                    <thead>
                        <tr>
                            <th><?php echo getSortLink('nome', 'Lead', $sort, $dir, $baseParams); ?></th>
                            <th>WhatsApp</th>
                            <th class="text-end"><?php echo getSortLink('valor', 'Procura', $sort, $dir, $baseParams); ?></th>
                            <th>Canal</th>
                            <th><?php echo getSortLink('estagio', 'Etapa', $sort, $dir, $baseParams); ?></th>
                            <th><?php echo getSortLink('proximo_contato', 'Próximo contato', $sort, $dir, $baseParams); ?></th>
                            <th class="text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leads as $lead):
                            $titulo = lead_titulo($lead);
                            $ret = lead_retorno($lead['proximo_contato'], $hoje);
                            $ativo = isset(LEAD_ESTAGIOS[$lead['estagio']]); ?>
                            <tr>
                                <td class="td-lead">
                                    <div class="client-cell">
                                        <div class="avatar b<?php echo 1 + ((int)$lead['id'] % 4); ?>"><?php echo $e(iniciais($titulo)); ?></div>
                                        <div class="text">
                                            <div class="name"><a href="form_lead.php?id=<?php echo (int)$lead['id']; ?>" class="text-reset text-decoration-none"><?php echo $e($titulo); ?></a></div>
                                            <div class="doc">
                                                <i class="bi <?php echo lead_eh_pf($lead) ? 'bi-person' : 'bi-building'; ?>"></i>
                                                <?php echo $e(lead_subtitulo($lead) ?: (lead_eh_pf($lead) ? 'Pessoa física' : 'Empresa')); ?>
                                                <?php if ($lead['responsavel_email']): ?> · <?php echo $e($lead['responsavel_email']); ?><?php endif; ?>
                                            </div>
                                            <?php if ($lead['estagio'] === 'perdido' && !empty($lead['motivo_perda'])): ?>
                                                <div class="motivo-perda"><i class="bi bi-x-circle"></i> <?php echo $e($lead['motivo_perda']); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="WhatsApp">
                                    <?php if (!empty($lead['telefone'])): ?>
                                        <a href="<?php echo $e(link_whatsapp($lead['telefone'])); ?>" target="_blank" rel="noopener" class="text-decoration-none small text-nowrap"><i class="bi bi-whatsapp text-success"></i> <?php echo $e(telefone_formatado($lead['telefone'])); ?></a>
                                    <?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                                </td>
                                <td data-label="Procura" class="text-end">
                                    <?php if ($lead['tipo_operacao']): ?><span class="lead-pill <?php echo $lead['tipo_operacao'] === 'emprestimo' ? 'p-empr' : 'p-antecip'; ?>"><?php echo LEAD_TIPOS_OPERACAO[$lead['tipo_operacao']]; ?></span><?php endif; ?>
                                    <?php if ($lead['valor_pretendido']): ?><div class="num small fw-semibold">R$ <?php echo number_format((float)$lead['valor_pretendido'], 2, ',', '.'); ?></div><?php endif; ?>
                                    <?php if (!$lead['tipo_operacao'] && !$lead['valor_pretendido']): ?><span class="text-muted small">—</span><?php endif; ?>
                                </td>
                                <td data-label="Canal" class="small"><?php echo $e(lead_canal_rotulo($lead['canal']) ?? '—'); ?></td>
                                <td data-label="Etapa">
                                    <?php echo estagioBadge($lead['estagio']); ?>
                                    <?php if ($lead['visita_realizada_em'] || $lead['data_visita_agendada']): ?>
                                        <div class="passo"><i class="bi bi-geo-alt"></i> <?php echo $lead['visita_realizada_em'] ? 'visitou ' . date('d/m', strtotime($lead['visita_realizada_em'])) : 'visita ' . date('d/m H\hi', strtotime($lead['data_visita_agendada'])); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Próximo contato">
                                    <?php if ($ret && $ativo): ?>
                                        <div>
                                            <?php if ($ret['situacao'] === 'atrasado'): ?><span class="lead-pill p-danger">atrasado <?php echo $ret['dias']; ?>d</span>
                                            <?php elseif ($ret['situacao'] === 'hoje'): ?><span class="lead-pill p-warn">hoje</span>
                                            <?php else: ?><span class="small num"><?php echo date('d/m/Y', strtotime($lead['proximo_contato'])); ?></span><?php endif; ?>
                                            <?php if ($lead['proximo_passo']): ?><div class="passo"><?php echo $e($lead['proximo_passo']); ?></div><?php endif; ?>
                                        </div>
                                    <?php else: ?><span class="text-muted small"><?php echo $ativo ? 'sem data' : '—'; ?></span><?php endif; ?>
                                </td>
                                <td class="text-center td-acoes">
                                    <div class="row-actions">
                                        <a href="form_lead.php?id=<?php echo (int)$lead['id']; ?>" class="btn-ico" title="Editar" aria-label="Editar"><i class="bi bi-pencil-square"></i></a>
                                        <?php if ($lead['estagio'] === 'aprovado' && empty($lead['cliente_id'])): ?>
                                            <form method="POST" action="converter_lead.php" class="d-inline-flex m-0"><?php echo $csrfCampo; ?><input type="hidden" name="id" value="<?php echo (int)$lead['id']; ?>">
                                                <button type="submit" class="btn-ico success" title="Virar cliente" aria-label="Virar cliente" data-confirm="Criar o cadastro de cliente a partir deste lead?" data-confirm-title="Virar cliente"><i class="bi bi-person-check-fill"></i></button></form>
                                        <?php elseif (!empty($lead['cliente_id'])): ?>
                                            <a href="visualizar_cliente.php?id=<?php echo (int)$lead['cliente_id']; ?>" class="btn-ico success" title="Ver cliente" aria-label="Ver cliente"><i class="bi bi-person-vcard"></i></a>
                                        <?php endif; ?>
                                        <?php if ($ativo): ?>
                                            <button type="button" class="btn-ico danger btn-arquivar" data-id="<?php echo (int)$lead['id']; ?>" data-titulo="<?php echo $e($titulo); ?>" title="Marcar como perdido" aria-label="Marcar como perdido"><i class="bi bi-x-circle"></i></button>
                                        <?php endif; ?>
                                        <form method="POST" action="excluir_lead.php" class="d-inline-flex m-0"><?php echo $csrfCampo; ?><input type="hidden" name="id" value="<?php echo (int)$lead['id']; ?>">
                                            <button type="submit" class="btn-ico danger" title="Excluir definitivamente" aria-label="Excluir definitivamente" data-confirm="Tem certeza? Esta ação não pode ser desfeita."><i class="bi bi-trash3-fill"></i></button></form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php
                $pgUrl = static fn($p) => '?' . http_build_query(array_filter(['search' => $search, 'sort' => $sort, 'dir' => $dir, 'quick' => $quick, 'page' => $p]));
                ?>
                <div class="pagination-bar">
                    <div class="info">Mostrando <strong><?php echo $offset + 1; ?>–<?php echo min($offset + count($leads), $total_results); ?></strong> de <strong><?php echo $total_results; ?></strong></div>
                    <?php if ($total_pages > 1): ?>
                    <ul class="pagination flex-wrap">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo $pgUrl(max(1, $page - 1)); ?>" aria-label="Anterior">«</a></li>
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>"><a class="page-link" href="<?php echo $pgUrl($i); ?>"><?php echo $i; ?></a></li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo $pgUrl(min($total_pages, $page + 1)); ?>" aria-label="Próxima">»</a></li>
                    </ul>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php require 'modal_perda_lead.php'; ?>
</body>
</html>
