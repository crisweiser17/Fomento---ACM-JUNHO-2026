<?php require_once 'auth_check.php'; ?><?php
// Lista de clientes: quem está devendo (atrasado primeiro), quanto já operou e o atalho para falar com ele.
// Dados e regras: clientes_dados.php
require_once 'db_connection.php';
require_once 'ui_helpers.php';
require_once 'whatsapp_helpers.php';
require_once 'clientes_dados.php';

const CLIENTES_POR_PAGINA = 15;

$q = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'aba' => array_key_exists($_GET['aba'] ?? '', CLIENTES_ABAS) ? $_GET['aba'] : '',
    'sort' => in_array($_GET['sort'] ?? '', CLIENTES_ORDENS, true) ? $_GET['sort'] : 'situacao',
];

$erroDados = false;
try {
    // "Hoje" do banco, igual à Home e à Cobrança (evita divergência de fuso perto da meia-noite).
    $hoje = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
    $todos = clientes_buscar($pdo, $hoje);
} catch (Throwable $e) {
    error_log('listar_clientes.php: ' . $e->getMessage());
    $erroDados = true;
    $hoje = date('Y-m-d');
    $todos = [];
}

// Abas contam sobre a busca; números do topo seguem a busca (não a aba, para o total não sumir ao trocar de aba).
$base = clientes_filtrar($todos, ['busca' => $q['search']]);
$contagem = clientes_contar_abas($base);
$resumo = clientes_resumo($base);
$lista = clientes_ordenar(clientes_filtrar($base, ['aba' => $q['aba']]), $q['sort']);

$total = count($lista);
$totalPaginas = max(1, (int) ceil($total / CLIENTES_POR_PAGINA));
$pagina = min($totalPaginas, max(1, (int) ($_GET['page'] ?? 1)));
$pagLinhas = array_slice($lista, ($pagina - 1) * CLIENTES_POR_PAGINA, CLIENTES_POR_PAGINA);

/** URL desta tela com os parâmetros atuais trocados por $muda (null remove). Volta à página 1. */
function clUrl(array $muda = []): string
{
    global $q;
    $p = array_merge($q, ['page' => null], $muda);
    $p = array_filter($p, static fn($v) => $v !== null && $v !== '');
    if (($p['sort'] ?? '') === 'situacao') {
        unset($p['sort']);
    }
    return 'listar_clientes.php' . ($p ? '?' . http_build_query($p) : '');
}

function clMoeda(float $v): string
{
    return 'R$ ' . number_format($v, 2, ',', '.');
}

/** R$ 58,3 mil — para o histórico, onde o centavo não importa. */
function clMil(float $v): string
{
    return $v >= 1000 ? 'R$ ' . number_format($v / 1000, 1, ',', '.') . ' mil' : clMoeda($v);
}

function clDocumento(string $d): string
{
    if (strlen($d) === 14) return vsprintf('%s.%s.%s/%s-%s', [substr($d, 0, 2), substr($d, 2, 3), substr($d, 5, 3), substr($d, 8, 4), substr($d, 12)]);
    if (strlen($d) === 11) return vsprintf('%s.%s.%s-%s', [substr($d, 0, 3), substr($d, 3, 3), substr($d, 6, 3), substr($d, 9)]);
    return $d;
}

function clOrdem(string $coluna, string $rotulo, string $classe = ''): string
{
    global $q;
    $ativa = $q['sort'] === $coluna;
    return '<a class="h ' . $classe . ($ativa ? ' is-on' : '') . '" href="' . htmlspecialchars(clUrl(['sort' => $coluna])) . '">'
        . $rotulo . ($ativa ? ' <i class="bi bi-arrow-down"></i>' : '') . '</a>';
}

const CL_PILL = [
    'atrasado' => ['s-problema', 'exclamation-triangle-fill'],
    'cedido' => ['s-parcial', 'exclamation-circle'],
    'em_dia' => ['s-aberto', 'clock'],
    'quitado' => ['s-concluida', 'check-circle-fill'],
    'nunca' => ['s-neutro', 'dash-circle'],
];

