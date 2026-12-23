<?php require_once 'auth_check.php'; ?>
<?php
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'leads_dados.php';
require_once 'whatsapp_helpers.php';

$pageTitle = 'Novo lead';
$lead = [
    'id' => null, 'tipo_pessoa' => 'FISICA', 'empresa' => '', 'nome_contato' => '', 'documento' => '', 'telefone' => '',
    'tipo_operacao' => null, 'valor_pretendido' => null, 'prazo_meses' => null,
    'canal' => null, 'indicado_por_cliente_id' => null, 'canal_detalhe' => '',
    'estagio' => 'novo', 'responsavel_id' => $_SESSION['user_id'] ?? null, 'proximo_contato' => '', 'proximo_passo' => '',
    'data_visita_agendada' => '', 'visita_realizada_em' => '', 'visita_por_id' => null, 'observacoes' => '',
    'data_cadastro' => null, 'motivo_perda' => null, 'cliente_id' => null,
];
$editMode = false;
$historico = [];
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $editMode = true;
    $pageTitle = 'Editar lead';
    try {
        $stmt = $pdo->prepare('SELECT * FROM leads WHERE id = :id');
        $stmt->execute([':id' => (int)$_GET['id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            header('Location: listar_leads.php?status=error&msg=' . urlencode('Lead não encontrado.'));
            exit;
        }
        $lead = array_merge($lead, $row);
        $stmtH = $pdo->prepare('SELECT h.estagio_de, h.estagio_para, h.observacao, h.data_evento, u.email
                                FROM leads_historico h LEFT JOIN usuarios u ON u.id = h.usuario_id
                                WHERE h.lead_id = :id ORDER BY h.data_evento DESC, h.id DESC LIMIT 8');
        $stmtH->execute([':id' => (int)$lead['id']]);
        $historico = $stmtH->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('form_lead: ' . $e->getMessage());
        die('Erro ao carregar lead.');
    }
}
// Volta de erro de validação: reaproveita o que a pessoa digitou.
if (!empty($_SESSION['lead_form_old'])) {
    $lead = array_merge($lead, array_intersect_key($_SESSION['lead_form_old'], $lead));
    $lead['teve_visita'] = !empty($_SESSION['lead_form_old']['teve_visita']);
    unset($_SESSION['lead_form_old']);
}
$lead['data_visita_agendada'] = $lead['data_visita_agendada'] ? str_replace(' ', 'T', substr($lead['data_visita_agendada'], 0, 16)) : '';
$teveVisita = $lead['teve_visita'] ?? ($lead['data_visita_agendada'] || $lead['visita_realizada_em']);
$isPF = $lead['tipo_pessoa'] !== 'JURIDICA';

try {
    $usuarios = $pdo->query('SELECT id, email FROM usuarios ORDER BY email')->fetchAll(PDO::FETCH_ASSOC);
    $clientes = $pdo->query("SELECT id, COALESCE(NULLIF(empresa, ''), nome) AS nome FROM clientes ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('form_lead listas: ' . $e->getMessage());
    $usuarios = $clientes = [];
}

$alertStatus = $_GET['status'] ?? '';
$alertMessage = trim($_GET['msg'] ?? '');
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$sel = static fn($a, $b) => (string)$a === (string)$b ? 'selected' : '';
$chk = static fn($a, $b) => (string)$a === (string)$b ? 'checked' : '';
$valorBr = $lead['valor_pretendido'] !== null && $lead['valor_pretendido'] !== ''
    ? (is_numeric($lead['valor_pretendido']) ? number_format((float)$lead['valor_pretendido'], 2, ',', '') : $lead['valor_pretendido']) : ''; // a máscara agrupa o milhar
$retorno = lead_retorno($lead['proximo_contato'] ?: null, date('Y-m-d'));

$headExtra = <<<CSS
<style>
    .lead-form .section-card .section-head .step-num { background: var(--app-info); }
    .lead-form .lbl { font-size: .74rem; text-transform: uppercase; letter-spacing: .04em; color: var(--app-neutral); font-weight: 600; margin-bottom: 4px; display: block; }
    .lead-form .head-sub { font-size: .78rem; color: var(--app-neutral); font-weight: 400; }
    .lead-form .btn-group .btn { white-space: nowrap; }
    .lead-form .linha-tempo { list-style: none; padding: 0; margin: 0; font-size: .8rem; }
    .lead-form .linha-tempo li { padding: 6px 0; border-bottom: 1px solid var(--app-border); }
    .lead-form .linha-tempo li:last-child { border-bottom: 0; }
    .lead-form .linha-tempo small { color: var(--app-neutral); display: block; }
    .lead-form .barra-salvar { position: sticky; bottom: 44px; background: var(--app-page-bg); padding: 10px 0; z-index: 5; }
</style>
CSS;
require_once 'head.php';
?>
    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width lead-form">
        <div class="page-toolbar">
            <h1><i class="bi bi-person-plus-fill text-info"></i> <?php echo $editMode ? $e(lead_titulo($lead)) : 'Novo lead'; ?></h1>
            <a href="kanban_leads.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Voltar</a>
        </div>
        <?php if ($alertStatus === 'error' && $alertMessage !== ''): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill"></i> <?php echo $e($alertMessage); ?></div>
        <?php endif; ?>
        <?php if ($lead['estagio'] === 'perdido' && $lead['motivo_perda']): ?>
            <div class="alert alert-secondary"><i class="bi bi-x-circle"></i> Perdido: <?php echo $e($lead['motivo_perda']); ?></div>
        <?php endif; ?>

        <form method="POST" action="salvar_lead.php" autocomplete="off" id="formLead">
            <?php echo csrf_field(); ?>
            <?php if ($editMode): ?><input type="hidden" name="id" value="<?php echo (int)$lead['id']; ?>"><?php endif; ?>
            <div class="row g-3">
                <div class="col-lg-8">
                    <section class="section-card">
                        <div class="section-head"><span class="step-num">1</span><h2>Quem é <span class="head-sub d-block">Pessoa física ou empresa. Com CPF/CNPJ ou telefone o sistema avisa se já é cliente.</span></h2></div>
                        <div class="section-body row g-3">
                            <div class="col-12">
                                <div class="btn-group w-100" role="group" aria-label="Tipo de pessoa">
                                    <input type="radio" class="btn-check" name="tipo_pessoa" id="tp_pf" value="FISICA" <?php echo $isPF ? 'checked' : ''; ?>>
                                    <label class="btn btn-outline-primary" for="tp_pf"><i class="bi bi-person"></i> Pessoa física</label>
                                    <input type="radio" class="btn-check" name="tipo_pessoa" id="tp_pj" value="JURIDICA" <?php echo $isPF ? '' : 'checked'; ?>>
                                    <label class="btn btn-outline-primary" for="tp_pj"><i class="bi bi-building"></i> Empresa</label>
                                </div>
                            </div>
                            <div class="col-md-7 so-pj">
                                <label class="lbl" for="empresa">Nome da empresa *</label>
                                <input type="text" id="empresa" name="empresa" class="form-control" value="<?php echo $e($lead['empresa']); ?>" placeholder="Ex.: Padaria Pão Dourado Ltda">
                            </div>
                            <div class="col-md-5 so-pj">
                                <label class="lbl" for="doc_pj">CNPJ</label>
                                <input type="text" id="doc_pj" class="form-control doc-input" inputmode="numeric" placeholder="00.000.000/0000-00">
                            </div>
                            <div class="col-md-7">
                                <label class="lbl" for="nome_contato"><span class="so-pf">Nome completo *</span><span class="so-pj">Nome do contato *</span></label>
                                <input type="text" id="nome_contato" name="nome_contato" class="form-control" required value="<?php echo $e($lead['nome_contato']); ?>">
                            </div>
                            <div class="col-md-5 so-pf">
                                <label class="lbl" for="doc_pf">CPF</label>
                                <input type="text" id="doc_pf" class="form-control doc-input" inputmode="numeric" placeholder="000.000.000-00">
                            </div>
                            <input type="hidden" name="documento" id="documento" value="<?php echo $e($lead['documento']); ?>">
                            <div class="col-md-5">
                                <label class="lbl" for="telefone">WhatsApp</label>
                                <input type="tel" id="telefone" name="telefone" class="form-control" value="<?php echo $e(telefone_formatado($lead['telefone'])); ?>" placeholder="(65) 99999-9999">
                            </div>
                            <div class="col-12" id="avisoDuplicado" hidden></div>
                        </div>
                    </section>

                    <section class="section-card">
                        <div class="section-head"><span class="step-num">2</span><h2>O que procura <span class="head-sub d-block">Produto e quanto — a esteira soma o valor de cada etapa.</span></h2></div>
                        <div class="section-body row g-3">
                            <div class="col-md-6">
                                <span class="lbl" id="rot-tipo">Produto</span>
                                <div class="btn-group w-100" role="group" aria-labelledby="rot-tipo">
                                    <?php foreach (LEAD_TIPOS_OPERACAO as $valor => $rotulo): ?>
                                        <input type="radio" class="btn-check" name="tipo_operacao" id="tipo_<?php echo $valor; ?>" value="<?php echo $valor; ?>" <?php echo $chk($lead['tipo_operacao'], $valor); ?>>
                                        <label class="btn btn-outline-primary" for="tipo_<?php echo $valor; ?>"><i class="bi <?php echo $valor === 'emprestimo' ? 'bi-cash-coin' : 'bi-arrow-return-left'; ?>"></i> <?php echo $rotulo; ?></label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-7 col-md-3">
                                <label class="lbl" for="valor_pretendido">Valor pretendido</label>
                                <div class="input-group"><span class="input-group-text">R$</span>
                                    <input type="text" id="valor_pretendido" name="valor_pretendido" class="form-control text-end" inputmode="decimal" value="<?php echo $e($valorBr); ?>" placeholder="5.000,00"></div>
                            </div>
                            <div class="col-5 col-md-3">
                                <label class="lbl" for="prazo_meses">Prazo</label>
                                <div class="input-group"><input type="number" id="prazo_meses" name="prazo_meses" class="form-control" min="1" max="<?php echo LEAD_PRAZO_MAX_MESES; ?>" value="<?php echo $e($lead['prazo_meses']); ?>" placeholder="10"><span class="input-group-text">meses</span></div>
                            </div>
                        </div>
                    </section>

                    <section class="section-card">
                        <div class="section-head"><span class="step-num">3</span><h2>Observações</h2></div>
                        <div class="section-body">
                            <textarea name="observacoes" class="form-control" rows="4" aria-label="Observações" placeholder="Ex.: motorista de app, renda de uns R$ 4 mil, pediu simulação em 10x."><?php echo $e($lead['observacoes']); ?></textarea>
                        </div>
                    </section>
                </div>

                <div class="col-lg-4">
                    <section class="section-card">
                        <div class="section-head"><span class="step-num"><i class="bi bi-signpost-2"></i></span><h2>Andamento <span class="head-sub d-block">Onde está e qual o próximo passo.</span></h2></div>
                        <div class="section-body row g-3">
                            <div class="col-12">
                                <label class="lbl" for="estagio">Estágio</label>
                                <select id="estagio" name="estagio" class="form-select">
                                    <?php foreach (LEAD_ESTAGIOS as $k => [$rotulo]): ?>
                                        <option value="<?php echo $k; ?>" <?php echo $sel($lead['estagio'], $k); ?>><?php echo $rotulo; ?></option>
                                    <?php endforeach; ?>
                                    <?php if (isset(LEAD_ESTAGIOS_FINAIS[$lead['estagio']])): ?>
                                        <option value="<?php echo $e($lead['estagio']); ?>" selected><?php echo LEAD_ESTAGIOS_FINAIS[$lead['estagio']]; ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="lbl" for="responsavel_id">Responsável</label>
                                <select id="responsavel_id" name="responsavel_id" class="form-select">
                                    <option value="">Sem responsável</option>
                                    <?php foreach ($usuarios as $u): ?>
                                        <option value="<?php echo (int)$u['id']; ?>" <?php echo $sel($lead['responsavel_id'], $u['id']); ?>><?php echo $e($u['email']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="lbl" for="proximo_contato">Próximo contato
                                    <?php if ($retorno && $retorno['situacao'] !== 'futuro'): ?>
                                        <span class="badge <?php echo $retorno['situacao'] === 'hoje' ? 'text-bg-warning' : 'text-bg-danger'; ?> ms-1"><?php echo $retorno['situacao'] === 'hoje' ? 'hoje' : 'atrasado'; ?></span>
                                    <?php endif; ?></label>
                                <input type="date" id="proximo_contato" name="proximo_contato" class="form-control" value="<?php echo $e($lead['proximo_contato']); ?>">
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <?php foreach ([1 => 'Amanhã', 3 => '+3 dias', 7 => '+1 semana'] as $dias => $rot): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 btn-data" data-dias="<?php echo $dias; ?>"><?php echo $rot; ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="lbl" for="proximo_passo">O que fazer</label>
                                <input type="text" id="proximo_passo" name="proximo_passo" class="form-control" maxlength="<?php echo LEAD_PASSO_MAX; ?>" value="<?php echo $e($lead['proximo_passo']); ?>" placeholder="Ex.: mandar simulação em 10x">
                            </div>
                        </div>
                    </section>

                    <section class="section-card">
                        <div class="section-head"><span class="step-num"><i class="bi bi-compass"></i></span><h2>De onde veio</h2></div>
                        <div class="section-body row g-3">
                            <div class="col-12">
                                <label class="lbl" for="canal">Canal</label>
                                <select id="canal" name="canal" class="form-select">
                                    <option value="">Não informado</option>
                                    <?php foreach (LEAD_CANAIS as $k => [$rotulo]): ?>
                                        <option value="<?php echo $k; ?>" <?php echo $sel($lead['canal'], $k); ?>><?php echo $rotulo; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 canal-indicacao">
                                <label class="lbl" for="indicado_por_cliente_id">Cliente que indicou</label>
                                <select id="indicado_por_cliente_id" name="indicado_por_cliente_id" class="form-select">
                                    <option value="">Não é cliente / não sei</option>
                                    <?php foreach ($clientes as $c): ?>
                                        <option value="<?php echo (int)$c['id']; ?>" <?php echo $sel($lead['indicado_por_cliente_id'], $c['id']); ?>><?php echo $e($c['nome']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 canal-detalhe">
                                <label class="lbl" for="canal_detalhe"><span class="canal-indicacao">Ou nome de quem indicou</span><span class="canal-parceiro">Qual parceiro</span><span class="canal-outro">Qual</span></label>
                                <input type="text" id="canal_detalhe" name="canal_detalhe" class="form-control" maxlength="120" value="<?php echo $e($lead['canal_detalhe']); ?>">
                            </div>
                        </div>
                    </section>

                    <section class="section-card">
                        <div class="section-head"><span class="step-num"><i class="bi bi-geo-alt"></i></span><h2>Visita</h2></div>
                        <div class="section-body row g-3">
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="teve_visita" name="teve_visita" value="1" <?php echo $teveVisita ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="teve_visita">Teve ou vai ter visita presencial</label>
                                </div>
                                <div class="form-text" id="textoDigital"><i class="bi bi-laptop"></i> Desligado = processo 100% digital.</div>
                            </div>
                            <div class="col-12 campo-visita">
                                <label class="lbl" for="data_visita_agendada">Agendada para</label>
                                <input type="datetime-local" id="data_visita_agendada" name="data_visita_agendada" class="form-control" value="<?php echo $e($lead['data_visita_agendada']); ?>">
                            </div>
                            <div class="col-6 campo-visita">
                                <label class="lbl" for="visita_realizada_em">Feita em</label>
                                <input type="date" id="visita_realizada_em" name="visita_realizada_em" class="form-control" value="<?php echo $e($lead['visita_realizada_em']); ?>">
                            </div>
                            <div class="col-6 campo-visita">
                                <label class="lbl" for="visita_por_id">Quem foi</label>
                                <select id="visita_por_id" name="visita_por_id" class="form-select">
                                    <option value="">—</option>
                                    <?php foreach ($usuarios as $u): ?>
                                        <option value="<?php echo (int)$u['id']; ?>" <?php echo $sel($lead['visita_por_id'], $u['id']); ?>><?php echo $e($u['email']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </section>

                    <?php if ($historico): ?>
                    <section class="section-card">
                        <div class="section-head"><span class="step-num"><i class="bi bi-clock-history"></i></span><h2>Linha do tempo</h2></div>
                        <div class="section-body">
                            <ul class="linha-tempo">
                                <?php foreach ($historico as $h): ?>
                                    <li>
                                        <?php if ($h['observacao'] && $h['estagio_de'] === $h['estagio_para']): ?>
                                            <?php echo $e($h['observacao']); ?>
                                        <?php elseif ($h['estagio_de']): ?>
                                            <?php echo $e(lead_estagio_label($h['estagio_de'])); ?> → <strong><?php echo $e(lead_estagio_label($h['estagio_para'])); ?></strong>
                                            <?php if ($h['observacao']): ?><br><?php echo $e($h['observacao']); ?><?php endif; ?>
                                        <?php else: ?>
                                            <?php echo $e($h['observacao'] ?: 'Lead criado'); ?> em <strong><?php echo $e(lead_estagio_label($h['estagio_para'])); ?></strong>
                                        <?php endif; ?>
                                        <small><?php echo date('d/m/Y H:i', strtotime($h['data_evento'])); ?><?php echo $h['email'] ? ' · ' . $e($h['email']) : ''; ?></small>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </section>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex justify-content-between barra-salvar border-top">
                <a href="kanban_leads.php" class="btn btn-outline-secondary">Cancelar</a>
                <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> <?php echo $editMode ? 'Salvar alterações' : 'Cadastrar lead'; ?></button>
            </div>
        </form>
    </div>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.inputmask/5.0.9/jquery.inputmask.min.js" defer></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const $ = window.jQuery;
        const form = document.getElementById('formLead');
        const doc = document.getElementById('documento');
        const pf = () => document.getElementById('tp_pf').checked;
        const docInput = () => document.getElementById(pf() ? 'doc_pf' : 'doc_pj');
        const mostrar = (sel, on) => document.querySelectorAll(sel).forEach(el => { el.hidden = !on; });

        // O documento salvo vai para o campo do tipo atual (antes da máscara, que formata o valor).
        if (doc.value) docInput().value = doc.value;
        $('#telefone').inputmask({ mask: '(99) 9999[9]-9999', greedy: false, clearIncomplete: true, placeholder: '_' });
        $('#doc_pf').inputmask('999.999.999-99', { clearIncomplete: true, placeholder: '_' });
        $('#doc_pj').inputmask('99.999.999/9999-99', { clearIncomplete: true, placeholder: '_' });
        $('#valor_pretendido').inputmask('numeric', { radixPoint: ',', groupSeparator: '.', digits: 2, digitsOptional: false, rightAlign: false });

        function syncTipo() {
            mostrar('.so-pf', pf());
            mostrar('.so-pj', !pf());
            document.getElementById('empresa').required = !pf();
        }
        function syncCanal() {
            const c = document.getElementById('canal').value;
            mostrar('.canal-indicacao', c === 'indicacao');
            mostrar('.canal-parceiro', c === 'parceiro');
            mostrar('.canal-outro', c === 'outro');
            mostrar('.canal-detalhe', ['indicacao', 'parceiro', 'outro'].includes(c));
        }
        function syncVisita() {
            const on = document.getElementById('teve_visita').checked;
            mostrar('.campo-visita', on);
            document.getElementById('textoDigital').hidden = on;
        }
        document.querySelectorAll('input[name="tipo_pessoa"]').forEach(r => r.addEventListener('change', () => { syncTipo(); checarDuplicado(); }));
        document.getElementById('canal').addEventListener('change', syncCanal);
        document.getElementById('teve_visita').addEventListener('change', syncVisita);
        syncTipo(); syncCanal(); syncVisita();

        document.querySelectorAll('.btn-data').forEach(b => b.addEventListener('click', () => {
            const d = new Date();
            d.setDate(d.getDate() + Number(b.dataset.dias));
            document.getElementById('proximo_contato').value = d.toLocaleDateString('sv-SE');
        }));

        // Aviso de cadastro repetido: mesmo CPF/CNPJ ou telefone em cliente ou outro lead.
        const aviso = document.getElementById('avisoDuplicado');
        async function checarDuplicado() {
            const params = new URLSearchParams({ doc: docInput().value.replace(/\D/g, ''), tel: document.getElementById('telefone').value.replace(/\D/g, ''), id: '<?php echo (int)$lead['id']; ?>' });
            if (!params.get('doc') && params.get('tel').length < 10) { aviso.hidden = true; return; }
            try {
                const r = await fetch('lead_duplicado.php?' + params);
                const lista = (await r.json()).achados || [];
                aviso.hidden = lista.length === 0;
                aviso.innerHTML = lista.length ? '<div class="alert alert-warning py-2 mb-0 small"><i class="bi bi-exclamation-triangle"></i> Já existe: '
                    + lista.map(a => `<a href="${a.url}" target="_blank" rel="noopener">${a.rotulo}</a>`).join(' · ') + '</div>' : '';
            } catch (err) { aviso.hidden = true; }
        }
        ['doc_pf', 'doc_pj', 'telefone'].forEach(id => document.getElementById(id).addEventListener('blur', checarDuplicado));

        form.addEventListener('submit', () => { doc.value = docInput().value.replace(/\D/g, ''); });
    });
    </script>
</body>
</html>
