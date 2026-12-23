<?php require_once 'auth_check.php'; ?>
<?php
require_once 'db_connection.php'; // Conexão $pdo
require_once 'whatsapp_helpers.php';
require_once 'parentes.php';
require_once 'clientes_dados.php';
require_once 'cobranca_botoes.php'; // botao_copiar_portal

$pageTitle = "Visualizar Cliente";
const CLIENTE_OPS_NA_FICHA = 10; // mais que isso: botão para a tela Operações filtrada
$cliente = null;
$socios = [];

// Verifica se um ID foi passado via GET
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: listar_clientes.php?status=error&msg=" . urlencode("ID do cliente não fornecido."));
    exit;
}

$clienteId = (int)$_GET['id'];

try {
    // Buscar dados do cliente
    $stmt = $pdo->prepare("SELECT * FROM clientes WHERE id = :id");
    $stmt->bindParam(':id', $clienteId, PDO::PARAM_INT);
    $stmt->execute();
    $cliente = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cliente) {
        header("Location: listar_clientes.php?status=error&msg=" . urlencode("Cliente não encontrado."));
        exit;
    }

    // Sócios
    $stmt_socios = $pdo->prepare("SELECT * FROM clientes_socios WHERE cliente_id = :cliente_id ORDER BY id");
    $stmt_socios->bindParam(':cliente_id', $clienteId, PDO::PARAM_INT);
    $stmt_socios->execute();
    $socios = $stmt_socios->fetchAll(PDO::FETCH_ASSOC);

    $parentes = buscarParentes($pdo, $clienteId);

} catch (PDOException $e) {
    die("Erro ao buscar dados do cliente: " . $e->getMessage());
}

// ===== Operações e números =====
// Empréstimo não tem cedente: o cliente é o tomador nas parcelas (mesma regra da tela Operações).
$ficha = clientes_ficha_montar([], []);
try {
    $ficha = clientes_ficha($pdo, $clienteId, (string) $pdo->query('SELECT CURDATE()')->fetchColumn());
} catch (Throwable $e) {
    error_log('visualizar_cliente.php: ' . $e->getMessage());
}
$t = $ficha['totais'];
$opsCliente = array_slice($ficha['ops'], 0, CLIENTE_OPS_NA_FICHA);
$urlOperacoes = 'listar_operacoes.php?filter_cedente=' . $clienteId;
$urlRecebiveis = 'listar_recebiveis.php?cliente_id=' . $clienteId;

