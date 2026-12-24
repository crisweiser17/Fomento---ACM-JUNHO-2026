<?php require_once 'auth_check.php'; ?>
<?php
require_once 'db_connection.php';
require_once 'funcoes_compensacao.php';
require_once 'funcoes_calculo_central.php';
require_once 'functions.php';
require_once 'recebiveis_dados.php';
require_once 'cobranca_botoes.php'; // botao_whatsapp
require_once 'pix_cobranca.php'; // pix_status_cobravel

// Recebíveis = o livro das parcelas: o que falta entrar, o que já entrou e o que virou perda.
// Quem cobrar hoje fica na Cobrança; aqui é achar a parcela, ver a situação e dar baixa.
$f = recebiveis_filtros($_GET);
$hoje = date('Y-m-d');
$fromSql = "FROM recebiveis r
            LEFT JOIN operacoes o ON r.operacao_id = o.id
            LEFT JOIN clientes s ON o.cedente_id = s.id
            LEFT JOIN clientes sac ON r.sacado_id = sac.id
            LEFT JOIN usuarios u ON u.id = r.baixa_usuario_id";
[$whereSql, $params] = recebiveis_where($f);
[$whereSemAba, $paramsSemAba] = recebiveis_where($f, false);

$abas = ['receber' => 0, 'atrasadas' => 0, 'recebidos' => 0, 'perdas' => 0, 'todos' => 0];
$resumo = recebiveis_resumo([], $hoje);
$recebiveis = [];
$total_results = 0;
$erro = '';
try {
    // Contagem de cada aba (respeita busca, tipo e período; ignora a aba atual)
    $stmt = $pdo->prepare("SELECT
            SUM(" . RECEBIVEIS_ABAS['receber'] . ") AS receber,
            SUM(" . RECEBIVEIS_ABAS['receber'] . " AND r.data_vencimento < CURDATE()) AS atrasadas,
            SUM(" . RECEBIVEIS_ABAS['recebidos'] . ") AS recebidos,
            SUM(" . RECEBIVEIS_ABAS['perdas'] . ") AS perdas,
            COUNT(*) AS todos
        $fromSql $whereSemAba");
    $stmt->execute($paramsSemAba);
    $abas = array_map('intval', $stmt->fetch(PDO::FETCH_ASSOC) ?: []) + $abas;

    // Totais da aba inteira (não só da página), com juros de hoje nas atrasadas
    $stmt = $pdo->prepare("SELECT r.status, r.data_vencimento, r.valor_original, r.valor_pago_parcial, r.valor_recebido, r.sacado_id $fromSql $whereSql");
    $stmt->execute($params);
    $linhasAba = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($linhasAba as &$l) {
        $atrasada = recebiveis_aberto($l['status']) && $l['data_vencimento'] < $hoje;
        // aberta/perdida conta o saldo (pagamento parcial já entrou); recebida soma valor_recebido
        $l['valor_original'] = $l['status'] === 'Perdido' ? (float) $l['valor_original'] - (float) $l['valor_pago_parcial'] : recebiveis_saldo($l);
        $l['valor_atual'] = $atrasada ? calcularValorCorrigido($l['valor_original'], $l['data_vencimento'])['valor_corrigido'] : $l['valor_original'];
    }
    unset($l);
    $resumo = recebiveis_resumo($linhasAba, $hoje);
    $porDevedor = recebiveis_por_devedor($linhasAba);
    $total_results = count($linhasAba);

    $total_pages = max(1, (int) ceil($total_results / $f['per_page']));
    $page = min($f['page'], $total_pages);
    $offset = ($page - 1) * $f['per_page'];

    $stmt = $pdo->prepare("SELECT r.*, o.tipo_operacao, o.tipo_pagamento, u.email AS baixa_usuario,
                COALESCE(s.empresa, s.nome) AS cedente_nome,
                COALESCE(sac.empresa, sac.nome) AS sacado_nome,
                COALESCE(NULLIF(sac.whatsapp, ''), sac.telefone) AS telefone_cobranca
            $fromSql $whereSql
            ORDER BY " . recebiveis_ordem_sql($f) . "
            LIMIT {$f['per_page']} OFFSET {$offset}");
    $stmt->execute($params);
    $recebiveis = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // "parcela 2/5": posição de cada parcela dentro da sua operação, numa consulta só
    $parcelas = [];
    $ops = array_values(array_unique(array_map('intval', array_column($recebiveis, 'operacao_id'))));
    if ($ops) {
        $stmt = $pdo->prepare('SELECT id, operacao_id, data_vencimento FROM recebiveis WHERE operacao_id IN (' . implode(',', array_fill(0, count($ops), '?')) . ')');
        $stmt->execute($ops);
        $parcelas = recebiveis_parcelas($stmt->fetchAll(PDO::FETCH_ASSOC));
    }
    foreach ($recebiveis as &$r) {
        $info = verificarStatusRecebivel($r['id'], $pdo);
        $r['status_real'] = $info['status'];
        $r['saldo_disponivel'] = $info['saldo_disponivel'];
        $r['percentual_compensado'] = $info['percentual_compensado'];
        $r['parcela'] = $parcelas[$r['id']] ?? '';
    }
    unset($r);
} catch (PDOException $e) {
    error_log('listar_recebiveis: ' . $e->getMessage());
    $erro = 'Não foi possível carregar os recebíveis. Tente de novo; se continuar, avise o suporte.';
    $total_pages = 1;
    $page = 1;
    $offset = 0;
}

// --- Helpers de tela ---
function brl($v) { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }
function dataBr($v) { return $v ? date('d/m/Y', strtotime($v)) : '—'; }
function diaMes($v) { return $v ? date('d/m', strtotime($v)) : ''; }
function mesAno(string $ym): string { return ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'][(int) substr($ym, 5, 2)] . '/' . substr($ym, 2, 2); }
function parcelasTxt($n) { return $n === 1 ? '1 parcela' : $n . ' parcelas'; }

/** URL da tela trocando só o que mudou (zera a página ao trocar filtro). */
function urlRec(array $f, array $troca = []): string
{
    $q = array_merge($f, ['page' => 1], $troca);
    $padrao = recebiveis_filtros(['aba' => $q['aba']]);
    // o prazo padrão depende de busca/cliente/período (com eles, "Todas")
    $padrao['prazo'] = recebiveis_filtros(array_intersect_key($q, array_flip(['aba', 'cliente_id', 'search', 'data_inicio', 'data_fim', 'mes_op'])))['prazo'];
    $q = array_filter($q, static fn($v, $k) => $v !== '' && ($k === 'aba' || ($padrao[$k] ?? null) !== $v), ARRAY_FILTER_USE_BOTH);
    return 'listar_recebiveis.php' . ($q ? '?' . http_build_query($q) : '');
}

function linkOrdem(array $f, string $col, string $rotulo): string
{
    $ativa = $f['sort'] === $col;
    $dir = $ativa && $f['dir'] === 'asc' ? 'desc' : 'asc';
    $seta = $ativa ? ($f['dir'] === 'asc' ? ' <i class="bi bi-arrow-up"></i>' : ' <i class="bi bi-arrow-down"></i>') : '';
    return '<a class="ord' . ($ativa ? ' ativa' : '') . '" href="' . htmlspecialchars(urlRec($f, ['sort' => $col, 'dir' => $dir])) . '">' . $rotulo . $seta . '</a>';
}

/** Aba Recebidos: o dia em que entrou na frente, vencimento e quem deu baixa embaixo. */
function recebidoHtml(array $r): string
{
    $baixa = recebiveis_baixa_texto($r);
    return '<div>' . dataBr($r['data_recebimento']) . '</div><span class="rel">venc. ' . dataBr($r['data_vencimento']) . '</span>'
        . ($baixa !== '' ? '<span class="rel quem">' . htmlspecialchars($baixa) . '</span>' : '');
}

function prazoHtml(array $r, string $hoje): string
{
    $st = $r['status_real'];
    $baixa = recebiveis_baixa_texto($r);
    $baixa = $baixa !== '' ? '<span class="rel quem">' . htmlspecialchars($baixa) . '</span>' : '';
    if ($st === 'Recebido') return '<span class="rel ok"><i class="bi bi-check-circle"></i> pago ' . diaMes($r['data_recebimento']) . '</span>' . $baixa;
    if ($st === 'Perdido') return '<span class="rel bad"><i class="bi bi-x-octagon"></i> perda' . ($r['data_perda'] ? ' ' . diaMes($r['data_perda']) : '') . '</span>';
    if (in_array($st, ['Compensado', 'Totalmente Compensado'], true)) return '<span class="rel">compensado</span>' . $baixa;
    $d = recebiveis_dias($r['data_vencimento'], $hoje);
    if ($d < 0) return '<span class="venc-pill atraso">' . abs($d) . ' dias de atraso</span>';
    if ($d === 0) return '<span class="venc-pill soon">vence hoje</span>';
    if ($d <= 7) return '<span class="venc-pill soon">em ' . $d . ' dias</span>';
    return '<span class="rel">em ' . $d . ' dias</span>';
}

/** Valor principal + linha de contexto (face, juros, saldo). Devolve [html, valorParaReceber]. */
function valorHtml(array $r, string $hoje): array
{
    $face = (float) $r['valor_original'];
    $st = $r['status_real'];
    $pago = recebiveis_aberto($st) ? (float) ($r['valor_pago_parcial'] ?? 0) : 0.0;
    $parcial = $pago > 0 ? '<div class="v-sub">' . brl($pago) . ' pago de ' . brl($face) . '</div>' : '';
    $face = recebiveis_saldo($r);
    if (recebiveis_aberto($st) && $r['data_vencimento'] < $hoje) {
        $c = calcularValorCorrigido($face, $r['data_vencimento']);
        $tip = 'Juros ' . brl($c['valor_juros']) . ' + multa ' . brl($c['valor_multa']) . ' por ' . $c['dias_atraso'] . ' dias de atraso';
        $sub = $c['valor_corrigido'] > $face + 0.004 ? '<div class="v-sub">' . ($pago > 0 ? 'saldo ' : 'face ') . brl($face) . '</div>' : '';
        return ['<div class="v-main bad" title="' . $tip . '">' . brl($c['valor_corrigido']) . '</div>' . $sub . $parcial, $c['valor_corrigido']];
    }
    if ($parcial !== '' && $st !== 'Parcialmente Compensado') {
        return ['<div class="v-main">' . brl($face) . '</div>' . $parcial, $face];
    }
    $recebido = is_numeric($r['valor_recebido'] ?? null) ? (float) $r['valor_recebido'] : null;
    if ($st === 'Recebido' && $recebido !== null && abs($recebido - $face) > 0.01) {
        $dif = $recebido - $face;
        $sub = $dif > 0 ? '+' . brl($dif) . ' de juros' : '−' . brl(-$dif) . ' de desconto';
        return ['<div class="v-main">' . brl($recebido) . '</div><div class="v-sub ' . ($dif > 0 ? 'ok' : '') . '">' . $sub . '</div>', $face];
    }
    if ($st === 'Parcialmente Compensado') {
        return ['<div class="v-main">' . brl($r['saldo_disponivel']) . '</div><div class="v-sub">de ' . brl($face) . '</div>', (float) $r['saldo_disponivel']];
    }
    return ['<div class="v-main' . ($st === 'Perdido' ? ' muted' : '') . '">' . brl($face) . '</div>', $face];
}

// Pagamento direto é o normal e não aparece; os outros mudam quem recebe o dinheiro
const TIPOS_PAGAMENTO = [
    'escrow'   => ['Escrow', 'O devedor paga numa conta vinculada'],
    'indireto' => ['Indireto', 'O devedor paga o cedente, que repassa'],
];

function etiquetaHtml(array $r): string
{
    $pag = TIPOS_PAGAMENTO[strtolower((string) ($r['tipo_pagamento'] ?? ''))] ?? null;
    return etiquetaStatusHtml($r) . ($pag ? ' <span class="status-pill s-neutro" title="' . $pag[1] . '">' . $pag[0] . '</span>' : '');
}

function etiquetaStatusHtml(array $r): string
{
    if ($r['status_real'] === 'Problema') return ' <span class="status-pill s-problema">Problema</span>';
    if ($r['status_real'] === 'Parcialmente Compensado') return ' <span class="status-pill s-neutro">' . (int) $r['percentual_compensado'] . '% compensado</span>';
    return '';
}

/** WhatsApp (cobrança com Pix) + botão "Recebido" (para o que está aberto) + menu ⋯ com o resto. */
function acoesHtml(array $r, float $valorReceber, string $hoje): string
{
    $id = (int) $r['id'];
    $st = $r['status_real'];
    $aberto = recebiveis_aberto($st);
    $receber = 'class="dropdown-item update-status-btn" data-id="' . $id . '" data-status="Recebido" data-valor-original="' . recebiveis_saldo($r) . '" data-valor-corrigido="' . $valorReceber . '"';
    $itens = [];
    if ($st === 'Em Aberto' || $st === 'Parcialmente Compensado') {
        $itens[] = '<button type="button" class="dropdown-item update-status-btn" data-id="' . $id . '" data-status="Problema"><i class="bi bi-exclamation-triangle"></i> Marcar com problema</button>';
    }
    if ($st === 'Problema') {
        $itens[] = '<button type="button" class="dropdown-item update-status-btn" data-id="' . $id . '" data-status="Em Aberto"><i class="bi bi-arrow-counterclockwise"></i> Tirar o problema</button>';
    }
    if ($aberto && $r['data_vencimento'] < $hoje) {
        $desc = 'Parcela #' . $id . ' · ' . ($r['sacado_nome'] ?? '') . ' · ' . brl(recebiveis_saldo($r)) . ' · venc. ' . dataBr($r['data_vencimento']);
        $itens[] = '<button type="button" class="dropdown-item text-danger" data-perda-recebivel="' . $id . '" data-perda-descricao="' . htmlspecialchars($desc) . '"><i class="bi bi-x-octagon"></i> Marcar como perda</button>';
    }
    if ($st === 'Recebido') {
        $itens[] = '<button type="button" class="dropdown-item update-status-btn" data-id="' . $id . '" data-status="Recebido" data-editar="1" data-valor-original="' . (float) $r['valor_original']
            . '" data-valor-corrigido="' . (float) ($r['valor_recebido'] ?? $r['valor_original']) . '" data-data-recebimento="' . htmlspecialchars(substr((string) $r['data_recebimento'], 0, 10)) . '"><i class="bi bi-pencil"></i> Editar recebimento (data e valor)</button>';
        $itens[] = '<button type="button" class="dropdown-item update-status-btn" data-id="' . $id . '" data-status="Em Aberto"><i class="bi bi-arrow-counterclockwise"></i> Desfazer recebimento</button>';
    }
    if ($st === 'Perdido') {
        $itens[] = '<button type="button" ' . $receber . '><i class="bi bi-check-lg"></i> Recebeu (recuperou a perda)</button>';
        $itens[] = '<button type="button" class="dropdown-item" data-estornar-perda="' . $id . '" data-confirm="Desfazer a perda? A parcela volta para Em aberto e para a inadimplência." data-confirm-title="Desfazer perda"><i class="bi bi-arrow-counterclockwise"></i> Desfazer perda</button>';
    }
    $itens[] = ($itens ? '<div class="dropdown-divider"></div>' : '') . '<a class="dropdown-item" href="detalhes_operacao.php?id=' . (int) $r['operacao_id'] . '"><i class="bi bi-box-arrow-up-right"></i> Ver operação ' . (int) $r['operacao_id'] . '</a>';

    $zap = pix_status_cobravel((string) $r['status']) ? botao_whatsapp('recebivel_id', $id, $r['telefone_cobranca'] ?? null, '', (int) $r['sacado_id']) : '';
    $btn = $aberto ? '<button type="button" ' . str_replace('dropdown-item', 'btn btn-sm btn-outline-success btn-receber', $receber) . '><i class="bi bi-check-lg"></i> Recebido</button>' : '';
    return $zap . $btn . '<div class="dropdown"><button type="button" class="btn btn-sm btn-light btn-mais" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da parcela ' . $id . '"><i class="bi bi-three-dots"></i></button>'
        . '<div class="dropdown-menu dropdown-menu-end">' . implode('', $itens) . '</div></div>';
}

$ABAS_TELA = [
    'receber'   => ['bi-hourglass-split', 'A receber'],
    'recebidos' => ['bi-check-circle', 'Recebidos'],
    'perdas'    => ['bi-x-octagon', 'Perdas'],
    'todos'     => ['bi-list-ul', 'Todos'],
];
$FAIXAS = ['atrasadas' => ['Atrasadas', 'bad'], 'hoje' => ['Vence hoje', 'warn'], 'semana' => ['Próximos 7 dias', 'warn'], 'depois' => ['Depois', '']];
$PRAZOS = ['foco' => 'Atrasadas e próximos 7 dias', 'atrasadas' => 'Atrasadas', 'hoje' => 'Vence hoje', 'semana' => 'Próximos 7 dias', 'a_vencer' => 'Todas a vencer', 'todos' => 'Todas'];
// Faixas só fazem sentido na ordem de vencimento crescente
$comFaixas = $f['aba'] === 'receber' && $f['sort'] === 'data_vencimento' && $f['dir'] === 'asc';
// Ordem por devedor = agrupado por cliente, com subtotal da lista inteira
$comClientes = $f['sort'] === 'sacado_nome';
$exportQuery = http_build_query(array_diff_key($f, ['page' => 1, 'per_page' => 1, 'sort' => 1, 'dir' => 1]));
// Campo "Cliente" dos filtros: só quem tem parcela (como devedor ou cedente).
$clientesFiltro = [];
try {
    $clientesFiltro = $pdo->query(
        "SELECT c.id, COALESCE(NULLIF(c.empresa, ''), c.nome) AS nome, c.documento_principal
           FROM clientes c
          WHERE EXISTS (SELECT 1 FROM recebiveis r JOIN operacoes o ON o.id = r.operacao_id
                         WHERE r.sacado_id = c.id OR o.cedente_id = c.id)
          ORDER BY nome"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('listar_recebiveis.php clientes: ' . $e->getMessage());
}
$clienteFiltroNome = $f['cliente_id'] > 0
    ? (string) (array_column($clientesFiltro, 'nome', 'id')[$f['cliente_id']] ?? 'Cliente #' . $f['cliente_id'])
    : '';
$recorta = $f['cliente_id'] > 0 || $f['tipo'] !== '' || $f['search'] !== '' || $f['data_inicio'] !== '' || $f['data_fim'] !== '' || $f['mes_op'] !== '' || $f['situacao'] !== '';
$temFiltro = $recorta || $f['prazo'] !== recebiveis_filtros(['aba' => $f['aba']])['prazo'];
// Total é da aba inteira só sem recorte (o padrão de "A receber" já recorta: atrasadas + 7 dias)
$ondeTotal = $f['aba'] !== 'todos' && $f['prazo'] === 'todos' && !$recorta ? 'nesta aba' : 'nesta lista';

$pageTitle = 'Recebíveis';
require_once 'head.php';
?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/css/tom-select.bootstrap5.min.css">
<?php
?>
    <style>
        .filtro-cliente, .filtro-linha .ts-wrapper { width: 100%; max-width: 380px; }
        /* Faixa de totais da aba: escopo dito no rótulo */
        .rec-totais { display: flex; flex-wrap: wrap; gap: 10px 40px; padding: 12px 16px; background: var(--app-surface-2); border-bottom: 1px solid var(--app-border); }
        .rec-total { display: flex; flex-direction: column; line-height: 1.25; }
        .rec-total .tl { font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--app-neutral); }
        .rec-total .tv { font-size: 1.15rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .rec-total .tm { font-size: .76rem; color: var(--app-neutral); }
        .rec-total.bad .tl, .rec-total.bad .tv { color: var(--app-danger); }
        .rec-total.ok .tl { color: var(--app-profit); }

        /* Lista: vencimento | devedor e operação | valor | ações */
        .rec-table { width: 100%; border-collapse: collapse; }
        .rec-table th { font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--app-neutral); padding: 9px 12px; border-bottom: 1px solid var(--app-border); white-space: nowrap; }
        .rec-table th .ord { color: inherit; text-decoration: none; }
        .rec-table th .ord.ativa, .rec-table th .ord:hover { color: var(--app-info); }
        .rec-table td { padding: 10px 12px; border-bottom: 1px solid var(--app-border); vertical-align: middle; }
        .rec-table tbody tr:not(.faixa):hover td { background: #fafbfd; }
        .rec-table .c-ck { width: 36px; }
        .rec-table .c-venc { width: 140px; white-space: nowrap; }
        .rec-table .c-valor { text-align: right; width: 1%; white-space: nowrap; }
        .rec-table .c-acoes { width: 1%; white-space: nowrap; }
        .acoes-wrap { display: flex; gap: 6px; justify-content: flex-end; align-items: center; }
        .rec-nome { font-weight: 600; overflow-wrap: anywhere; }
        .rec-nome .status-pill { font-size: .68rem; padding: 1px 8px; vertical-align: 1px; margin-left: 4px; }
        .rec-sub { font-size: .78rem; color: var(--app-neutral); overflow-wrap: anywhere; }
        .rec-sub a { text-decoration: none; font-weight: 600; }
        .rec-sub a:hover { text-decoration: underline; }
        .v-main { font-weight: 700; font-variant-numeric: tabular-nums; }
        .v-main.bad { color: var(--app-danger); }
        .v-main.muted { color: var(--app-neutral); text-decoration: line-through; }
        .v-sub { font-size: .76rem; color: var(--app-neutral); font-variant-numeric: tabular-nums; }
        .v-sub.ok { color: var(--app-profit); }
        .rel { font-size: .78rem; color: var(--app-neutral); white-space: nowrap; }
        .rel.ok { color: var(--app-profit); }
        .rel.bad { color: var(--app-danger); }
        .rel.quem { display: block; white-space: normal; overflow-wrap: anywhere; }
        .venc-pill { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: .72rem; font-weight: 700; white-space: nowrap; }
        .venc-pill.atraso { background: var(--app-danger-soft); color: var(--app-danger); }
        .venc-pill.soon { background: var(--app-warn-soft); color: var(--app-warn); }
        .btn-receber { font-weight: 600; }
        .btn-mais { color: var(--app-neutral); border: 1px solid var(--app-border); }
        .dropdown-item i { width: 1.2em; display: inline-block; }

        /* Cabeçalho de faixa: subtotal alinhado na coluna Valor */
        .faixa td { padding: 16px 12px 6px; background: #fff; border-bottom: 1px solid var(--app-border); }
        .faixa .ft { font-size: .72rem; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: var(--app-ink); }
        .faixa .ft.bad { color: var(--app-danger); }
        .faixa .ft.warn { color: var(--app-warn); }
        .faixa a.ft { text-decoration: none; }
        .faixa a.ft:hover { text-decoration: underline; }
        .faixa .fq { white-space: nowrap; }
        .faixa .fq { font-size: .76rem; color: var(--app-neutral); margin-left: 8px; }
        .faixa .c-valor { font-size: .82rem; font-weight: 700; color: var(--app-neutral); font-variant-numeric: tabular-nums; }

        .rec-bulk-bar { display: flex; align-items: center; gap: 10px; padding: 10px 16px; background: var(--app-info-soft); border-bottom: 1px solid var(--app-border); flex-wrap: wrap; }
        .busca-linha { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .busca-linha .form-control[type=search] { flex: 1 1 240px; min-width: 0; }
        .busca-linha .periodo { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; font-size: .82rem; color: var(--app-neutral); }
        .busca-linha .periodo .form-control { width: 150px; }
        .pasta-aba .s b { font-weight: 700; color: var(--app-danger); }

        @media (max-width: 767.98px) {
            .pasta-aba .s .x { display: none; }
            .pasta-aba .t { white-space: nowrap; }
            .pasta-aba { padding: 8px 6px; }
            .busca-linha .periodo { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 6px 8px; width: 100%; }
            .busca-linha .periodo .form-control { width: 100%; }
            /* Tabela vira cartão: nome em cima, vencimento × valor, ações embaixo */
            .rec-table thead { display: none; }
            .rec-table, .rec-table tbody, .rec-table tr, .rec-table td { display: block; width: 100%; }
            .rec-table tbody tr:not(.faixa) { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 4px 10px; padding: 12px; border-bottom: 1px solid var(--app-border); }
            .rec-table tbody tr:not(.faixa) td { border: 0; padding: 0; width: auto; }
            .rec-table td.c-ck { grid-row: 1 / span 3; }
            .rec-table td.c-quem { grid-column: 2 / 4; grid-row: 1; }
            .rec-table td.c-venc { grid-column: 2; grid-row: 2; }
            .rec-table td.c-valor { grid-column: 3; grid-row: 2; }
            .rec-table td.c-acoes { grid-column: 2 / 4; grid-row: 3; }
            .faixa { display: flex !important; justify-content: space-between; align-items: baseline; padding: 14px 12px 6px; border-bottom: 1px solid var(--app-border); }
            .faixa td { padding: 0; border: 0; width: auto !important; }
            .faixa td:empty { display: none; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">

        <div class="page-toolbar">
            <div>
                <h1><i class="bi bi-list-check text-primary"></i> Recebíveis</h1>
                <div class="text-muted small mt-1">Todas as parcelas: o que falta entrar, o que já entrou e o que virou perda.</div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="exportar_csv.php?<?php echo htmlspecialchars($exportQuery); ?>" class="btn btn-outline-secondary btn-sm" title="Esta lista em planilha">
                    <i class="bi bi-file-earmark-spreadsheet"></i> Planilha (.csv)
                </a>
            </div>
        </div>

        <?php if ($erro): ?><div class="alert alert-danger"><?php echo htmlspecialchars($erro); ?></div><?php endif; ?>
        <div id="status-feedback"></div>

        <nav class="pasta-abas" aria-label="Situação das parcelas">
            <?php foreach ($ABAS_TELA as $k => [$icone, $titulo]): ?>
                <a class="pasta-aba <?php echo $f['aba'] === $k ? 'ativa' : ''; ?>" href="<?php echo htmlspecialchars(urlRec($f, ['aba' => $k, 'prazo' => '', 'situacao' => '', 'sort' => '', 'dir' => ''])); ?>" <?php echo $f['aba'] === $k ? 'aria-current="page"' : ''; ?>>
                    <i class="bi <?php echo $icone; ?>"></i>
                    <div>
                        <div class="t"><?php echo $titulo; ?></div>
                        <div class="s"><?php echo parcelasTxt($abas[$k]); ?><?php if ($k === 'receber' && $abas['atrasadas']): ?><span class="x"> · <b><?php echo $abas['atrasadas']; ?> atrasadas</b></span><?php endif; ?></div>
                    </div>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="pasta-painel">
            <div class="painel-filtros">
                <?php if ($f['mes_op'] !== ''): ?>
                    <div class="filtro-linha">
                        <span class="rot">Empréstimos</span>
                        <div class="opcoes">
                            <a class="filter-chip is-active" href="<?php echo htmlspecialchars(urlRec($f, ['mes_op' => ''])); ?>" title="Tirar o filtro do mês">
                                feitos em <?php echo mesAno($f['mes_op']); ?> <i class="bi bi-x-lg"></i>
                            </a>
                            <a class="btn btn-link btn-sm" href="relatorio_safras.php"><i class="bi bi-calendar3-range"></i> Voltar às safras</a>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ($f['aba'] === 'receber'): ?>
                    <div class="filtro-linha">
                        <span class="rot">Prazo</span>
                        <div class="opcoes">
                            <?php foreach ($PRAZOS as $k => $rot): ?>
                                <a class="filter-chip <?php echo $f['prazo'] === $k && $f['situacao'] === '' ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(urlRec($f, ['prazo' => $k, 'situacao' => ''])); ?>"><?php echo $rot; ?></a>
                            <?php endforeach; ?>
                            <a class="filter-chip <?php echo $f['situacao'] === 'problema' ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(urlRec($f, ['prazo' => 'todos', 'situacao' => 'problema'])); ?>"><i class="bi bi-exclamation-triangle"></i> Com problema</a>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="filtro-linha">
                    <label class="rot" for="filtroCliente">Cliente</label>
                    <div class="opcoes">
                        <?php if ($f['cliente_id'] > 0): ?>
                            <a class="filter-chip is-active" href="<?php echo htmlspecialchars(urlRec($f, ['cliente_id' => 0])); ?>" title="Tirar o filtro de cliente">
                                <?php echo htmlspecialchars($clienteFiltroNome); ?> <i class="bi bi-x-lg"></i>
                            </a>
                            <a class="btn btn-link btn-sm" href="visualizar_cliente.php?id=<?php echo $f['cliente_id']; ?>"><i class="bi bi-person"></i> Ver ficha</a>
                        <?php else: ?>
                            <select id="filtroCliente" class="form-select form-select-sm filtro-cliente" aria-label="Filtrar por cliente">
                                <option value="">Todos os clientes</option>
                                <?php foreach ($clientesFiltro as $c): ?>
                                    <option value="<?php echo (int) $c['id']; ?>" data-doc="<?php echo htmlspecialchars((string) ($c['documento_principal'] ?? '')); ?>"><?php echo htmlspecialchars($c['nome']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="filtro-linha">
                    <span class="rot">Tipo</span>
                    <div class="opcoes">
                        <?php foreach (['' => 'Todos', 'emprestimo' => 'Empréstimo', 'antecipacao' => 'Antecipação'] as $k => $rot): ?>
                            <a class="filter-chip <?php echo $f['tipo'] === $k ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(urlRec($f, ['tipo' => $k])); ?>"><?php echo $rot; ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="filtro-linha">
                    <span class="rot">Agrupar</span>
                    <div class="opcoes">
                        <a class="filter-chip <?php echo $comClientes ? '' : 'is-active'; ?>" href="<?php echo htmlspecialchars(urlRec($f, ['sort' => '', 'dir' => ''])); ?>">Não agrupar</a>
                        <a class="filter-chip <?php echo $comClientes ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(urlRec($f, ['sort' => 'sacado_nome', 'dir' => 'asc'])); ?>"><i class="bi bi-people"></i> Por cliente</a>
                    </div>
                </div>
                <form class="filtro-linha" method="GET" action="listar_recebiveis.php">
                    <label class="rot" for="busca">Buscar</label>
                    <div class="busca-linha">
                        <?php foreach (['aba', 'prazo', 'situacao', 'tipo', 'cliente_id', 'mes_op', 'sort', 'dir', 'per_page'] as $k):
                            // prazo que veio do padrão não vai junto: a busca procura em todas
                            if ($k === 'prazo' && !isset($_GET['prazo'])) continue; ?>
                            <input type="hidden" name="<?php echo $k; ?>" value="<?php echo htmlspecialchars((string) $f[$k]); ?>">
                        <?php endforeach; ?>
                        <input type="search" class="form-control form-control-sm" id="busca" name="search" value="<?php echo htmlspecialchars($f['search']); ?>" placeholder="Devedor, cedente, nº da operação ou valor">
                        <span class="periodo">
                            <label for="data_inicio">vence de</label>
                            <input type="date" class="form-control form-control-sm" id="data_inicio" name="data_inicio" value="<?php echo htmlspecialchars($f['data_inicio']); ?>">
                            <label for="data_fim">até</label>
                            <input type="date" class="form-control form-control-sm" id="data_fim" name="data_fim" value="<?php echo htmlspecialchars($f['data_fim']); ?>">
                        </span>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Filtrar</button>
                        <?php if ($temFiltro): ?>
                            <a class="btn btn-link btn-sm text-muted" href="<?php echo htmlspecialchars(urlRec(['aba' => $f['aba']] + recebiveis_filtros(['aba' => $f['aba']]))); ?>">Limpar filtros</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="rec-totais">
                <?php if ($f['aba'] === 'receber' || $f['aba'] === 'todos'): ?>
                    <div class="rec-total">
                        <span class="tl">Falta receber <?php echo $ondeTotal; ?></span>
                        <span class="tv"><?php echo brl($resumo['falta_atual']); ?></span>
                        <span class="tm">com juros de hoje · face <?php echo brl($resumo['falta_face']); ?></span>
                    </div>
                    <div class="rec-total <?php echo $resumo['atrasado_qtd'] ? 'bad' : ''; ?>">
                        <span class="tl">Atrasado</span>
                        <span class="tv"><?php echo brl($resumo['atrasado_atual']); ?></span>
                        <span class="tm"><?php echo parcelasTxt($resumo['atrasado_qtd']); ?></span>
                    </div>
                    <div class="rec-total">
                        <span class="tl">A vencer</span>
                        <span class="tv"><?php echo brl($resumo['a_vencer']); ?></span>
                        <span class="tm"><?php echo parcelasTxt($resumo['a_vencer_qtd']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($f['aba'] === 'recebidos' || $f['aba'] === 'todos'): ?>
                    <div class="rec-total ok">
                        <span class="tl">Já recebido <?php echo $ondeTotal; ?></span>
                        <span class="tv"><?php echo brl($resumo['recebido']); ?></span>
                        <span class="tm"><?php echo parcelasTxt($resumo['recebido_qtd']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($f['aba'] === 'perdas' || ($f['aba'] === 'todos' && $resumo['perdido'] > 0)): ?>
                    <div class="rec-total bad">
                        <span class="tl">Perdido <?php echo $ondeTotal; ?></span>
                        <span class="tv"><?php echo brl($resumo['perdido']); ?></span>
                        <span class="tm">valor de face</span>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!$recebiveis && $f['prazo'] === 'foco' && !$temFiltro): ?>
                <div class="empty-state">
                    <i class="bi bi-check2-circle"></i>
                    <h4 class="mt-3 text-muted">Nada atrasado nem vencendo nos próximos 7 dias</h4>
                    <a href="<?php echo htmlspecialchars(urlRec($f, ['prazo' => 'todos'])); ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-list-ul"></i> Ver todas a receber</a>
                </div>
            <?php elseif (!$recebiveis): ?>
                <div class="empty-state">
                    <i class="bi bi-<?php echo $temFiltro ? 'search' : 'inbox'; ?>"></i>
                    <h4 class="mt-3 text-muted"><?php echo $temFiltro ? 'Nenhuma parcela com esses filtros' : 'Nenhuma parcela nesta aba'; ?></h4>
                    <?php if ($temFiltro): ?>
                        <a href="<?php echo htmlspecialchars(urlRec(['aba' => $f['aba']] + recebiveis_filtros(['aba' => $f['aba']]))); ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-x-circle"></i> Limpar filtros</a>
                    <?php else: ?>
                        <p>As parcelas aparecem aqui quando você registra operações.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div id="recBulkBar" class="rec-bulk-bar" style="display:none;">
                    <span><strong id="recBulkCount">0</strong> selecionada(s)</span>
                    <button type="button" class="btn btn-success btn-sm" id="recBulkReceber"><i class="bi bi-check-lg"></i> Marcar como recebidas</button>
                    <button type="button" class="btn btn-link btn-sm text-muted p-0 ms-1" id="recBulkClear">Limpar seleção</button>
                    <span id="recBulkProgress" class="small text-muted ms-auto"></span>
                </div>
                <table class="rec-table">
                    <thead>
                        <tr>
                            <th class="c-ck"><?php if (in_array($f['aba'], ['receber', 'todos'], true)): ?><input class="form-check-input" type="checkbox" id="recSelectAll" aria-label="Selecionar todas as parcelas em aberto desta página"><?php endif; ?></th>
                            <th class="c-venc"><?php echo $f['aba'] === 'recebidos' ? linkOrdem($f, 'data_recebimento', 'Recebido em') : linkOrdem($f, 'data_vencimento', 'Vencimento'); ?></th>
                            <th><?php echo linkOrdem($f, 'sacado_nome', 'Devedor'); ?> e <?php echo linkOrdem($f, 'operacao_id', 'operação'); ?></th>
                            <th class="c-valor"><?php echo linkOrdem($f, 'valor_original', 'Valor'); ?></th>
                            <th class="c-acoes"><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $faixaAtual = null; $clienteAtual = null; ?>
                    <?php foreach ($recebiveis as $r):
                        [$valorCel, $valorReceber] = valorHtml($r, $hoje);
                        $aberto = recebiveis_aberto($r['status_real']);
                        // Aberta: data e valor viram link para reprogramar (sem dar baixa)
                        $reprog = recebiveis_reprogramavel($r['status_real'])
                            ? fn(string $html) => recebiveis_link_reprogramar((int) $r['id'], $r['data_vencimento'], (float) $r['valor_original'], (float) $valorReceber,
                                'Parcela #' . (int) $r['id'] . ' · ' . ($r['sacado_nome'] ?? '') . ($r['parcela'] ? ' · ' . $r['parcela'] : ''), $html)
                            : fn(string $html) => $html;
                        $faixa = recebiveis_faixa($r['data_vencimento'], $hoje);
                        if ($comFaixas && $faixa !== $faixaAtual):
                            $faixaAtual = $faixa;
                            $fx = $resumo['faixas'][$faixa] ?? ['qtd' => 0, 'total' => 0]; ?>
                        <tr class="faixa">
                            <td colspan="3"><span class="ft <?php echo $FAIXAS[$faixa][1]; ?>"><?php echo $FAIXAS[$faixa][0]; ?></span><span class="fq"><?php echo parcelasTxt($fx['qtd']); ?></span></td>
                            <td class="c-valor"><?php echo brl($fx['total']); ?></td>
                            <td></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($comClientes && (int) $r['sacado_id'] !== $clienteAtual):
                            $clienteAtual = (int) $r['sacado_id'];
                            $dv = $porDevedor[$clienteAtual] ?? ['qtd' => 0, 'total' => 0]; ?>
                        <tr class="faixa">
                            <td colspan="3"><?php if ($clienteAtual): ?><a class="ft" href="visualizar_cliente.php?id=<?php echo $clienteAtual; ?>" title="Abrir a ficha do cliente"><?php echo htmlspecialchars($r['sacado_nome'] ?? '—'); ?></a><?php else: ?><span class="ft">Sem devedor</span><?php endif; ?><span class="fq"><?php echo parcelasTxt($dv['qtd']); ?></span></td>
                            <td class="c-valor"><?php echo brl($dv['total']); ?></td>
                            <td></td>
                        </tr>
                        <?php endif; ?>
                        <tr id="recebivel-row-<?php echo (int) $r['id']; ?>">
                            <td class="c-ck"><?php if ($aberto): ?><input class="form-check-input rec-select" type="checkbox" data-id="<?php echo (int) $r['id']; ?>" aria-label="Selecionar parcela <?php echo (int) $r['id']; ?>"><?php endif; ?></td>
                            <td class="c-venc"><?php if ($f['aba'] === 'recebidos'): echo recebidoHtml($r); else: ?><div><?php echo $reprog(dataBr($r['data_vencimento'])); ?></div><?php echo prazoHtml($r, $hoje); endif; ?></td>
                            <td class="c-quem">
                                <?php if (!$comClientes): // agrupado: o nome já está no título do grupo ?>
                                <div class="rec-nome"><?php echo htmlspecialchars($r['sacado_nome'] ?? '—'); ?><?php echo etiquetaHtml($r); ?></div>
                                <?php elseif (etiquetaHtml($r) !== ''): ?><div class="rec-nome"><?php echo etiquetaHtml($r); ?></div><?php endif; ?>
                                <div class="rec-sub">
                                    <a href="detalhes_operacao.php?id=<?php echo (int) $r['operacao_id']; ?>">Op. <?php echo (int) $r['operacao_id']; ?></a>
                                    <?php if ($r['parcela']): ?> · parcela <?php echo $r['parcela']; ?><?php endif; ?>
                                    · <?php echo ($r['tipo_operacao'] ?? '') === 'emprestimo' ? 'Empréstimo' : 'cedente ' . htmlspecialchars($r['cedente_nome'] ?? '—'); ?>
                                </div>
                            </td>
                            <td class="c-valor"><?php echo $reprog($valorCel); ?></td>
                            <td class="c-acoes"><div class="acoes-wrap"><?php echo acoesHtml($r, $valorReceber, $hoje); ?></div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="pagination-bar">
                    <div class="info">Mostrando <strong><?php echo $offset + 1; ?>–<?php echo $offset + count($recebiveis); ?></strong> de <strong><?php echo $total_results; ?></strong></div>
                    <?php if ($total_pages > 1): ?>
                        <ul class="pagination">
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo htmlspecialchars(urlRec($f, ['page' => $page - 1])); ?>" aria-label="Página anterior">«</a></li>
                            <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>"><a class="page-link" href="<?php echo htmlspecialchars(urlRec($f, ['page' => $i])); ?>"><?php echo $i; ?></a></li>
                            <?php endfor; ?>
                            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo htmlspecialchars(urlRec($f, ['page' => $page + 1])); ?>" aria-label="Próxima página">»</a></li>
                        </ul>
                    <?php endif; ?>
                    <div class="d-flex align-items-center gap-2">
                        <label for="per_page_bottom" class="small text-muted mb-0">Por página:</label>
                        <select id="per_page_bottom" class="form-select form-select-sm" style="width: 80px;" onchange="window.location.href=this.value">
                            <?php foreach (RECEBIVEIS_POR_PAGINA as $op): ?>
                                <option value="<?php echo htmlspecialchars(urlRec($f, ['per_page' => $op])); ?>" <?php echo $f['per_page'] === $op ? 'selected' : ''; ?>><?php echo $op; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Recebimento -->
    <div class="modal fade" id="modalRecebimento" tabindex="-1" aria-labelledby="modalRecebimentoLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="formRecebimento">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalRecebimentoLabel">Confirmar recebimento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="modal_recebivel_id">
                    <div class="mb-3">
                        <label class="form-label-strong" for="modal_valor_original">Valor da parcela em aberto</label>
                        <input type="text" class="form-control" id="modal_valor_original" readonly disabled>
                    </div>
                    <div class="mb-3" id="div_valor_corrigido">
                        <label class="form-label-strong text-danger" for="modal_valor_corrigido">Com juros e multa de hoje</label>
                        <input type="text" class="form-control text-danger fw-bold" id="modal_valor_corrigido" readonly disabled>
                    </div>
                    <div class="row g-2 mb-1">
                        <div class="col-sm-6">
                            <label class="form-label-strong" for="modal_valor_recebido">Valor que entrou</label>
                            <div class="input-group">
                                <span class="input-group-text">R$</span>
                                <input type="number" step="0.01" min="0" class="form-control" id="modal_valor_recebido" required>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label-strong" for="modal_data_recebimento">Data do recebimento</label>
                            <input type="date" class="form-control" id="modal_data_recebimento" max="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="form-text" id="modal_diferenca" aria-live="polite"></div>
                    <fieldset class="mt-2" id="modal_resto" hidden>
                        <legend class="visually-hidden">O que fazer com o resto</legend>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="modal_resto_tipo" id="modal_resto_parcial" value="parcial" checked>
                            <label class="form-check-label" for="modal_resto_parcial">Pagou só uma parte: <strong class="js-resto"></strong> continua em aberto nesta parcela</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="modal_resto_tipo" id="modal_resto_desconto" value="desconto">
                            <label class="form-check-label" for="modal_resto_desconto">Quitar a parcela dando <span class="js-resto"></span> de desconto (sai do lucro)</label>
                        </div>
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> Confirmar recebimento</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/js/tom-select.complete.min.js"></script>
    <script>
// Filtro por cliente: escolher aplica na hora (com ou sem a lib de autocompletar).
(function () {
    const sel = document.getElementById('filtroCliente');
    if (!sel) return;
    if (window.TomSelect) {
        new TomSelect(sel, {
            searchField: ['text', 'doc'],
            maxOptions: null,
            placeholder: 'Digite o nome ou CPF do cliente',
            render: { no_results: () => '<div class="no-results">Nenhum cliente encontrado</div>' },
        });
    }
    sel.addEventListener('change', function () {
        if (!sel.value) return;
        const url = new URL(window.location.href);
        url.searchParams.set('cliente_id', sel.value);
        url.searchParams.delete('page');
        window.location.href = url.toString();
    });
})();
    </script>
    <script>
document.addEventListener('DOMContentLoaded', function () {
    const feedback = document.getElementById('status-feedback');
    const modalEl = document.getElementById('modalRecebimento');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
    const moeda = v => 'R$ ' + parseFloat(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function mostrarErro(msg) {
        feedback.className = 'alert alert-danger alert-dismissible fade show';
        feedback.textContent = msg + ' ';
        feedback.insertAdjacentHTML('beforeend', '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>');
        feedback.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function atualizar(id, status, valor, data, diferenca) {
        const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        let body = 'id=' + encodeURIComponent(id) + '&status=' + encodeURIComponent(status) + '&csrf_token=' + encodeURIComponent(csrf);
        if (valor !== undefined && valor !== null) body += '&valor_recebido=' + encodeURIComponent(valor);
        if (data) body += '&data_recebimento=' + encodeURIComponent(data);
        if (diferenca) body += '&diferenca=' + encodeURIComponent(diferenca);
        return fetch('atualizar_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body
        }).then(r => r.json().catch(() => ({ message: 'erro HTTP ' + r.status })))
        .then(d => {
            if (!d.success) throw new Error(d.message || 'o servidor recusou a mudança');
            return d;
        });
    }

    // Totais, abas e faixas dependem da parcela: recarrega e o app.js mostra o aviso (?status=&msg=)
    function concluir(msg) {
        const url = new URL(location.href);
        url.searchParams.set('status', 'success');
        url.searchParams.set('msg', msg);
        location.href = url.toString();
    }

    const NOMES = { 'Recebido': 'recebida', 'Em Aberto': 'de volta em aberto', 'Problema': 'com problema' };
    // Mostra quanto o valor digitado passa (ou fica abaixo) da parcela e o que isso faz no lucro.
    // Abaixo da parcela em aberto: escolha entre deixar o resto em aberto (padrão) ou dar desconto.
    const resto = document.getElementById('modal_resto');
    function mostrarDiferenca() {
        const dif = (parseFloat(document.getElementById('modal_valor_recebido').value) || 0) - parseFloat(modalEl.dataset.face || 0);
        const escolhe = dif < -0.004 && modalEl.dataset.editar !== '1';
        const el = document.getElementById('modal_diferenca');
        el.className = 'form-text ' + (dif > 0.004 ? 'text-success' : dif < -0.004 && !escolhe ? 'text-danger' : '');
        el.textContent = dif > 0.004 ? moeda(dif) + ' a mais que a parcela: entra no lucro da operação.'
            : escolhe ? moeda(-dif) + ' a menos que a parcela. O que fazer com o resto?'
            : dif < -0.004 ? moeda(-dif) + ' a menos que a parcela: sai do lucro (desconto).' : 'Igual ao valor da parcela.';
        resto.hidden = !escolhe;
        resto.querySelectorAll('.js-resto').forEach(s => { s.textContent = moeda(-dif); });
    }
    document.getElementById('modal_valor_recebido')?.addEventListener('input', mostrarDiferenca);
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.update-status-btn');
        if (!btn) return;
        const id = btn.dataset.id, status = btn.dataset.status;
        if (status === 'Recebido' && modal) {
            const original = parseFloat(btn.dataset.valorOriginal), corrigido = parseFloat(btn.dataset.valorCorrigido);
            const editar = btn.dataset.editar === '1';
            document.getElementById('modalRecebimentoLabel').textContent = editar ? 'Editar recebimento' : 'Confirmar recebimento';
            document.getElementById('modal_recebivel_id').value = id;
            document.getElementById('modal_valor_original').value = moeda(original);
            document.getElementById('div_valor_corrigido').style.display = !editar && corrigido > original ? 'block' : 'none';
            document.getElementById('modal_valor_corrigido').value = moeda(corrigido);
            document.getElementById('modal_valor_recebido').value = corrigido.toFixed(2);
            document.getElementById('modal_data_recebimento').value = btn.dataset.dataRecebimento || document.getElementById('modal_data_recebimento').max;
            modalEl.dataset.face = original;
            modalEl.dataset.editar = editar ? '1' : '';
            document.getElementById('modal_resto_parcial').checked = true;
            mostrarDiferenca();
            modal.show();
            return;
        }
        atualizar(id, status)
            .then(() => concluir('Parcela #' + id + ' ' + (NOMES[status] || 'atualizada') + '.'))
            .catch(err => mostrarErro('Não deu para atualizar a parcela #' + id + ': ' + err.message));
    });

    const form = document.getElementById('formRecebimento');
    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const id = document.getElementById('modal_recebivel_id').value;
            const valor = document.getElementById('modal_valor_recebido').value;
            const data = document.getElementById('modal_data_recebimento').value;
            const diferenca = resto.hidden ? '' : resto.querySelector('input:checked').value;
            modal.hide();
            atualizar(id, 'Recebido', valor, data, diferenca)
                .then(d => concluir(d.parcial ? d.message : 'Parcela #' + id + ' recebida: ' + moeda(valor) + '.'))
                .catch(err => mostrarErro('Não deu para dar baixa na parcela #' + id + ': ' + err.message));
        });
    }

    /* ===== Seleção em massa: marcar várias como recebidas ===== */
    const selectAll = document.getElementById('recSelectAll');
    const bar = document.getElementById('recBulkBar');
    const count = document.getElementById('recBulkCount');
    const progresso = document.getElementById('recBulkProgress');
    const btnMassa = document.getElementById('recBulkReceber');
    const caixas = () => Array.from(document.querySelectorAll('.rec-select'));
    const marcadas = () => caixas().filter(cb => cb.checked);

    function refreshBar() {
        const n = marcadas().length, total = caixas().length;
        if (count) count.textContent = n;
        if (bar) bar.style.display = n > 0 ? 'flex' : 'none';
        if (selectAll) {
            selectAll.checked = total > 0 && n === total;
            selectAll.indeterminate = n > 0 && n < total;
        }
    }
    if (selectAll) selectAll.addEventListener('change', () => { caixas().forEach(cb => { cb.checked = selectAll.checked; }); refreshBar(); });
    document.addEventListener('change', e => { if (e.target.classList && e.target.classList.contains('rec-select')) refreshBar(); });
    const limpar = document.getElementById('recBulkClear');
    if (limpar) limpar.addEventListener('click', () => { caixas().forEach(cb => { cb.checked = false; }); refreshBar(); });

    if (btnMassa) {
        btnMassa.addEventListener('click', async function () {
            const sel = marcadas();
            if (!sel.length || !confirm('Marcar ' + sel.length + ' parcela(s) como recebida(s) pelo valor de hoje (com juros, se atrasada)?')) return;
            btnMassa.disabled = true;
            let ok = 0;
            const falhas = [];
            for (const cb of sel) {
                const id = cb.dataset.id;
                const linha = document.getElementById('recebivel-row-' + id);
                const rb = linha ? linha.querySelector('.btn-receber') : null;
                if (progresso) progresso.textContent = 'Processando ' + (ok + falhas.length + 1) + '/' + sel.length + '…';
                try { await atualizar(id, 'Recebido', rb ? rb.dataset.valorCorrigido : null); ok++; }
                catch (err) { falhas.push('#' + id + ' (' + err.message + ')'); }
            }
            if (falhas.length) {
                btnMassa.disabled = false;
                mostrarErro(ok + ' recebida(s); falharam: ' + falhas.join(', ') + '. Recarregue a página para ver a lista atualizada.');
                return;
            }
            concluir(ok + ' parcela(s) marcada(s) como recebida(s).');
        });
    }
});
    </script>
<?php require 'modal_perda.php'; ?>
<?php require 'modal_reprogramar.php'; ?>
</body>
</html>