$pageTitle = 'Clientes';
require_once 'head.php';
?>
    <style>
        .cl-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: var(--app-gap); }
        .cl-stat { background: var(--app-surface); border: 1px solid var(--app-border); border-left: 4px solid var(--app-info); border-radius: var(--app-radius); padding: 14px 16px; }
        .cl-stat .l { font-size: .8rem; font-weight: 600; color: var(--app-neutral); }
        .cl-stat .v { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.2; margin: 2px 0; }
        .cl-stat .d { font-size: .8rem; color: var(--app-neutral); }
        .cl-stat.t-danger { border-left-color: var(--app-danger); }
        .cl-stat.t-danger .v { color: var(--app-danger); }
        .cl-stat.t-neutral { border-left-color: var(--app-border); }
        .cl-busca { width: 260px; }
        .cl-escopo { font-size: .8rem; color: var(--app-neutral); margin: -8px 0 8px; }

        .cl-card { background: var(--app-surface); border: 1px solid var(--app-border); border-radius: var(--app-radius-lg); overflow: hidden; }
        .cl-card-h { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--app-border); }
        .cl-tab { border: 1px solid var(--app-border); border-radius: 999px; padding: 4px 12px; font-size: .85rem; color: var(--app-ink); text-decoration: none; background: var(--app-surface); white-space: nowrap; }
        .cl-tab b { font-variant-numeric: tabular-nums; }
        .cl-tab:hover { border-color: var(--app-info); color: var(--app-info); }
        .cl-tab.is-on { background: var(--app-info); border-color: var(--app-info); color: #fff; }
        .cl-tab.t-danger:not(.is-on) { border-color: var(--app-danger-border); color: var(--app-danger); }
        .cl-tab.t-danger.is-on { background: var(--app-danger); border-color: var(--app-danger); }

        /* lista: cliente | situação | já operou | deve | contato | ações — vira cartão no celular */
        .cl-grid { display: grid; grid-template-columns: minmax(13rem, 1.5fr) minmax(12rem, 1.3fr) minmax(11rem, 1fr) minmax(9rem, auto) 10.5rem auto; }
        .cl-row .c-op .linha { white-space: nowrap; }
        .cl-grid > .h { font-size: .72rem; letter-spacing: .04em; text-transform: uppercase; font-weight: 700; color: var(--app-neutral); padding: 9px 12px;
                        background: var(--app-surface-2); border-bottom: 1px solid var(--app-border); text-decoration: none; white-space: nowrap; }
        .cl-grid > a.h:hover, .cl-grid > a.h.is-on { color: var(--app-info); }
        .cl-grid > .h.n { text-align: right; }
        .cl-row { display: contents; }
        .cl-row > div { display: flex; flex-direction: column; justify-content: center; padding: 11px 12px; border-bottom: 1px solid var(--app-border); min-width: 0; }
        .cl-row:hover > div { background: var(--app-surface-2); }
        .cl-row .who { font-weight: 600; color: var(--app-ink); text-decoration: none; overflow-wrap: anywhere; }
        .cl-row .who:hover { color: var(--app-info); }
        .cl-row .meta, .cl-row .sub { font-size: .8rem; color: var(--app-neutral); }
        .cl-row .sub { margin-top: 3px; }
        .cl-row .status-pill { align-self: flex-start; }
        .cl-row .n { text-align: right; align-items: flex-end; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .cl-row .deve { font-weight: 700; }
        .cl-row .deve.loss { color: var(--app-danger); }
        .cl-row .deve.warn { color: var(--app-warn); }
        .cl-row .zero { color: var(--app-neutral); }
        .cl-row .lbl { display: none; }
        .cl-wa { display: inline-flex; align-items: center; gap: 6px; font-size: .82rem; font-weight: 600; padding: 4px 10px; border-radius: 8px; text-decoration: none; white-space: nowrap; align-self: flex-start;
                 background: var(--app-profit); color: #fff; }
        .cl-wa:hover { filter: brightness(.92); color: #fff; }
        .cl-wa.is-alt { background: var(--app-surface); color: var(--app-ink); border: 1px solid var(--app-border); font-weight: 500; }
        .cl-wa.is-alt:hover { color: var(--app-info); border-color: var(--app-info); filter: none; }
        .cl-wa.is-off { background: var(--app-surface); color: var(--app-neutral); border: 1px dashed var(--app-border); font-weight: 500; }
        .cl-wa.is-off:hover { color: var(--app-info); border-color: var(--app-info); filter: none; }
        .cl-vazio { padding: 8px 0; }

        @media (max-width: 991.98px) {
            .cl-stats { grid-template-columns: 1fr; gap: 8px; }
            .cl-stat { padding: 10px 14px; }
            .cl-stat .v { font-size: 1.3rem; }
        }
        @media (max-width: 767.98px) {
            .cl-busca { width: 100%; }
            .cl-stat.t-neutral { display: none; } /* as abas já contam os clientes */
            .page-toolbar form { flex: 1 1 100%; }
            .cl-grid { display: block; }
            .cl-grid > .h { display: none; }
            .cl-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "cli cli" "sit deve" "op op" "wa act"; position: relative;
                      gap: 6px 12px; padding: 12px 16px; border-bottom: 1px solid var(--app-border); }
            .cl-row > div { padding: 0; border: 0; }
            .cl-row:hover > div { background: none; }
            .cl-row .c-cli { grid-area: cli; }
            .cl-row .c-deve { grid-area: deve; justify-content: flex-start; }
            .cl-row .c-cli { padding-right: 0; }
            .cl-row .c-sit { grid-area: sit; }
            .cl-row .c-op { grid-area: op; flex-direction: row; flex-wrap: wrap; gap: 0 4px; font-size: .8rem; }
            .cl-row .c-op.is-vazio { display: none; }
            .cl-row .c-op .lbl { display: inline; color: var(--app-neutral); }
            .cl-row .c-op .sub { margin-top: 0; }
            .cl-row .c-op .sub::before { content: '· '; }
            .cl-row .c-wa { grid-area: wa; }
            .cl-row .c-act { grid-area: act; justify-content: flex-end; padding-left: 8px; }
            .cl-row .c-deve .deve { font-size: 1.05rem; }
            .cl-row .c-deve .sub { white-space: normal; max-width: 9.5rem; }
            .cl-row .c-op { justify-content: flex-start; }
            .cl-row .c-act .btn-ico[title="Nova simulação"] { display: none; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">

        <div class="page-toolbar">
            <div>
                <h1><i class="bi bi-people-fill text-info"></i> Clientes</h1>
                <div class="text-muted small mt-1">Quem deve, quanto já operou e como falar com cada um</div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <form method="GET" action="listar_clientes.php" role="search">
                    <?php foreach (['aba', 'sort'] as $k): if ($q[$k] !== '' && !($k === 'sort' && $q[$k] === 'situacao')): ?>
                        <input type="hidden" name="<?php echo $k; ?>" value="<?php echo htmlspecialchars($q[$k]); ?>">
                    <?php endif; endforeach; ?>
                    <div class="input-group input-group-sm cl-busca">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" name="search" aria-label="Buscar cliente"
                               placeholder="Nome, CPF/CNPJ ou telefone" value="<?php echo htmlspecialchars($q['search']); ?>">
                        <?php if ($q['search'] !== ''): ?>
                            <a href="<?php echo htmlspecialchars(clUrl(['search' => null])); ?>" class="btn btn-outline-secondary"
                               title="Limpar busca" aria-label="Limpar busca"><i class="bi bi-x-lg"></i> Limpar</a>
                        <?php endif; ?>
                    </div>
                </form>
                <a href="form_cliente.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Novo cliente</a>
            </div>
        </div>

        <?php if (($_GET['status'] ?? '') === 'success'): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars((string) ($_GET['msg'] ?? 'Feito.')); ?></div>
        <?php elseif (($_GET['status'] ?? '') === 'error'): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars((string) ($_GET['msg'] ?? 'Não foi possível concluir.')); ?></div>
        <?php endif; ?>
        <?php if ($erroDados): ?>
            <div class="alert alert-warning">Não foi possível carregar os clientes. Rode a atualização do banco (update.php) e recarregue.</div>
        <?php endif; ?>

        <?php if ($q['search'] !== ''): ?>
            <div class="cl-escopo">Números dos <?php echo count($base); ?> clientes encontrados na busca</div>
        <?php endif; ?>
        <section class="cl-stats">
            <div class="cl-stat <?php echo $resumo['atrasado'] > 0 ? 't-danger' : ''; ?>">
                <div class="l">Atrasado</div>
                <div class="v"><?php echo clMoeda($resumo['atrasado']); ?></div>
                <div class="d">
                    <?php if ($resumo['atrasado'] > 0): ?>
                        sem juros · <b><?php echo clMoeda($resumo['atrasado_juros']); ?></b> com juros de hoje ·
                        <?php echo $resumo['n_devedores']; ?> cliente<?php echo $resumo['n_devedores'] === 1 ? '' : 's'; ?> devendo<?php
                        if ($resumo['n_cedentes'] > 0): ?> · <?php echo $resumo['n_cedentes']; ?> cedente<?php echo $resumo['n_cedentes'] === 1 ? '' : 's'; ?> com título atrasado<?php endif; ?>
                    <?php else: ?>
                        ninguém atrasado
                    <?php endif; ?>
                </div>
            </div>
            <div class="cl-stat">
                <div class="l">A vencer</div>
                <div class="v"><?php echo clMoeda($resumo['a_vencer']); ?></div>
                <div class="d"><?php echo $resumo['a_vencer'] > 0 ? 'parcelas em dia, ainda não venceram' : 'nada a vencer'; ?></div>
            </div>
            <div class="cl-stat t-neutral">
                <div class="l">Clientes</div>
                <div class="v"><?php echo count($base); ?></div>
                <div class="d"><?php echo $contagem['quitado']; ?> sem nada em aberto · <?php echo $contagem['nunca']; ?> nunca operaram</div>
            </div>
        </section>

        <section class="cl-card">
            <nav class="cl-card-h" aria-label="Situação">
                <a class="cl-tab <?php echo $q['aba'] === '' ? 'is-on' : ''; ?>" href="<?php echo htmlspecialchars(clUrl(['aba' => null])); ?>">Todos <b><?php echo count($base); ?></b></a>
                <?php foreach (CLIENTES_ABAS as $chave => $rotulo):
                    if ($contagem[$chave] === 0 && $q['aba'] !== $chave) continue; ?>
                    <a class="cl-tab <?php echo $chave === 'atrasado' ? 't-danger' : ''; ?> <?php echo $q['aba'] === $chave ? 'is-on' : ''; ?>"
                       href="<?php echo htmlspecialchars(clUrl(['aba' => $chave])); ?>">
                        <?php echo $rotulo; ?> <b><?php echo $contagem[$chave]; ?></b>
                    </a>
                <?php endforeach; ?>
            </nav>

            <?php if (!$pagLinhas): ?>
                <div class="cl-vazio">
                    <?php echo !$todos
                        ? ui_empty_state('bi-people', 'Nenhum cliente cadastrado', 'Comece adicionando o primeiro cliente.', ['label' => 'Novo cliente', 'href' => 'form_cliente.php', 'icon' => 'bi-plus-lg'])
                        : ui_empty_state('bi-search', 'Nenhum cliente encontrado', 'Nada bate com a busca ou a aba escolhida.', ['label' => 'Ver todos', 'href' => 'listar_clientes.php', 'icon' => 'bi-x-circle']); ?>
                </div>
            <?php else: ?>
                <div class="cl-grid">
                    <?php echo clOrdem('nome', 'Cliente'); ?>
                    <?php echo clOrdem('situacao', 'Situação'); ?>
                    <?php echo clOrdem('operou', 'Já operou'); ?>
                    <?php echo clOrdem('deve', 'Deve', 'n'); ?>
                    <span class="h">Contato</span>
                    <span class="h"></span>
                    <?php foreach ($pagLinhas as $c):
                        [$pillCls, $pillIco] = CL_PILL[$c['situacao']];
                        $url = 'visualizar_cliente.php?id=' . $c['id'];
                        $quem = implode(' · ', array_filter([$c['papeis'] ? implode(' · ', $c['papeis']) : ($c['pessoa_fisica'] ? 'Pessoa física' : 'Empresa'), clDocumento($c['documento'])]));
                        [$contatoTipo, $contato] = $c['contato'];
                        $wa = $contatoTipo === 'whatsapp' ? link_whatsapp($contato) : ''; ?>
                        <div class="cl-row">
                            <div class="c-cli">
                                <a class="who" href="<?php echo $url; ?>"><?php echo htmlspecialchars($c['nome']); ?></a>
                                <span class="meta"><?php echo htmlspecialchars($quem); ?></span>
                            </div>
                            <div class="c-sit">
                                <span class="status-pill <?php echo $pillCls; ?>"><i class="bi bi-<?php echo $pillIco; ?>"></i> <?php echo htmlspecialchars($c['situacao_rotulo']); ?></span>
                                <?php if ($c['situacao_detalhe'] !== ''): ?><span class="sub"><?php echo htmlspecialchars($c['situacao_detalhe']); ?></span><?php endif; ?>
                            </div>
                            <div class="c-op <?php echo $c['n_ops'] ? '' : 'is-vazio'; ?>">
                                <?php if ($c['n_ops']): ?>
                                    <span class="linha"><span class="lbl">Já operou</span> <?php echo clMil($c['volume']); ?> <span class="meta">em <?php echo $c['n_ops']; ?> operaç<?php echo $c['n_ops'] === 1 ? 'ão' : 'ões'; ?></span></span>
                                    <span class="sub">última <?php echo clientes_ha($c['ultima_op'], $hoje); ?></span>
                                <?php else: ?>
                                    <span class="zero">—</span>
                                <?php endif; ?>
                            </div>
                            <div class="n c-deve">
                                <?php if ($c['atrasado'] > 0): ?>
                                    <span class="deve loss"><?php echo clMoeda($c['atrasado']); ?></span>
                                    <span class="sub"><?php echo clMoeda($c['atrasado_juros']); ?> com juros hoje</span>
                                    <?php if ($c['aberto'] > $c['atrasado']): ?><span class="sub">+ <?php echo clMoeda($c['aberto'] - $c['atrasado']); ?> a vencer</span><?php endif; ?>
                                <?php elseif ($c['cedido_atrasado'] > 0): ?>
                                    <span class="deve warn"><?php echo clMoeda($c['cedido_atrasado']); ?></span>
                                    <span class="sub">título cedido, atrasado</span>
                                <?php elseif ($c['aberto'] > 0): ?>
                                    <span class="deve"><?php echo clMoeda($c['aberto']); ?></span>
                                    <span class="sub">a vencer</span>
                                <?php else: ?>
                                    <span class="zero">—</span>
                                <?php endif; ?>
                            </div>
                            <div class="c-wa">
                                <?php if ($wa !== ''): ?>
                                    <a class="cl-wa" href="<?php echo htmlspecialchars($wa); ?>" target="_blank" rel="noopener noreferrer"
                                       aria-label="Abrir WhatsApp de <?php echo htmlspecialchars($c['nome']); ?>"><i class="bi bi-whatsapp"></i> <?php echo htmlspecialchars(telefone_formatado($contato)); ?></a>
                                <?php elseif ($contatoTipo === 'telefone'): ?>
                                    <a class="cl-wa is-alt" href="tel:<?php echo htmlspecialchars($contato); ?>"
                                       aria-label="Ligar para <?php echo htmlspecialchars($c['nome']); ?>"><i class="bi bi-telephone"></i> <?php echo htmlspecialchars(telefone_formatado($contato)); ?></a>
                                <?php elseif ($contatoTipo === 'email'): ?>
                                    <a class="cl-wa is-alt" href="mailto:<?php echo htmlspecialchars($contato); ?>" title="<?php echo htmlspecialchars($contato); ?>"
                                       aria-label="Mandar e-mail para <?php echo htmlspecialchars($c['nome']); ?>"><i class="bi bi-envelope"></i> E-mail</a>
                                <?php else: ?>
                                    <a class="cl-wa is-off" href="form_cliente.php?id=<?php echo $c['id']; ?>"><i class="bi bi-plus-lg"></i> Cadastrar contato</a>
                                <?php endif; ?>
                            </div>
                            <div class="c-act">
                                <div class="row-actions">
                                    <a href="simulacao.php?cliente_id=<?php echo $c['id']; ?>" class="btn-ico" title="Nova simulação" aria-label="Nova simulação para <?php echo htmlspecialchars($c['nome']); ?>"><i class="bi bi-calculator"></i></a>
                                    <a href="form_cliente.php?id=<?php echo $c['id']; ?>" class="btn-ico" title="Editar" aria-label="Editar <?php echo htmlspecialchars($c['nome']); ?>"><i class="bi bi-pencil"></i></a>
                                    <a href="excluir_cliente.php?id=<?php echo $c['id']; ?>" class="btn-ico danger" title="Excluir" aria-label="Excluir <?php echo htmlspecialchars($c['nome']); ?>"
                                       data-confirm="Tem certeza que deseja excluir este cliente? Esta ação não pode ser desfeita."><i class="bi bi-trash3"></i></a>
                                    <a href="<?php echo $url; ?>" class="btn-ico" title="Abrir cliente" aria-label="Abrir <?php echo htmlspecialchars($c['nome']); ?>"><i class="bi bi-chevron-right"></i></a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($totalPaginas > 1) echo ui_pagination($pagina, $totalPaginas, clUrl(),
                    'Mostrando ' . (($pagina - 1) * CLIENTES_POR_PAGINA + 1) . '–' . (($pagina - 1) * CLIENTES_POR_PAGINA + count($pagLinhas)) . ' de ' . $total . ' clientes'); ?>
            <?php endif; ?>
        </section>

    </div>
</body>
</html>