// ===== Helpers =====
function formatDocumento($documento) {
    $docLimpo = preg_replace('/\D/', '', (string)$documento);
    if (empty($docLimpo)) return '-';
    if (strlen($docLimpo) === 11) {
        return substr($docLimpo, 0, 3) . '.' . substr($docLimpo, 3, 3) . '.' .
               substr($docLimpo, 6, 3) . '-' . substr($docLimpo, 9, 2);
    } elseif (strlen($docLimpo) === 14) {
        return substr($docLimpo, 0, 2) . '.' . substr($docLimpo, 2, 3) . '.' .
               substr($docLimpo, 5, 3) . '/' . substr($docLimpo, 8, 4) . '-' . substr($docLimpo, 12, 2);
    }
    return htmlspecialchars($documento);
}
function formatTelefone($telefone) {
    $tel = preg_replace('/\D/', '', (string)$telefone);
    if (strlen($tel) == 11) return '(' . substr($tel, 0, 2) . ') ' . substr($tel, 2, 5) . '-' . substr($tel, 7, 4);
    if (strlen($tel) == 10) return '(' . substr($tel, 0, 2) . ') ' . substr($tel, 2, 4) . '-' . substr($tel, 6, 4);
    return $telefone;
}
function formatCEP($cep) {
    $cepLimpo = preg_replace('/\D/', '', (string)$cep);
    if (strlen($cepLimpo) == 8) return substr($cepLimpo, 0, 5) . '-' . substr($cepLimpo, 5, 3);
    return $cep;
}
function valOuMuted($v, $padrao = 'Não informado') {
    if ($v === null || $v === '' ) {
        return '<span class="info-value muted">' . htmlspecialchars($padrao) . '</span>';
    }
    return htmlspecialchars($v);
}
function moedaBR($v) {
    return 'R$ ' . number_format((float)$v, 2, ',', '.');
}
function moedaCompact($v) {
    $v = (float)$v;
    if ($v >= 1000000) return 'R$ ' . number_format($v / 1000000, 2, ',', '.') . ' mi';
    if ($v >= 10000)   return 'R$ ' . number_format($v / 1000, 1, ',', '.') . ' mil';
    return moedaBR($v);
}
function formatPorte($p) {
    $map = [
        'MEI' => 'MEI <span class="text-muted small">(até R$ 81 mil)</span>',
        'ME' => 'ME <span class="text-muted small">(até R$ 360 mil)</span>',
        'EPP' => 'EPP <span class="text-muted small">(até R$ 4,8 mi)</span>',
        'MEDIO' => 'Médio',
        'GRANDE' => 'Grande',
    ];
    return $map[$p] ?? ($p ?: '—');
}
function iniciais($nome) {
    $nome = trim((string)$nome);
    if ($nome === '') return '?';
    $partes = preg_split('/\s+/', $nome);
    $iniciais = '';
    foreach ($partes as $p) {
        if (strlen($iniciais) >= 2) break;
        $iniciais .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $iniciais;
}
function diasDesde($dataStr) {
    if (!$dataStr) return null;
    try {
        $dt = new DateTime($dataStr);
        $hoje = new DateTime();
        return (int) $hoje->diff($dt)->days;
    } catch (Exception $e) { return null; }
}

$ultimaDias = diasDesde($t['ultima_op']);
$cadastroFmt = '';
if (!empty($cliente['data_cadastro'])) {
    try { $cadastroFmt = (new DateTime($cliente['data_cadastro']))->format('d/m/Y'); } catch (Exception $e) {}
}

// Identificar representante atual entre os sócios
$repNomeNorm = strtolower(trim(preg_replace('/\s+/', ' ', $cliente['representante_nome'] ?? '')));
$repCpfNorm = preg_replace('/\D/', '', $cliente['representante_cpf'] ?? '');

$isPF = ($cliente['tipo_pessoa'] ?? '') === 'FISICA';
// PF guarda o nome em `nome` (empresa NULL).
$nomeCliente = (string) (($cliente['empresa'] ?? '') ?: ($cliente['nome'] ?? ''));
$docLabel = $isPF ? 'CPF' : 'CNPJ';
$secao = 0;
$pageTitle = ($nomeCliente ?: 'Cliente') . ' · Visualizar Cliente';
require_once 'head.php';
?>
    <style>
        /* Estilos específicos da página (tokens e componentes base vêm de theme.css) */
        body { font-size: 0.95rem; }

        :root {
            --view-grad: linear-gradient(135deg, #0a8754 0%, #15b079 100%);
        }

        .status-badge {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 5px 12px; border-radius: 999px;
            font-size: 0.8rem; font-weight: 600;
            background: var(--profit-soft); color: #0f5132;
        }

        /* Label/value styling — esta tela usa o grid do Bootstrap (row g-3 + col-md-X),
           fora de .info-cell, então mantém os estilos próprios. */
        .info-label {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--neutral);
            font-weight: 600;
            margin-bottom: 3px;
        }
        .info-value {
            font-size: 0.95rem;
            color: #212529;
            font-weight: 500;
            min-height: 22px;
            overflow-wrap: break-word;
        }
        .info-value.muted { color: #adb5bd; font-style: italic; font-weight: 400; }
        .info-value a { color: #0a58ca; text-decoration: none; }
        .info-value a:hover { text-decoration: underline; }

        /* Dieta de cor: cabeçalhos de seção unificados na cor da marca. */
        .section-card.s-people .section-head .step-num,
        .section-card.s-rep    .section-head .step-num,
        .section-card.s-addr   .section-head .step-num,
        .section-card.s-bank   .section-head .step-num { background: #0d6efd; }

        .socio-view-card {
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 14px 16px;
            background: var(--surface);
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .socio-view-card .avatar {
            width: 44px; height: 44px;
            border-radius: 50%;
            background: var(--app-info-soft);
            color: var(--app-info);
            display: inline-flex; align-items: center; justify-content: center;
            font-weight: 700; flex-shrink: 0;
        }
        .socio-view-card .name { font-weight: 600; }
        .socio-view-card .doc  { font-size: 0.82rem; color: var(--neutral); }
        .socio-view-card .role-chip {
            display: inline-block;
            font-size: 0.7rem; font-weight: 600;
            padding: 2px 8px; border-radius: 999px;
            background: #eef0f3; color: #5a6470;
            margin-left: 6px;
        }

        /* Sticky panel — estrutura base vem de theme.css; aqui só o gradiente verde da tela */
        .sticky-panel .panel-head { background: var(--view-grad); }
        .view-hero {
            background: var(--view-grad);
            color: #fff;
            padding: 6px 18px 20px;
        }
        .view-hero .label { font-size: 0.74rem; opacity: 0.85; text-transform: uppercase; letter-spacing: 0.04em; }
        .view-hero .value { font-size: 1.6rem; font-weight: 700; line-height: 1.15; }
        .view-hero .sub { font-size: 0.82rem; opacity: 0.9; margin-top: 4px; }

        .view-kpi-grid {
            display: grid; grid-template-columns: 1fr 1fr;
            gap: 8px; padding: 14px;
            background: var(--surface);
        }
        .view-kpi {
            border-radius: 10px;
            padding: 10px 12px;
            background: var(--surface-2);
            border: 1px solid var(--border);
        }
        .view-kpi .k-label {
            font-size: 0.7rem; color: var(--neutral);
            text-transform: uppercase; letter-spacing: 0.04em;
            font-weight: 600;
        }
        .view-kpi .k-value { font-size: 1.05rem; font-weight: 700; margin-top: 2px; }
        .view-kpi.span2 { grid-column: 1 / -1; }
        .view-kpi.k-good { background: var(--profit-soft); border-color: #b3e3c4; }
        .view-kpi.k-good .k-value { color: var(--profit); }

        .quick-contacts {
            padding: 12px 16px;
            border-top: 1px solid var(--border);
            background: var(--surface);
            display: flex; flex-wrap: wrap; gap: 6px;
        }
        .contact-chip {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 6px 10px; border-radius: 999px;
            background: var(--surface-2); border: 1px solid var(--border);
            font-size: 0.8rem; color: #495057; text-decoration: none;
        }
        .contact-chip:hover { background: #e9ecef; color: #212529; }
        .contact-chip.wapp  { background: #e6f7eb; border-color: #b9e6c7; color: #146c43; }
        .contact-chip.email { background: #eef4ff; border-color: #c8dafc; color: #0a4ea8; }
        .contact-chip.tel   { background: #f3eeff; border-color: #ddd0f5; color: #5a32a3; }


        .view-hero.is-neg { background: linear-gradient(135deg, #8a2430 0%, #b02a37 100%); }
        .view-hero.is-pend { background: linear-gradient(135deg, #3d4a5c 0%, #5b6b80 100%); }
        .view-kpi .k-sub { font-size: 0.75rem; color: var(--neutral); margin-top: 1px; }
        .view-kpi.k-bad { background: var(--app-danger-soft); border-color: var(--app-danger-border); }
        .view-kpi.k-bad .k-value, .view-kpi.k-bad .k-sub { color: var(--app-danger); }

        /* Operações do cliente: operação | situação | emprestado | recebido | falta — vira cartão no celular */
        .section-card.s-ops .section-head { flex-wrap: wrap; }
        .ops-links { margin-left: auto; display: flex; flex-wrap: wrap; gap: 6px; }
        .cli-ops { display: grid; grid-template-columns: minmax(9rem, 1fr) minmax(12rem, 1.5fr) repeat(3, minmax(7.5rem, auto)); }
        .cli-ops > .h { font-size: .72rem; letter-spacing: .04em; text-transform: uppercase; font-weight: 700; color: var(--neutral);
                        padding: 9px 14px; background: var(--surface-2); border-bottom: 1px solid var(--border); white-space: nowrap; }
        .cli-ops > .h.n { text-align: right; }
        .cli-op { display: contents; color: inherit; text-decoration: none; }
        .cli-op > div { display: flex; flex-direction: column; justify-content: center; padding: 11px 14px; border-bottom: 1px solid var(--border); min-width: 0; }
        .cli-op:hover > div { background: var(--surface-2); }
        .cli-op .sub { font-size: .8rem; color: var(--neutral); margin-top: 2px; }
        .cli-op .status-pill { align-self: flex-start; }
        .cli-op .n { text-align: right; align-items: flex-end; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .cli-op .loss { color: var(--app-danger); font-weight: 700; }
        .cli-op .lbl { display: none; }
        .cli-ops-mais { display: block; padding: 10px 14px; text-align: center; font-weight: 600; text-decoration: none; }
        @media (max-width: 767.98px) {
            .ops-links { margin-left: 0; width: 100%; }
            .cli-ops { display: block; }
            .cli-ops > .h { display: none; }
            .cli-op { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); grid-template-areas: "op op op" "sit sit sit" "emp rec falta";
                      gap: 8px 10px; padding: 12px 14px; border-bottom: 1px solid var(--border); }
            .cli-op > div { padding: 0; border: 0; }
            .cli-op:hover > div { background: none; }
            .cli-op .c-op { grid-area: op; flex-direction: row; justify-content: flex-start; align-items: baseline; gap: 8px; flex-wrap: wrap; }
            .cli-op .c-sit { grid-area: sit; }
            .cli-op .c-emp { grid-area: emp; } .cli-op .c-rec { grid-area: rec; } .cli-op .c-falta { grid-area: falta; }
            .cli-op .n { text-align: left; align-items: flex-start; justify-content: flex-start; }
            .cli-op .lbl { display: block; font-size: .66rem; text-transform: uppercase; color: var(--neutral); font-weight: 600; white-space: nowrap; }
        }

        .empty-block {
            padding: 28px 18px;
            text-align: center;
            color: var(--neutral);
            font-size: 0.88rem;
        }
        .empty-block i { font-size: 2.2rem; opacity: 0.4; }

        @media print {
            .page-toolbar .btn, .panel-actions, .quick-contacts { display: none !important; }
            body { background: #fff; }
            .sticky-panel { position: static; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">

        <!-- Toolbar -->
        <div class="page-toolbar">
            <div>
                <h1>
                    <i class="bi <?php echo $isPF ? 'bi-person' : 'bi-building'; ?> text-success"></i>
                    <?php echo htmlspecialchars($nomeCliente ?: '—'); ?>
                    <span class="id-pill"><i class="bi bi-hash"></i>ID <?php echo (int)$cliente['id']; ?></span>
                </h1>
                <div class="text-muted small mt-1">
                    <?php echo $docLabel; ?> <strong><?php echo formatDocumento($cliente['documento_principal'] ?? ''); ?></strong>
                    <?php if ($cadastroFmt): ?> · Cliente desde <?php echo $cadastroFmt; ?><?php endif; ?>
                    · <span class="status-badge"><i class="bi bi-check-circle-fill"></i> Ativo</span>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <a href="listar_clientes.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Lista
                </a>
                <?php echo botao_copiar_portal((int) $cliente['id'], $cliente['nome']); ?>
                <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                    <i class="bi bi-printer"></i> Imprimir
                </button>
            </div>
        </div>

        <div class="row g-4">

            <!-- ====== LEFT: dados do cliente ====== -->
            <div class="col-xl-8">

                <!-- Operações do cliente: o que a pessoa vem ver primeiro -->
                <div class="section-card s-ops">
                    <div class="section-head">
                        <span class="step-num"><?php echo ++$secao; ?></span>
                        <h2>Operações</h2>
                        <span class="head-meta"><?php echo $t['n_ops'] . ($t['n_ops'] === 1 ? ' operação' : ' operações'); ?></span>
                        <?php if ($t['n_ops'] > 0): ?>
                            <div class="ops-links">
                                <a href="<?php echo $urlOperacoes; ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-list-ul"></i> Ver em Operações</a>
                                <a href="<?php echo $urlRecebiveis; ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-receipt"></i> Ver parcelas</a>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="section-body p-0">
                        <?php if (!$opsCliente): ?>
                            <div class="empty-block">
                                <i class="bi bi-inbox d-block mb-2"></i>
                                Nenhuma operação com este cliente ainda.
                            </div>
                        <?php else: ?>
                            <div class="cli-ops">
                                <span class="h">Operação</span>
                                <span class="h">Situação</span>
                                <span class="h n">Emprestado</span>
                                <span class="h n">Recebido</span>
                                <span class="h n">Falta receber</span>
                                <?php foreach ($opsCliente as $op):
                                    [$pillCls, $pillIco] = OPERACOES_PILL[$op['situacao']]; ?>
                                    <a class="cli-op" href="detalhes_operacao.php?id=<?php echo $op['id']; ?>">
                                        <div class="c-op">
                                            <strong>#<?php echo $op['id']; ?></strong>
                                            <span class="sub"><?php echo $op['tipo_operacao'] === 'emprestimo' ? 'Empréstimo' : 'Antecipação'; ?> · <?php echo operacoes_data($op['data']); ?></span>
                                        </div>
                                        <div class="c-sit">
                                            <span class="status-pill <?php echo $pillCls; ?>"><i class="bi bi-<?php echo $pillIco; ?>"></i> <?php echo htmlspecialchars($op['situacao_rotulo']); ?></span>
                                            <?php if ($op['situacao_detalhe'] !== ''): ?><span class="sub"><?php echo htmlspecialchars($op['situacao_detalhe']); ?></span><?php endif; ?>
                                        </div>
                                        <div class="n c-emp"><span class="lbl">Emprestado</span><?php echo moedaBR($op['pago']); ?></div>
                                        <div class="n c-rec"><span class="lbl">Recebido</span><?php echo moedaBR($op['recebido']); ?></div>
                                        <div class="n c-falta"><span class="lbl">Falta receber</span>
                                            <?php if ($op['falta_receber'] > 0): ?>
                                                <span class="<?php echo $op['atrasado'] > 0 ? 'loss' : ''; ?>"><?php echo moedaBR($op['falta_receber']); ?></span>
                                            <?php elseif ($op['perdido'] > 0): ?>
                                                <span class="text-muted">perdido <?php echo moedaBR($op['perdido']); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($t['n_ops'] > count($opsCliente)): ?>
                                <a class="cli-ops-mais" href="<?php echo $urlOperacoes; ?>">Ver as <?php echo $t['n_ops']; ?> operações <i class="bi bi-arrow-right"></i></a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Dados Empresa -->
                <div class="section-card">
                    <div class="section-head">
                        <span class="step-num"><?php echo ++$secao; ?></span>
                        <h2><?php echo $isPF ? 'Dados do Cliente' : 'Dados da Empresa'; ?></h2>
                        <span class="head-meta"><?php echo $isPF ? 'Pessoa física' : 'PJ · ' . formatPorte($cliente['porte'] ?? ''); ?></span>
                    </div>
                    <div class="section-body">
                        <div class="row g-3">
                            <div class="col-md-7">
                                <div class="info-label"><?php echo $isPF ? 'Nome completo' : 'Razão Social'; ?></div>
                                <div class="info-value"><?php echo valOuMuted($nomeCliente); ?></div>
                            </div>
                            <div class="col-md-5">
                                <div class="info-label"><?php echo $docLabel; ?></div>
                                <div class="info-value"><?php echo formatDocumento($cliente['documento_principal'] ?? ''); ?></div>
                            </div>
                            <?php if (!$isPF): ?>
                            <div class="col-md-4">
                                <div class="info-label">Porte</div>
                                <div class="info-value"><?php echo formatPorte($cliente['porte'] ?? ''); ?></div>
                            </div>
                            <?php endif; ?>
                            <div class="col-md-8">
                                <div class="info-label">E-mail</div>
                                <div class="info-value">
                                    <?php if (!empty($cliente['email'])): ?>
                                        <a href="mailto:<?php echo htmlspecialchars($cliente['email']); ?>"><?php echo htmlspecialchars($cliente['email']); ?></a>
                                    <?php else: echo '<span class="muted">Não informado</span>'; endif; ?>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-label">Telefone</div>
                                <div class="info-value">
                                    <?php if (!empty($cliente['telefone'])): ?>
                                        <a href="tel:<?php echo preg_replace('/\D/', '', $cliente['telefone']); ?>"><?php echo formatTelefone($cliente['telefone']); ?></a>
                                    <?php else: echo '<span class="muted">Não informado</span>'; endif; ?>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-label"><i class="bi bi-whatsapp text-success"></i> WhatsApp</div>
                                <div class="info-value">
                                    <?php if (!empty($cliente['whatsapp'])): ?>
                                        <a href="<?php echo htmlspecialchars(link_whatsapp($cliente['whatsapp'])); ?>" target="_blank" rel="noopener noreferrer"><?php echo formatTelefone($cliente['whatsapp']); ?></a>
                                    <?php else: echo '<span class="muted">Não informado</span>'; endif; ?>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="info-label">Anotações</div>
                                <div class="info-value"><?php
                                    if (!empty($cliente['anotacoes'])) echo nl2br(htmlspecialchars($cliente['anotacoes']));
                                    else echo '<span class="muted">Sem anotações.</span>';
                                ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sócios -->
                <?php if (!$isPF): ?>
                <div class="section-card s-people">
                    <div class="section-head">
                        <span class="step-num"><?php echo ++$secao; ?></span>
                        <h2>Sócios da Empresa</h2>
                        <span class="head-meta"><strong><?php echo count($socios); ?></strong> <?php echo count($socios) === 1 ? 'sócio cadastrado' : 'sócios cadastrados'; ?></span>
                    </div>
                    <div class="section-body">
                        <?php if (!empty($socios)): ?>
                            <div class="row g-2">
                                <?php foreach ($socios as $socio):
                                    $socioNomeNorm = strtolower(trim(preg_replace('/\s+/', ' ', $socio['nome'] ?? '')));
                                    $socioCpfNorm = preg_replace('/\D/', '', $socio['cpf'] ?? '');
                                    $isRep = ($repNomeNorm && $repCpfNorm && $socioNomeNorm === $repNomeNorm && $socioCpfNorm === $repCpfNorm);
                                ?>
                                    <div class="col-md-6">
                                        <div class="socio-view-card">
                                            <div class="avatar"><?php echo iniciais($socio['nome']); ?></div>
                                            <div class="flex-grow-1">
                                                <div class="name">
                                                    <?php echo htmlspecialchars($socio['nome']); ?>
                                                    <?php if ($isRep): ?>
                                                        <span class="role-chip"><i class="bi bi-person-check-fill"></i> Representante</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="doc">CPF <?php echo formatDocumento($socio['cpf']); ?></div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-block">
                                <i class="bi bi-people"></i>
                                <div class="mt-2">Nenhum sócio cadastrado para esta empresa.</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php endif; ?>

                <!-- Parentes corresponsáveis -->
                <div class="section-card s-people">
                    <div class="section-head">
                        <span class="step-num"><?php echo ++$secao; ?></span>
                        <h2>Parentes corresponsáveis</h2>
                        <span class="head-meta"><strong><?php echo count($parentes); ?></strong> de <?php echo PARENTES_MAX; ?></span>
                    </div>
                    <div class="section-body">
                        <?php if (!empty($parentes)): ?>
                            <div class="row g-2">
                                <?php foreach ($parentes as $parente):
                                    $linkWpp = link_whatsapp($parente['telefone']);
                                    $linkRede = link_instagram($parente['rede_social']);
                                ?>
                                    <div class="col-md-6">
                                        <div class="socio-view-card">
                                            <div class="avatar"><?php echo iniciais($parente['nome']); ?></div>
                                            <div class="flex-grow-1 min-w-0">
                                                <div class="name">
                                                    <?php echo htmlspecialchars($parente['nome']); ?>
                                                    <?php if (!empty($parente['relacao'])): ?>
                                                        <span class="role-chip"><?php echo htmlspecialchars($parente['relacao']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="doc d-flex flex-wrap gap-2 mt-1">
                                                    <?php if ($linkWpp !== ''): ?>
                                                        <a href="<?php echo htmlspecialchars($linkWpp); ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp text-success"></i> <?php echo formatTelefone($parente['telefone']); ?></a>
                                                    <?php elseif (!empty($parente['telefone'])): ?>
                                                        <span><?php echo formatTelefone($parente['telefone']); ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($linkRede !== ''): ?>
                                                        <a href="<?php echo htmlspecialchars($linkRede); ?>" target="_blank" rel="noopener noreferrer" class="text-break"><i class="bi bi-instagram"></i> <?php echo htmlspecialchars($parente['rede_social']); ?></a>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-block">
                                <i class="bi bi-people"></i>
                                <div class="mt-2">Nenhum parente indicado. <a href="form_cliente.php?id=<?php echo (int) $cliente['id']; ?>#parentes_card">Adicionar</a></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Representante -->
                <?php if (!empty($cliente['representante_nome']) || !empty($cliente['representante_cpf'])): ?>
                <div class="section-card s-rep">
                    <div class="section-head">
                        <span class="step-num"><?php echo ++$secao; ?></span>
                        <h2><?php echo $isPF ? 'Dados pessoais' : 'Representante Legal'; ?></h2>
                        <span class="head-meta">Assina os contratos</span>
                    </div>
                    <div class="section-body">
                        <div class="row g-3">
                            <?php if (!$isPF): // na PF nome e CPF já estão em "Dados do Cliente" ?>
                            <div class="col-md-8">
                                <div class="info-label">Nome</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['representante_nome'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-4">
                                <div class="info-label">CPF</div>
                                <div class="info-value"><?php echo formatDocumento($cliente['representante_cpf'] ?? ''); ?></div>
                            </div>
                            <?php endif; ?>
                            <div class="col-md-3">
                                <div class="info-label">RG</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['representante_rg'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="info-label">Nacionalidade</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['representante_nacionalidade'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="info-label">Estado Civil</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['representante_estado_civil'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="info-label">Profissão</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['representante_profissao'] ?? ''); ?></div>
                            </div>
                            <div class="col-12">
                                <div class="info-label">Endereço Completo</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['representante_endereco'] ?? ''); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Endereço -->
                <div class="section-card s-addr">
                    <div class="section-head">
                        <span class="step-num"><?php echo ++$secao; ?></span>
                        <h2><?php echo $isPF ? 'Endereço' : 'Endereço da Empresa'; ?></h2>
                        <span class="head-meta">
                            <?php
                            $cidUf = trim(($cliente['cidade'] ?? '') . ' / ' . ($cliente['estado'] ?? ''), ' /');
                            echo htmlspecialchars($cidUf ?: '—');
                            ?>
                        </span>
                    </div>
                    <div class="section-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <div class="info-label">CEP</div>
                                <div class="info-value"><?php echo valOuMuted(formatCEP($cliente['cep'] ?? '')); ?></div>
                            </div>
                            <div class="col-md-7">
                                <div class="info-label">Logradouro</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['logradouro'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-2">
                                <div class="info-label">Número</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['numero'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-4">
                                <div class="info-label">Complemento</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['complemento'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-4">
                                <div class="info-label">Bairro</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['bairro'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="info-label">Cidade</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['cidade'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-1">
                                <div class="info-label">UF</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['estado'] ?? ''); ?></div>
                            </div>
                            <?php if (!empty($cliente['endereco'])): ?>
                            <div class="col-12">
                                <div class="info-label">Observações</div>
                                <div class="info-value"><?php echo nl2br(htmlspecialchars($cliente['endereco'])); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Bancário -->
                <div class="section-card s-bank">
                    <div class="section-head">
                        <span class="step-num"><?php echo ++$secao; ?></span>
                        <h2>Dados Bancários</h2>
                        <span class="head-meta">
                            <?php
                            $bancoTxt = trim(($cliente['conta_banco'] ?? '') . ' · ' . ($cliente['conta_tipo'] ?? ''), ' ·');
                            echo $bancoTxt ? htmlspecialchars($bancoTxt) : '—';
                            ?>
                        </span>
                    </div>
                    <div class="section-body">
                        <div class="row g-3">
                            <div class="col-md-7">
                                <div class="info-label">Titular</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['conta_titular'] ?: $nomeCliente); ?></div>
                            </div>
                            <div class="col-md-5">
                                <div class="info-label"><?php echo $docLabel; ?> do titular</div>
                                <div class="info-value"><?php echo formatDocumento($cliente['conta_documento'] ?? $cliente['documento_principal'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-4">
                                <div class="info-label">Banco</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['conta_banco'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-2">
                                <div class="info-label">Agência</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['conta_agencia'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="info-label">Conta</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['conta_numero'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="info-label">Tipo</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['conta_tipo'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="info-label">Tipo PIX</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['conta_pix_tipo'] ?? ''); ?></div>
                            </div>
                            <div class="col-md-9">
                                <div class="info-label">Chave PIX</div>
                                <div class="info-value"><?php echo valOuMuted($cliente['conta_pix'] ?? ''); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- ====== RIGHT: sticky panel ====== -->
            <div class="col-xl-4 order-first order-xl-last"><!-- no celular o resumo vem antes dos dados -->
                <div class="sticky-panel">
                    <div class="panel-head">
                        <h3><i class="bi bi-bar-chart-fill"></i> Resumo do Cliente</h3>
                        <span class="badge bg-light text-success">Ativo</span>
                    </div>

                    <!-- Hero: quanto o cliente já deu (ou tirou) de resultado -->
                    <?php // vermelho só se nem recebendo tudo empata; negativo com parcela a receber é capital ainda voltando
                        $heroCls = $t['resultado_previsto'] < 0 ? 'is-neg' : ($t['resultado'] < 0 ? 'is-pend' : ''); ?>
                    <div class="view-hero <?php echo $heroCls; ?>">
                        <div class="label">Resultado até hoje</div>
                        <div class="value"><?php echo ($t['resultado'] < 0 ? '− ' : '') . moedaBR(abs($t['resultado'])); ?></div>
                        <div class="sub">
                            <?php if ($t['n_ops'] === 0): ?>
                                Ainda não operou.
                            <?php else: ?>
                                recebeu <?php echo moedaBR($t['recebido']); ?> <?php echo $t['resultado'] >= 0 ? '(capital + lucro)' : '(capital ainda voltando)'; ?>
                                <br>menos <?php echo moedaBR($t['emprestado']); ?> que emprestou
                                <?php if ($t['falta_receber'] > 0): ?>
                                    <br>se receber os <?php echo moedaBR($t['falta_receber']); ?> que faltam, fecha com <?php echo ($t['resultado_previsto'] >= 0 ? 'lucro de ' : 'prejuízo de ') . moedaBR(abs($t['resultado_previsto'])); ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- KPIs -->
                    <div class="view-kpi-grid">
                        <div class="view-kpi">
                            <div class="k-label">Emprestado</div>
                            <div class="k-value"><?php echo moedaCompact($t['emprestado']); ?></div>
                        </div>
                        <div class="view-kpi">
                            <div class="k-label">Recebido</div>
                            <div class="k-value"><?php echo moedaCompact($t['recebido']); ?></div>
                            <div class="k-sub">capital + lucro</div>
                        </div>
                        <div class="view-kpi <?php echo $t['atrasado'] > 0 ? 'k-bad' : ''; ?>">
                            <div class="k-label">Falta receber</div>
                            <div class="k-value"><?php echo moedaCompact($t['falta_receber']); ?></div>
                            <?php if ($t['atrasado'] > 0): ?><div class="k-sub"><?php echo moedaBR($t['atrasado']); ?> atrasado</div><?php endif; ?>
                        </div>
                        <div class="view-kpi <?php echo $t['perdido'] > 0 ? 'k-bad' : ''; ?>">
                            <div class="k-label">Perdido</div>
                            <div class="k-value"><?php echo moedaCompact($t['perdido']); ?></div>
                        </div>
                        <div class="view-kpi k-good">
                            <div class="k-label">Lucro contratado</div>
                            <div class="k-value"><?php echo moedaCompact($t['lucro_previsto']); ?></div>
                        </div>
                        <div class="view-kpi">
                            <div class="k-label">Operações</div>
                            <div class="k-value"><?php echo $t['n_ops']; ?></div>
                            <div class="k-sub"><?php
                                if ($ultimaDias === null) echo 'nenhuma ainda';
                                elseif ($ultimaDias === 0) echo 'última hoje';
                                elseif ($ultimaDias === 1) echo 'última ontem';
                                else echo 'última há ' . $ultimaDias . ' dias';
                            ?></div>
                        </div>
                    </div>

                    <!-- Quick contacts -->
                    <?php if (!empty($cliente['whatsapp']) || !empty($cliente['telefone']) || !empty($cliente['email'])): ?>
                    <div class="quick-contacts">
                        <?php if (!empty($cliente['whatsapp'])): ?>
                            <a class="contact-chip wapp" href="<?php echo htmlspecialchars(link_whatsapp($cliente['whatsapp'])); ?>" target="_blank" rel="noopener noreferrer">
                                <i class="bi bi-whatsapp"></i> <?php echo formatTelefone($cliente['whatsapp']); ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($cliente['telefone'])): ?>
                            <a class="contact-chip tel" href="tel:<?php echo preg_replace('/\D/', '', $cliente['telefone']); ?>">
                                <i class="bi bi-telephone-fill"></i> <?php echo formatTelefone($cliente['telefone']); ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($cliente['email'])): ?>
                            <a class="contact-chip email" href="mailto:<?php echo htmlspecialchars($cliente['email']); ?>">
                                <i class="bi bi-envelope-fill"></i> <?php echo htmlspecialchars($cliente['email']); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Actions -->
                    <div class="panel-actions">
                        <a href="simulacao.php?cliente_id=<?php echo (int)$cliente['id']; ?>" class="btn btn-primary">
                            <i class="bi bi-calculator-fill"></i> Nova Simulação
                        </a>
                        <?php if ($t['n_ops'] > 0): ?>
                            <a href="<?php echo $urlOperacoes; ?>" class="btn btn-outline-primary"><i class="bi bi-list-ul"></i> Ver operações</a>
                            <a href="<?php echo $urlRecebiveis; ?>" class="btn btn-outline-primary"><i class="bi bi-receipt"></i> Ver parcelas (recebíveis)</a>
                        <?php endif; ?>
                        <a href="form_cliente.php?id=<?php echo (int)$cliente['id']; ?>" class="btn btn-outline-warning">
                            <i class="bi bi-pencil-square"></i> Editar Cadastro
                        </a>
                        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                            <i class="bi bi-printer"></i> Imprimir
                        </button>
                    </div>
                </div>

            </div>

        </div>

    </div>
</body>
</html>
