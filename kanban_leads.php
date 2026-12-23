<?php require_once 'auth_check.php'; ?>
<?php
require_once 'db_connection.php';
require_once 'leads_dados.php';
require_once 'csrf.php';
require_once 'whatsapp_helpers.php';

$hoje = date('Y-m-d');
$leads_por_estagio = array_fill_keys(array_keys(LEAD_ESTAGIOS), []);
$paraHoje = [];
try {
    $sql = "SELECT l.*, u.email AS responsavel_email
            FROM leads l
            LEFT JOIN usuarios u ON l.responsavel_id = u.id
            WHERE l.estagio IN ('" . implode("','", array_keys(LEAD_ESTAGIOS)) . "')
            ORDER BY l.proximo_contato IS NULL, l.proximo_contato, l.data_atualizacao DESC";
    foreach ($pdo->query($sql) as $row) {
        $row['retorno'] = lead_retorno($row['proximo_contato'], $hoje);
        $leads_por_estagio[$row['estagio']][] = $row;
        if ($row['retorno'] && $row['retorno']['situacao'] !== 'futuro') $paraHoje[] = $row;
    }
} catch (PDOException $e) {
    error_log('kanban_leads: ' . $e->getMessage());
    echo "<div class='alert alert-danger'>Erro ao carregar a esteira.</div>";
}
$tot = array_sum(array_map('count', $leads_por_estagio));
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$csrfCampo = csrf_field();
$brl = static fn($v) => 'R$ ' . number_format((float)$v, 0, ',', '.');

