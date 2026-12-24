<?php require_once 'auth_check.php'; ?>
<?php
// Configurações > Linha do WhatsApp (Z-API): número conectado, troca de instância/token/Client-Token e teste.
// A Z-API sempre envia pelo número conectado na instância; o "número da linha" serve para conferir.
// Portado de DanilinhoCred painel/paginas/dispositivos.php
require_once 'csrf.php';
require_once 'integracoes.php';
require_once 'whatsapp_linha.php';
require_once 'whatsapp_log.php';
require_once 'db_connection.php';

$cfg = config_integracoes();

// Log de envios: filtro por tipo (ou só falhas) feito aqui, as contagens saem de tudo.
$envios = whatsapp_log_buscar($pdo);
$falhou = static fn(array $e): bool => $e['tipo'] !== 'manual' && (int) $e['http_code'] !== 200;
$contagem = array_count_values(array_column($envios, 'tipo'));
$contagem['falhas'] = count(array_filter($envios, $falhou));
$filtroLog = (string) ($_GET['tipo'] ?? '');
$enviosVisiveis = $filtroLog === '' ? $envios : array_filter($envios, static fn($e) => $filtroLog === 'falhas' ? $falhou($e) : $e['tipo'] === $filtroLog);
$numeroLinha = telefone_formatado(preg_replace('/^55(?=\d{10,11}$)/', '', (string) $cfg['zapi_numero_linha']));
$pageTitle = 'Linha do WhatsApp';
require_once 'head.php';
?>
<style>
    .wa-linha { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; padding: 8px 0; border-top: 1px solid var(--app-border); }
    .wa-linha span:first-child { color: var(--app-neutral); }
    .wa-linha span:last-child { font-weight: 600; word-break: break-all; text-align: right; }
    .wa-msg { margin-top: 10px; font-size: .9rem; }
    /* Log: cartão no celular, linha em grade no computador */
    .wa-log-item { display: grid; gap: 4px 12px; padding: 10px 0; border-top: 1px solid var(--app-border); }
    .wa-log-item:first-child { border-top: 0; }
    .wa-log-topo { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .wa-log-quem { overflow-wrap: anywhere; }
    .wa-log-item details summary { cursor: pointer; color: var(--app-info); font-size: .85rem; }
    .wa-log-item pre { white-space: pre-wrap; overflow-wrap: anywhere; font-family: inherit; font-size: .85rem; background: var(--app-surface-2);
                       border: 1px solid var(--app-border); border-radius: 8px; padding: 10px; margin: 6px 0 0; }
    @media (min-width: 992px) {
        .wa-log-item { grid-template-columns: 300px 1fr 150px; align-items: start; }
        .wa-log-item details { grid-column: 1 / -1; }
    }
</style>

<div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">
    <div class="page-toolbar">
        <div>
            <h1><i class="bi bi-whatsapp text-success"></i> Linha do WhatsApp</h1>
            <div class="text-muted small mt-1">Número usado nos avisos de cobrança e recibos (Z-API), e o log do que foi enviado.</div>
        </div>
        <a href="config.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Configurações</a>
    </div>

    <div class="row g-4">
        <!-- Lateral (no celular vem primeiro): o que está valendo agora + teste -->
        <div class="col-xl-4 order-xl-2">
            <div class="section-card">
                <div class="section-head"><h2><i class="bi bi-broadcast"></i> Linha em uso</h2><span class="head-meta">o que a Z-API diz agora</span></div>
                <div class="section-body">
                    <div id="wa-status"><span class="badge text-bg-secondary">Consultando…</span></div>
                    <div class="wa-linha mt-2"><span>Conectado</span><span id="wa-telefone">—</span></div>
                    <div class="wa-linha"><span>Nome no WhatsApp</span><span id="wa-nome">—</span></div>
                    <div class="wa-linha"><span>Número da linha</span><span id="wa-esperado">—</span></div>
                    <div id="wa-alerta-numero" class="alert alert-warning small py-2 mt-2 mb-0" hidden></div>
                    <button type="button" class="btn btn-outline-secondary btn-sm mt-3" id="wa-atualizar"><i class="bi bi-arrow-clockwise"></i> Atualizar</button>
                </div>
            </div>

            <div class="section-card">
                <div class="section-head"><h2><i class="bi bi-send"></i> Mensagem de teste</h2></div>
                <div class="section-body">
                    <form id="form-wa-teste">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="acao" value="testar">
                        <label class="form-label-strong" for="wa_teste_telefone">Telefone que vai receber</label>
                        <input type="tel" class="form-control" id="wa_teste_telefone" name="telefone" placeholder="(19) 99999-8888" required>
                        <div class="field-hint">Envia de verdade, pela linha em uso.</div>
                        <button type="submit" class="btn btn-success mt-2"><i class="bi bi-whatsapp"></i> Enviar teste</button>
                        <div id="wa-msg-teste" class="wa-msg" role="status"></div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Principal: trocar a linha -->
        <div class="col-xl-8 order-xl-1">
            <div class="section-card">
                <div class="section-head"><h2>Trocar a linha</h2><span class="head-meta">testa antes de salvar</span></div>
                <div class="section-body">
                    <p class="text-muted small">Cole os dados da instância da Z-API. Antes de salvar, o sistema testa se a Z-API aceita; se não aceitar, nada muda.</p>
                    <form id="form-wa-linha" autocomplete="off">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="acao" value="salvar">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label-strong" for="wa_numero">Número da linha</label>
                                <input type="tel" class="form-control" id="wa_numero" name="numero_linha" placeholder="(19) 99004-8385" value="<?php echo htmlspecialchars($numeroLinha); ?>">
                                <div class="field-hint">Número que deve estar conectado. Se a Z-API mostrar outro, a tela avisa.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-strong" for="wa_instancia">ID da instância</label>
                                <input type="text" class="form-control" id="wa_instancia" name="instancia" placeholder="Ex.: 3F43480…" value="<?php echo htmlspecialchars((string) $cfg['zapi_instancia']); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-strong" for="wa_token">Token da instância</label>
                                <input type="password" class="form-control" id="wa_token" name="token" autocomplete="new-password"
                                       placeholder="<?php echo $cfg['zapi_token'] !== '' ? 'Em branco mantém o atual (' . htmlspecialchars(whatsapp_final_token($cfg['zapi_token'])) . ')' : 'Token da instância'; ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-strong" for="wa_client_token">Client-Token (segurança da conta)</label>
                                <input type="password" class="form-control" id="wa_client_token" name="client_token" autocomplete="new-password"
                                       placeholder="<?php echo $cfg['zapi_client_token'] !== '' ? 'Em branco mantém o atual (' . htmlspecialchars(whatsapp_final_token($cfg['zapi_client_token'])) . ')' : 'Opcional'; ?>">
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" id="wa_limpar_ct" name="limpar_client_token" value="1">
                                    <label class="form-check-label small" for="wa_limpar_ct">Remover o Client-Token (a conta não usa)</label>
                                </div>
                            </div>
                        </div>
                        <p class="text-muted small mt-3 mb-3">
                            <i class="bi bi-info-circle"></i>
                            No painel da Z-API: <b>Instâncias</b> → sua instância (ID e token); <b>Segurança</b> → token de segurança da conta (Client-Token).
                            Trocou só o celular na mesma instância? Basta ler o QR Code no painel da Z-API e ajustar o número aqui.
                        </p>
                        <button type="submit" class="btn btn-primary" data-no-loading><i class="bi bi-check2-circle"></i> Testar e salvar</button>
                        <div id="wa-msg-linha" class="wa-msg" role="status"></div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Log de envios: tudo que saiu pelo WhatsApp nos últimos 30 dias -->
    <div class="section-card mt-4" id="log">
        <div class="section-head">
            <h2><i class="bi bi-clock-history"></i> Log de envios</h2>
            <span class="head-meta">últimos <?php echo WHATSAPP_LOG_DIAS; ?> dias</span>
        </div>
        <div class="painel-filtros">
            <div class="filtro-linha">
                <span class="rot">Mostrar</span>
                <div class="opcoes">
                    <a class="filter-chip <?php echo $filtroLog === '' ? 'is-active' : ''; ?>" href="config_whatsapp.php#log">Todos (<?php echo count($envios); ?>)</a>
                    <?php foreach (['auto_vencimento', 'auto_atraso', 'auto_recibo', 'manual', 'teste', 'falhas'] as $t):
                        if (empty($contagem[$t])) { continue; } ?>
                        <a class="filter-chip <?php echo $filtroLog === $t ? 'is-active' : ''; ?>" href="config_whatsapp.php?tipo=<?php echo $t; ?>#log">
                            <?php echo htmlspecialchars($t === 'falhas' ? 'Falhas' : whatsapp_log_tipo($t)[0]); ?> (<?php echo $contagem[$t]; ?>)
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="section-body">
            <?php if (!$enviosVisiveis): ?>
                <p class="text-muted mb-0"><?php echo $envios ? 'Nenhum envio neste filtro.' : 'Nenhuma mensagem enviada nos últimos ' . WHATSAPP_LOG_DIAS . ' dias.'; ?></p>
            <?php endif; ?>
            <?php foreach ($enviosVisiveis as $e):
                [$tipoRot, $tipoClasse] = whatsapp_log_tipo($e['tipo']);
                [$sitRot, $sitClasse] = whatsapp_log_situacao($e['tipo'], $e['http_code'] === null ? null : (int) $e['http_code']);
                $tel = preg_replace('/^55(?=\d{10,11}$)/', '', (string) $e['telefone']); ?>
                <div class="wa-log-item">
                    <div class="wa-log-topo">
                        <span class="text-muted small"><?php echo date('d/m/Y H:i', strtotime($e['criado_em'])); ?></span>
                        <span class="badge <?php echo $tipoClasse; ?>"><?php echo htmlspecialchars($tipoRot); ?></span>
                    </div>
                    <div class="wa-log-quem">
                        <?php if ($e['cliente_id']): ?>
                            <a href="visualizar_cliente.php?id=<?php echo (int) $e['cliente_id']; ?>" class="fw-semibold"><?php echo htmlspecialchars((string) $e['cliente']); ?></a> ·
                        <?php endif; ?>
                        <a href="<?php echo htmlspecialchars(link_whatsapp($e['telefone']) ?: '#'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars(telefone_formatado($tel)); ?></a>
                        <?php if ((int) $e['parcelas'] > 1): ?><span class="text-muted small">· <?php echo (int) $e['parcelas']; ?> parcelas</span><?php endif; ?>
                    </div>
                    <div class="small fw-semibold <?php echo $sitClasse; ?>" title="<?php echo htmlspecialchars(mb_substr((string) $e['resposta'], 0, 200)); ?>"><?php echo htmlspecialchars($sitRot); ?></div>
                    <?php if ((string) $e['mensagem'] !== ''): ?>
                        <details><summary>Ver mensagem</summary><pre><?php echo htmlspecialchars((string) $e['mensagem']); ?></pre></details>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <p class="text-muted small mt-3 mb-0">
                <?php echo count($envios) >= WHATSAPP_LOG_LIMITE ? 'Mostrando os ' . WHATSAPP_LOG_LIMITE . ' envios mais recentes. ' : ''; ?>
                Envios com mais de <?php echo WHATSAPP_LOG_GUARDAR_DIAS; ?> dias são apagados sozinhos.
            </p>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.inputmask/5.0.9/jquery.inputmask.min.js"></script>
<script>
(function () {
    const API = 'config_whatsapp_api.php';
    $('#wa_numero, #wa_teste_telefone').inputmask({ mask: '(99) 9999[9]-9999', greedy: false, clearIncomplete: true, placeholder: '_' });

    // 5519990048385 -> (19) 99004-8385
    function formatar(numero) {
        let d = String(numero || '').replace(/\D/g, '');
        if (d.indexOf('55') === 0 && d.length >= 12) d = d.substring(2);
        if (d.length === 11) return '(' + d.substr(0, 2) + ') ' + d.substr(2, 5) + '-' + d.substr(7);
        if (d.length === 10) return '(' + d.substr(0, 2) + ') ' + d.substr(2, 4) + '-' + d.substr(6);
        return numero || '—';
    }
    function mensagem(el, ok, texto) {
        el.className = 'wa-msg ' + (ok ? 'text-success' : 'text-danger');
        el.textContent = texto;
    }
    async function consultar() {
        const status = document.getElementById('wa-status');
        status.innerHTML = '<span class="badge text-bg-secondary">Consultando…</span>';
        let r;
        try { r = await (await fetch(API + '?acao=consultar', { cache: 'no-store' })).json(); }
        catch (e) { r = { ok: false, erro: 'Não foi possível consultar a linha.' }; }
        const badge = document.createElement('span');
        badge.className = 'badge ' + (!r.ok ? 'text-bg-danger' : (r.conectado ? 'text-bg-success' : 'text-bg-warning'));
        badge.style.whiteSpace = 'normal';
        badge.textContent = !r.ok ? r.erro : (r.conectado ? (r.celular_conectado ? 'Conectada' : 'Conectada, celular sem internet') : 'Desconectada: leia o QR Code no painel da Z-API');
        status.replaceChildren(badge);

        const tel = document.getElementById('wa-telefone');
        tel.replaceChildren();
        if (r.telefone) {
            const a = document.createElement('a');
            a.href = 'https://wa.me/' + r.telefone; a.target = '_blank'; a.rel = 'noopener'; a.textContent = formatar(r.telefone);
            tel.appendChild(a);
        } else { tel.textContent = '—'; }
        document.getElementById('wa-nome').textContent = r.nome || '—';
        document.getElementById('wa-esperado').textContent = formatar(r.numero_esperado);
        const alerta = document.getElementById('wa-alerta-numero');
        const diferente = r.telefone && r.numero_esperado && r.telefone !== r.numero_esperado;
        alerta.hidden = !diferente;
        alerta.textContent = diferente ? 'A Z-API está com ' + formatar(r.telefone) + ' conectado, mas o número da linha é ' + formatar(r.numero_esperado) + '. As mensagens saem pelo número conectado.' : '';
    }
    async function enviar(form, alvo, depois) {
        const botao = form.querySelector('[type=submit]');
        botao.disabled = true;
        try {
            const r = await (await fetch(API, { method: 'POST', body: new FormData(form) })).json();
            mensagem(alvo, r.ok, r.ok ? r.mensagem : r.erro);
            if (r.ok && depois) depois();
        } catch (e) {
            mensagem(alvo, false, 'Erro ao falar com o servidor.');
        } finally { botao.disabled = false; }
    }
    document.getElementById('wa-atualizar').addEventListener('click', consultar);
    document.getElementById('form-wa-linha').addEventListener('submit', function (e) {
        e.preventDefault();
        enviar(this, document.getElementById('wa-msg-linha'), () => {
            this.querySelectorAll('input[type=password]').forEach(i => { i.value = ''; });
            consultar();
        });
    });
    document.getElementById('form-wa-teste').addEventListener('submit', function (e) {
        e.preventDefault();
        enviar(this, document.getElementById('wa-msg-teste'));
    });
    consultar();
})();
</script>
</body>
</html>