/** Etiqueta do próximo contato: atrasado (vermelho), hoje (âmbar) ou a data. */
function retornoPill(?array $r, ?string $data): string {
    if (!$r) return '';
    if ($r['situacao'] === 'atrasado') return '<span class="kb-pill p-danger"><i class="bi bi-alarm"></i> atrasado ' . $r['dias'] . ($r['dias'] === 1 ? ' dia' : ' dias') . '</span>';
    if ($r['situacao'] === 'hoje') return '<span class="kb-pill p-warn"><i class="bi bi-telephone"></i> retorno hoje</span>';
    return '<span class="kb-pill"><i class="bi bi-calendar"></i> ' . date('d/m', strtotime($data)) . '</span>';
}
/** Visita só aparece quando existe (agendada ou feita); sem visita = digital. */
function visitaPill(array $l): string {
    if ($l['visita_realizada_em']) return '<span class="kb-pill p-info"><i class="bi bi-geo-alt-fill"></i> visitou ' . date('d/m', strtotime($l['visita_realizada_em'])) . '</span>';
    if ($l['data_visita_agendada']) return '<span class="kb-pill p-info"><i class="bi bi-geo-alt"></i> visita ' . date('d/m H\hi', strtotime($l['data_visita_agendada'])) . '</span>';
    return '';
}
?>
<?php
$pageTitle = 'Esteira de leads';
require_once 'head.php';
?>
    <style>
        body { font-size: 0.95rem; }
        .view-toggle { display: inline-flex; border: 1px solid var(--border); border-radius: 8px; overflow: hidden; }
        .view-toggle a { padding: 6px 12px; font-size: 0.85rem; color: var(--neutral); text-decoration: none; background: var(--surface); border-right: 1px solid var(--border); }
        .view-toggle a:last-child { border-right: none; }
        .view-toggle a.active { background: var(--info); color: #fff; }

        .hoje-strip { background: var(--surface); border: 1px solid var(--border); border-left: 4px solid var(--warn); border-radius: 12px; padding: 10px 14px; margin-bottom: 14px; display: flex; flex-wrap: wrap; gap: 6px 8px; align-items: center; }
        .hoje-strip.vazio { border-left-color: var(--profit); color: var(--neutral); font-size: .85rem; }
        .hoje-strip .titulo { font-weight: 600; font-size: .88rem; margin-right: 4px; }
        .hoje-strip a { text-decoration: none; }

        .kanban-board { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; align-items: start; }
        @media (max-width: 1200px) { .kanban-board { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 768px)  { .kanban-board { grid-template-columns: minmax(0, 1fr); } }

        .kanban-col { background: var(--surface-2); border: 1px solid var(--border); border-radius: 12px; display: flex; flex-direction: column; min-height: 160px; overflow: hidden; }
        .kanban-col-head { padding: 10px 12px; border-bottom: 1px solid var(--border); background: var(--surface); border-top: 3px solid var(--col-cor); }
        .kanban-col-head .linha1 { display: flex; align-items: center; gap: 6px; }
        .kanban-col-head .col-label { font-weight: 600; font-size: 0.86rem; flex: 1; min-width: 0; }
        .kanban-col-head .col-label i { color: var(--col-cor); }
        .kanban-col-head .col-count { font-size: 0.74rem; color: var(--neutral); background: var(--surface-2); padding: 1px 8px; border-radius: 999px; font-weight: 600; }
        .kanban-col-head .col-soma { font-size: .76rem; color: var(--neutral); margin-top: 2px; font-variant-numeric: tabular-nums; }

        .kanban-cards { padding: 8px; display: flex; flex-direction: column; gap: 8px; min-height: 110px; flex: 1; }
        .kanban-card { background: var(--surface); border: 1px solid var(--border); border-radius: 8px; padding: 9px 10px; cursor: grab; transition: box-shadow 0.15s; min-width: 0; }
        .kanban-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
        .kanban-card:active { cursor: grabbing; }
        .kanban-card.sortable-ghost { opacity: 0.4; background: var(--info-soft); }
        .kanban-card.sortable-drag { box-shadow: 0 8px 24px rgba(0,0,0,0.15); }
        .kanban-card.atrasado { border-left: 3px solid var(--danger); }
        .kanban-card .card-title { font-weight: 600; font-size: 0.86rem; line-height: 1.25; overflow-wrap: anywhere; }
        .kanban-card .card-title a { color: inherit; text-decoration: none; }
        .kanban-card .card-line { font-size: 0.76rem; color: var(--neutral); margin-top: 2px; overflow-wrap: anywhere; }
        .kanban-card .card-pills { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 6px; }
        .kanban-card .card-passo { font-size: .76rem; margin-top: 5px; color: var(--ink, #212529); overflow-wrap: anywhere; }
        .kanban-card .card-foot { display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-top: 6px; font-size: .7rem; color: var(--neutral); }
        .kanban-card .card-foot .origem { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .kanban-card .card-actions { display: inline-flex; gap: 2px; flex-shrink: 0; }
        .kanban-card .card-actions a, .kanban-card .card-actions button {
            width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center;
            color: var(--neutral); background: transparent; border: 0; border-radius: 5px; padding: 0; text-decoration: none; font-size: 0.82rem;
        }
        .kanban-card .card-actions a:hover, .kanban-card .card-actions button:hover { background: var(--surface-2); color: var(--info); }
        .kanban-card .card-actions .danger:hover { color: var(--danger); }
        .kanban-card .card-actions .success { color: var(--profit); }

        .kb-pill { display: inline-flex; align-items: center; gap: 3px; padding: 1px 7px; border-radius: 6px; font-size: 0.7rem; font-weight: 600; background: #eef0f3; color: #4a5560; white-space: nowrap; }
        .kb-pill.p-danger { background: var(--danger-soft); color: var(--danger); }
        .kb-pill.p-warn { background: var(--warn-soft); color: var(--warn); }
        .kb-pill.p-info { background: var(--info-soft); color: var(--info); }
        .kb-pill.p-empr { background: var(--profit-soft); color: #146c43; }
        .kb-pill.p-antecip { background: #efe8fa; color: #6f42c1; }

        .empty-col { font-size: 0.78rem; color: var(--neutral); text-align: center; padding: 18px 8px; opacity: 0.7; border: 1px dashed var(--border); border-radius: 8px; }
        .toast-container { position: fixed; bottom: 56px; right: 20px; z-index: 9999; }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">
        <div class="page-toolbar">
            <div>
                <h1><i class="bi bi-kanban-fill text-info"></i> Esteira de leads <span class="id-pill"><?php echo $tot; ?> em andamento</span></h1>
                <div class="text-muted small mt-1">Arraste o cartão para mudar a etapa.</div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="view-toggle">
                    <a href="listar_leads.php"><i class="bi bi-list-ul"></i> Lista</a>
                    <a href="kanban_leads.php" class="active"><i class="bi bi-kanban"></i> Esteira</a>
                    <a href="relatorio_leads.php"><i class="bi bi-funnel"></i> Funil</a>
                </div>
                <a href="form_lead.php" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i> Novo lead</a>
            </div>
        </div>

        <?php if (($_GET['status'] ?? '') !== '' && trim($_GET['msg'] ?? '') !== ''): ?>
            <div class="alert alert-<?php echo $_GET['status'] === 'success' ? 'success' : 'danger'; ?> py-2"><?php echo $e($_GET['msg']); ?></div>
        <?php endif; ?>

        <?php if ($paraHoje): ?>
            <div class="hoje-strip">
                <span class="titulo"><i class="bi bi-telephone-outbound"></i> Para chamar hoje (<?php echo count($paraHoje); ?>)</span>
                <?php foreach ($paraHoje as $l): ?>
                    <a href="form_lead.php?id=<?php echo (int)$l['id']; ?>" title="<?php echo $e($l['proximo_passo'] ?: 'Sem próximo passo anotado'); ?>">
                        <span class="kb-pill <?php echo $l['retorno']['situacao'] === 'hoje' ? 'p-warn' : 'p-danger'; ?>">
                            <?php echo $e(mb_strimwidth(lead_titulo($l), 0, 28, '…')); ?> · <?php echo $l['retorno']['situacao'] === 'hoje' ? 'hoje' : 'atrasado ' . $l['retorno']['dias'] . 'd'; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php elseif ($tot > 0): ?>
            <div class="hoje-strip vazio"><i class="bi bi-check2-circle text-success"></i> Nenhum retorno atrasado ou marcado para hoje.</div>
        <?php endif; ?>

        <div class="kanban-board">
            <?php foreach (LEAD_ESTAGIOS as $key => [$label, $icon, $cor]): ?>
                <?php $soma = array_sum(array_map(static fn($l) => (float)$l['valor_pretendido'], $leads_por_estagio[$key])); ?>
                <div class="kanban-col" style="--col-cor: <?php echo $cor; ?>;">
                    <div class="kanban-col-head">
                        <div class="linha1">
                            <span class="col-label"><i class="bi <?php echo $icon; ?>"></i> <?php echo $e($label); ?></span>
                            <span class="col-count" data-col-count="<?php echo $key; ?>"><?php echo count($leads_por_estagio[$key]); ?></span>
                        </div>
                        <div class="col-soma" data-col-soma="<?php echo $key; ?>"><?php echo $soma > 0 ? $brl($soma) . ' em jogo' : '&nbsp;'; ?></div>
                    </div>
                    <div class="kanban-cards" data-estagio="<?php echo $key; ?>">
                        <?php foreach ($leads_por_estagio[$key] as $lead): ?>
                            <?php $canal = lead_canal_rotulo($lead['canal']); ?>
                            <div class="kanban-card<?php echo ($lead['retorno']['situacao'] ?? '') === 'atrasado' ? ' atrasado' : ''; ?>" data-id="<?php echo (int)$lead['id']; ?>" data-valor="<?php echo (float)$lead['valor_pretendido']; ?>">
                                <div class="card-title"><a href="form_lead.php?id=<?php echo (int)$lead['id']; ?>"><?php echo $e(lead_titulo($lead)); ?></a></div>
                                <?php if ($sub = lead_subtitulo($lead)): ?><div class="card-line"><i class="bi bi-person"></i> <?php echo $e($sub); ?></div><?php endif; ?>
                                <?php if (!empty($lead['telefone'])): ?>
                                    <div class="card-line"><a href="<?php echo $e(link_whatsapp($lead['telefone'])); ?>" target="_blank" rel="noopener" class="text-decoration-none text-success"><i class="bi bi-whatsapp"></i> <?php echo $e(telefone_formatado($lead['telefone'])); ?></a></div>
                                <?php endif; ?>
                                <div class="card-pills">
                                    <?php if ($lead['tipo_operacao']): ?>
                                        <span class="kb-pill <?php echo $lead['tipo_operacao'] === 'emprestimo' ? 'p-empr' : 'p-antecip'; ?>"><?php echo LEAD_TIPOS_OPERACAO[$lead['tipo_operacao']]; ?><?php echo $lead['valor_pretendido'] ? ' ' . $brl($lead['valor_pretendido']) : ''; ?></span>
                                    <?php elseif ($lead['valor_pretendido']): ?>
                                        <span class="kb-pill"><?php echo $brl($lead['valor_pretendido']); ?></span>
                                    <?php endif; ?>
                                    <?php echo retornoPill($lead['retorno'], $lead['proximo_contato']); ?>
                                    <?php echo visitaPill($lead); ?>
                                </div>
                                <?php if ($lead['proximo_passo']): ?><div class="card-passo"><i class="bi bi-arrow-return-right text-muted"></i> <?php echo $e($lead['proximo_passo']); ?></div><?php endif; ?>
                                <div class="card-foot">
                                    <span class="origem"><?php echo $e(implode(' · ', array_filter([$canal, $lead['responsavel_email']]))); ?></span>
                                    <span class="card-actions">
                                        <?php if ($key === 'aprovado' && empty($lead['cliente_id'])): ?>
                                            <form method="POST" action="converter_lead.php" class="d-inline-flex m-0"><?php echo $csrfCampo; ?><input type="hidden" name="id" value="<?php echo (int)$lead['id']; ?>">
                                                <button type="submit" class="success" title="Virar cliente" aria-label="Virar cliente" data-confirm="Criar o cadastro de cliente a partir deste lead?" data-confirm-title="Virar cliente"><i class="bi bi-person-check-fill"></i></button></form>
                                        <?php endif; ?>
                                        <a href="form_lead.php?id=<?php echo (int)$lead['id']; ?>" title="Editar" aria-label="Editar"><i class="bi bi-pencil"></i></a>
                                        <button type="button" class="danger btn-arquivar" data-id="<?php echo (int)$lead['id']; ?>" data-titulo="<?php echo $e(lead_titulo($lead)); ?>" title="Marcar como perdido" aria-label="Marcar como perdido"><i class="bi bi-x-circle"></i></button>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($leads_por_estagio[$key])): ?>
                            <div class="empty-col" data-empty="<?php echo $key; ?>">Arraste leads para cá</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php require 'modal_perda_lead.php'; ?>
    <div class="toast-container" id="toastContainer"></div>

    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js" defer></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const brl = v => 'R$ ' + Math.round(v).toLocaleString('pt-BR');
        function showToast(msg, type) {
            const el = document.createElement('div');
            el.className = `toast align-items-center text-white ${type === 'error' ? 'bg-danger' : 'bg-success'} border-0 show`;
            el.innerHTML = '<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
            el.querySelector('.toast-body').textContent = msg;
            document.getElementById('toastContainer').appendChild(el);
            setTimeout(() => el.remove(), 3500);
        }
        function atualizarContagens() {
            document.querySelectorAll('.kanban-cards').forEach(col => {
                const key = col.dataset.estagio;
                const cards = col.querySelectorAll('.kanban-card');
                const soma = [...cards].reduce((s, c) => s + Number(c.dataset.valor || 0), 0);
                document.querySelector(`[data-col-count="${key}"]`).textContent = cards.length;
                document.querySelector(`[data-col-soma="${key}"]`).innerHTML = soma > 0 ? brl(soma) + ' em jogo' : '&nbsp;';
                let empty = col.querySelector('[data-empty]');
                if (!empty && cards.length === 0) {
                    empty = Object.assign(document.createElement('div'), { className: 'empty-col', textContent: 'Arraste leads para cá' });
                    empty.dataset.empty = key;
                    col.appendChild(empty);
                }
                if (empty) empty.style.display = cards.length === 0 ? '' : 'none';
            });
        }
        document.querySelectorAll('.kanban-cards').forEach(col => {
            new Sortable(col, {
                group: 'leads', animation: 150, ghostClass: 'sortable-ghost', dragClass: 'sortable-drag',
                draggable: '.kanban-card', delay: 200, delayOnTouchOnly: true, // no celular, toque rápido rola a tela
                onEnd: async (evt) => {
                    if (evt.from === evt.to) return;
                    const fd = new FormData();
                    fd.append('id', evt.item.dataset.id);
                    fd.append('estagio', evt.to.dataset.estagio);
                    fd.append('csrf_token', csrf);
                    try {
                        const res = await fetch('atualizar_estagio_lead.php', { method: 'POST', body: fd });
                        const data = await res.json();
                        if (!data.ok) throw new Error(data.error || 'Erro');
                        showToast('Etapa atualizada', 'success');
                    } catch (e) {
                        showToast('Erro: ' + e.message, 'error');
                        evt.from.insertBefore(evt.item, evt.from.children[evt.oldIndex] || null);
                    }
                    atualizarContagens();
                }
            });
        });
    });
    </script>
</body>
</html>
