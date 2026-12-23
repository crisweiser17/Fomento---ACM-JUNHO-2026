<?php
require_once 'auth_check.php';
// Fechamento mensal: a conta do mês de cima para baixo (com o mesmo trecho do mês anterior), giro do mês,
// atrasados no fim do mês e saídas (despesas e distribuições). Dados: api_fechamento.php
$pageTitle = 'Fechamento mensal';
require_once 'head.php';
$meses = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$anoAtual = (int) date('Y');
?>
    <style>
        .fec-head { display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: center; justify-content: space-between; margin-bottom: var(--app-gap); }
        .fec-head h1 { font-size: 1.45rem; font-weight: 700; margin: 0; }
        .fec-head .sub { color: var(--app-neutral); font-size: .9rem; }
        .fec-head .form-select { width: auto; }
        .fec-body { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: var(--app-gap); align-items: start; margin-bottom: var(--app-gap); }
        .fec-card { background: var(--app-surface); border: 1px solid var(--app-border); border-radius: var(--app-radius-lg); overflow: hidden; min-width: 0; margin-bottom: var(--app-gap); }
        .fec-body .fec-card { margin-bottom: 0; }
        .fec-card-h { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; padding: 12px 16px; border-bottom: 1px solid var(--app-border); background: var(--app-surface-2); }
        .fec-card-h .t { font-weight: 700; }
        .fec-card-h .hint { font-size: .8rem; color: var(--app-neutral); }
        .fec-card-h .tot { margin-left: auto; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
        /* a conta: rótulo | este mês | anterior | variação */
        .fec-conta { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
        .fec-conta th { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--app-neutral); padding: 10px 16px 6px; text-align: right; white-space: nowrap; }
        .fec-conta th:first-child { text-align: left; }
        .fec-conta td { padding: 8px 16px; border-top: 1px solid var(--app-border); text-align: right; white-space: nowrap; }
        .fec-conta td:first-child { text-align: left; white-space: normal; }
        .fec-conta tr.is-sub td:first-child { padding-left: 32px; color: var(--app-neutral); }
        .fec-conta tr.is-sub td { font-size: .9rem; }
        .fec-conta tr.is-tot td { font-weight: 700; border-top: 2px solid #cfd6df; }
        .fec-conta tr.is-big td { font-size: 1.08rem; }
        .fec-conta .ant { color: var(--app-neutral); }
        .fec-conta .zero { color: var(--app-neutral); }
        .fec-conta .m-var { display: none; }
        .fec-trend { display: inline-block; font-size: .72rem; font-weight: 600; padding: 1px 6px; border-radius: 4px; }
        .fec-trend.up { color: var(--app-profit); background: var(--app-profit-soft); }
        .fec-trend.down { color: var(--app-danger); background: var(--app-danger-soft); }
        .fec-trend.flat { color: var(--app-neutral); background: var(--app-surface-2); }
        .fec-stat { padding: 12px 16px; border-bottom: 1px solid var(--app-border); }
        .fec-stat:last-child { border-bottom: 0; }
        .fec-stat .l { font-size: .8rem; font-weight: 600; color: var(--app-neutral); }
        .fec-stat .v { font-size: 1.4rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.25; margin: 2px 0; }
        .fec-stat .d { font-size: .8rem; color: var(--app-neutral); line-height: 1.45; }
        .fec-stat .d b { color: var(--app-ink); font-weight: 600; font-variant-numeric: tabular-nums; }
        details.fec-card > summary { list-style: none; cursor: pointer; }
        details.fec-card > summary::-webkit-details-marker { display: none; }
        details.fec-card > summary .bi-chevron-down { transition: transform .15s ease; color: var(--app-neutral); }
        details.fec-card[open] > summary .bi-chevron-down { transform: rotate(180deg); }
        .fec-card-h.is-danger { background: var(--app-danger-soft); }
        .fec-card-h.is-danger .t, .fec-card-h.is-danger .tot { color: var(--app-danger); }
        .fec-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 14px; align-items: center; padding: 10px 16px; border-bottom: 1px solid var(--app-border); }
        .fec-row:last-child { border-bottom: 0; }
        .fec-row .who { font-weight: 600; overflow-wrap: anywhere; }
        .fec-row .who a { color: inherit; text-decoration: none; }
        .fec-row .who a:hover { color: var(--app-info); text-decoration: underline; }
        .fec-row .ctx { font-size: .8rem; color: var(--app-neutral); overflow-wrap: anywhere; }
        .fec-row .ctx a { color: inherit; }
        .fec-row .val { font-weight: 700; font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; display: flex; align-items: center; gap: 10px; justify-content: flex-end; }
        .fec-row .loss { color: var(--app-danger); }
        .fec-saidas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .fec-saidas > div + div { border-left: 1px solid var(--app-border); }
        .fec-sub-h { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 10px 16px; border-bottom: 1px solid var(--app-border); }
        .fec-sub-h .t { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--app-neutral); }
        .fec-sub-h .tot { font-weight: 700; font-variant-numeric: tabular-nums; }
        .fec-sub-h .btn { margin-left: auto; }
        .fec-vazio { padding: 14px 16px; color: var(--app-neutral); font-size: .9rem; }
        .fec-erro { display: none; }
        @media (max-width: 991.98px) {
            .fec-body { grid-template-columns: 1fr; }
            .fec-saidas { grid-template-columns: 1fr; }
            .fec-saidas > div + div { border-left: 0; border-top: 1px solid var(--app-border); }
        }
        @media (max-width: 575.98px) {
            .fec-conta .col-ant, .fec-conta .col-var { display: none; }
            .fec-conta .m-var { display: block; margin-top: 2px; }
            .fec-conta .m-var .zero { display: none; }
            .fec-conta td, .fec-conta th { padding-left: 8px; padding-right: 8px; font-size: .88rem; }
            .fec-conta td:first-child, .fec-conta th:first-child { padding-left: 12px; }
            .fec-conta tr.is-sub td:first-child { padding-left: 20px; }
            .fec-conta tr.is-big td { font-size: .95rem; }
            .fec-conta td:last-child, .fec-conta th:last-child { padding-right: 12px; }
        }
    </style>

<div class="container-fluid px-3 px-md-4 mt-4 mb-5 app-shell-width">
    <header class="fec-head">
        <div>
            <h1>Fechamento mensal</h1>
            <span class="sub" id="fec-sub">Como fechou o mês: o que entrou, o que saiu e o que sobrou</span>
        </div>
        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Mês do fechamento">
            <select id="mesFiltro" class="form-select" aria-label="Mês">
                <?php foreach ($meses as $num => $nome): ?>
                    <option value="<?php echo $num; ?>" <?php echo $num === (int) date('n') ? 'selected' : ''; ?>><?php echo $nome; ?></option>
                <?php endforeach; ?>
            </select>
            <select id="anoFiltro" class="form-select" aria-label="Ano">
                <?php for ($ano = $anoAtual - 3; $ano <= $anoAtual + 1; $ano++): ?>
                    <option value="<?php echo $ano; ?>" <?php echo $ano === $anoAtual ? 'selected' : ''; ?>><?php echo $ano; ?></option>
                <?php endfor; ?>
            </select>
        </div>
    </header>

    <div class="alert alert-danger fec-erro" id="fec-erro" role="alert">
        <i class="bi bi-exclamation-triangle me-1"></i> Não foi possível carregar o fechamento. Atualize a página; se continuar, avise o suporte.
    </div>

    <div class="fec-body">
        <section class="fec-card">
            <div class="fec-card-h"><span class="t">A conta do mês</span><span class="hint">perdas = capital das parcelas dadas como perdidas no mês</span></div>
            <div class="table-responsive">
                <table class="fec-conta">
                    <thead><tr><th></th><th id="col-atual">Este mês</th><th class="col-ant" id="col-ant">Mês anterior</th><th class="col-var">Variação</th></tr></thead>
                    <tbody id="conta"></tbody>
                </table>
            </div>
        </section>
        <aside class="fec-card">
            <div class="fec-card-h"><span class="t">Giro do mês</span><span class="hint">dinheiro que voltou para a rua</span></div>
            <div class="fec-stat">
                <div class="l">Emprestado</div>
                <div class="v" id="giro-emprestado">—</div>
                <div class="d" id="giro-emprestado-d"></div>
            </div>
            <div class="fec-stat">
                <div class="l">Pontualidade</div>
                <div class="v" id="giro-pont">—</div>
                <div class="d" id="giro-pont-d"></div>
            </div>
        </aside>
    </div>

    <details class="fec-card" id="atrasados-box">
        <summary class="fec-card-h">
            <span class="t">Atrasado no fim do mês</span><span class="hint" id="atrasados-hint"></span>
            <span class="tot"><span id="atrasados-tot"></span> <i class="bi bi-chevron-down" aria-hidden="true"></i></span>
        </summary>
        <div id="atrasados-lista"></div>
    </details>

    <section class="fec-card">
        <div class="fec-card-h"><span class="t">Saídas do mês</span><span class="hint">despesas e distribuições lançadas neste mês</span></div>
        <div class="fec-saidas">
            <div>
                <div class="fec-sub-h">
                    <span class="t">Despesas</span><span class="tot" id="despesas-tot"></span>
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalDespesa"><i class="bi bi-plus-lg"></i> Despesa</button>
                </div>
                <div id="despesas-lista"></div>
            </div>
            <div>
                <div class="fec-sub-h">
                    <span class="t">Distribuído aos sócios</span><span class="tot" id="distribuicao-tot"></span>
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalDistribuicao"><i class="bi bi-plus-lg"></i> Distribuição</button>
                </div>
                <div id="distribuicao-lista"></div>
            </div>
        </div>
    </section>
</div>

<!-- Modal: nova despesa -->
<div class="modal fade" id="modalDespesa" tabindex="-1" aria-labelledby="modalDespesaT" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="formDespesa">
      <div class="modal-header">
        <h5 class="modal-title" id="modalDespesaT">Nova despesa</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
          <input type="hidden" name="action" value="add">
          <?php echo csrf_field(); ?>
          <div class="row g-3">
              <div class="col-sm-6">
                  <label class="form-label" for="dataDespesa">Data <span class="text-danger">*</span></label>
                  <input type="date" class="form-control" name="data_despesa" id="dataDespesa" required>
              </div>
              <div class="col-sm-6">
                  <label class="form-label" for="valorDespesa">Valor <span class="text-danger">*</span></label>
                  <div class="input-group"><span class="input-group-text">R$</span>
                  <input type="text" class="form-control" name="valor" id="valorDespesa" placeholder="1.250,00" inputmode="numeric" required></div>
              </div>
              <div class="col-12">
                  <label class="form-label" for="tituloDespesa">O que foi <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="titulo" id="tituloDespesa" placeholder="Ex.: aluguel do escritório" required>
              </div>
              <div class="col-12">
                  <label class="form-label" for="descDespesa">Observação</label>
                  <textarea class="form-control" name="descricao" id="descDespesa" rows="2"></textarea>
              </div>
          </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar despesa</button>
      </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal: nova distribuição -->
<div class="modal fade" id="modalDistribuicao" tabindex="-1" aria-labelledby="modalDistribuicaoT" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="formDistribuicao">
      <div class="modal-header">
        <h5 class="modal-title" id="modalDistribuicaoT">Nova distribuição aos sócios</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
          <input type="hidden" name="action" value="add">
          <?php echo csrf_field(); ?>
          <div class="row g-3">
              <div class="col-12">
                  <label class="form-label" for="socioDistribuicao">Sócio <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="socio_nome" id="socioDistribuicao" placeholder="Nome do sócio" required>
              </div>
              <div class="col-sm-6">
                  <label class="form-label" for="dataDistribuicao">Data <span class="text-danger">*</span></label>
                  <input type="date" class="form-control" name="data" id="dataDistribuicao" required>
              </div>
              <div class="col-sm-6">
                  <label class="form-label" for="valorDistribuicao">Valor <span class="text-danger">*</span></label>
                  <div class="input-group"><span class="input-group-text">R$</span>
                  <input type="text" class="form-control" name="valor" id="valorDistribuicao" placeholder="5.000,00" inputmode="numeric" required></div>
              </div>
          </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar distribuição</button>
      </div>
      </form>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const MESES = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
    const brl = v => Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const pct = v => Number(v || 0).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%';
    const dmy = ymd => ymd ? `${ymd.slice(8, 10)}/${ymd.slice(5, 7)}/${ymd.slice(0, 4)}` : '';
    const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $ = id => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const mes = () => $('mesFiltro').value, ano = () => $('anoFiltro').value;

    /** "Dezembro · 1 a 23" quando o trecho não é o mês inteiro; senão "Novembro". */
    const rotuloTrecho = (ini, fim) => {
        const m = MESES[+ini.slice(5, 7)];
        const ultimo = new Date(+ini.slice(0, 4), +ini.slice(5, 7), 0).getDate();
        return +fim.slice(8, 10) === ultimo ? m : `${m} · ${+ini.slice(8, 10)} a ${+fim.slice(8, 10)}`;
    };
    /** tom: 'ganho' (subir é bom), 'custo' (subir é ruim), 'neutro' */
    const variacao = (a, b, tom) => {
        if (!b) return a ? '<span class="fec-trend flat">novo</span>' : '<span class="zero">—</span>';
        const p = (a - b) / Math.abs(b) * 100;
        const cls = tom === 'neutro' || Math.abs(p) < 0.05 ? 'flat' : ((tom === 'custo' ? p < 0 : p > 0) ? 'up' : 'down');
        return `<span class="fec-trend ${cls}">${p >= 0 ? '↑' : '↓'} ${pct(Math.abs(p))}</span>`;
    };
    /** Linha que subtrai ou total negativo leva "−" na frente do valor absoluto. */
    const valor = (v, subtrai, cor = '') => !v ? '<span class="zero">—</span>' : `<span class="${cor}">${subtrai || v < 0 ? '− ' : ''}${brl(Math.abs(v))}</span>`;

    const renderConta = (D) => {
        const a = D.atual, b = D.anterior, p = D.periodo;
        $('col-atual').textContent = rotuloTrecho(p.ini, p.fim);
        $('col-ant').textContent = rotuloTrecho(p.prev_ini, p.prev_fim);
        const liq = a.lucro_liquido < 0 ? 'text-danger' : 'val-pos';
        const linhas = [
            ['Recebido no mês', 'recebido', 1, 'is-big', '', 'ganho'],
            ['capital que voltou', 'capital', -1, 'is-sub', '', 'neutro'],
            ['Lucro bruto', 'lucro_bruto', 1, 'is-tot', 'val-pos', 'ganho'],
            ['despesas', 'despesas', -1, 'is-sub', 'val-neg', 'custo'],
            ['perdas', 'perdas', -1, 'is-sub', 'val-neg', 'custo'],
            ['Lucro líquido', 'lucro_liquido', 1, 'is-tot is-big', liq, 'ganho'],
            ['distribuído aos sócios', 'distribuido', -1, 'is-sub', '', 'neutro'],
            ['Ficou na empresa', 'lucro_retido', 1, 'is-tot', '', 'ganho'],
        ];
        $('conta').innerHTML = linhas.map(([rot, k, sinal, cls, cor, tom]) => `
            <tr class="${cls}"><td>${rot}</td><td>${valor(a[k], sinal < 0, cor)}<span class="m-var">${variacao(a[k], b[k], tom)}</span></td>
            <td class="col-ant ant">${valor(b[k], sinal < 0)}</td><td class="col-var">${variacao(a[k], b[k], tom)}</td></tr>`).join('');
    };

    const renderGiro = (D) => {
        const a = D.atual, b = D.anterior, pt = D.pontualidade;
        $('giro-emprestado').textContent = brl(a.emprestado);
        $('giro-emprestado-d').innerHTML = `${plural(a.operacoes, 'operação nova', 'operações novas')}<br>${variacao(a.emprestado, b.emprestado, 'neutro')} vs ${esc(rotuloTrecho(D.periodo.prev_ini, D.periodo.prev_fim))}`;
        $('giro-pont').textContent = pt.venceu ? pct(pt.pct) : '—';
        $('giro-pont-d').innerHTML = pt.venceu ? `do que venceu no mês, <b>${brl(pt.pago)}</b> de <b>${brl(pt.venceu)}</b> já foi pago` : 'nada venceu neste mês';
    };

    const renderAtrasados = (lista, corte) => {
        const total = lista.reduce((s, t) => s + +t.valor, 0);
        $('atrasados-tot').textContent = total ? brl(total) : '';
        $('atrasados-hint').textContent = lista.length ? `${plural(lista.length, 'parcela', 'parcelas')} em ${dmy(corte)}` : `nada atrasado em ${dmy(corte)}`;
        $('atrasados-lista').innerHTML = lista.map(t => `
            <div class="fec-row">
                <div><div class="who">${+t.devedor_id > 0 ? `<a href="visualizar_cliente.php?id=${+t.devedor_id}">${esc(t.devedor_nome)}</a>` : esc(t.devedor_nome)}</div>
                    <div class="ctx"><a href="detalhes_operacao.php?id=${+t.operacao_id}">Operação #${+t.operacao_id}</a> · parcela ${+t.numero_parcela}/${+t.total_parcelas} · venceu ${dmy(t.data_vencimento)} · ${plural(+t.dias_atraso, 'dia', 'dias')} de atraso</div></div>
                <div class="val loss">${brl(t.valor)}</div>
            </div>`).join('');
        $('atrasados-box').querySelector('summary').classList.toggle('is-danger', lista.length > 0);
        $('atrasados-box').querySelector('.bi-chevron-down').hidden = !lista.length;
        if (!lista.length) $('atrasados-box').open = false;
    };

    const linhaSaida = (titulo, ctx, v, acao) => `
        <div class="fec-row"><div><div class="who">${titulo}</div><div class="ctx">${ctx}</div></div>
            <div class="val">${brl(v)}<button type="button" class="btn btn-sm btn-outline-danger" data-excluir="${acao}" title="Excluir" aria-label="Excluir"><i class="bi bi-trash"></i></button></div></div>`;

    const renderSaidas = (despesas, distribuicoes) => {
        $('despesas-tot').textContent = despesas.length ? brl(despesas.reduce((s, d) => s + +d.valor, 0)) : '';
        $('despesas-lista').innerHTML = despesas.map(d => linhaSaida(esc(d.titulo), dmy(d.data_despesa) + (d.descricao ? ' · ' + esc(d.descricao) : ''), d.valor, `despesa:${+d.id}`)).join('')
            || '<div class="fec-vazio">Nenhuma despesa lançada neste mês.</div>';
        $('distribuicao-tot').textContent = distribuicoes.length ? brl(distribuicoes.reduce((s, d) => s + +d.valor, 0)) : '';
        $('distribuicao-lista').innerHTML = distribuicoes.map(d => linhaSaida(esc(d.socio_nome), dmy(d.data), d.valor, `distribuicao:${+d.id}`)).join('')
            || '<div class="fec-vazio">Nenhuma distribuição lançada neste mês.</div>';
    };

    const getJson = async url => { const r = await fetch(url); const j = await r.json(); if (!j.success) throw new Error(j.message); return j.data; };

    let pedido = 0;
    const carregar = async () => {
        const meu = ++pedido;
        const q = `mes=${encodeURIComponent(mes())}&ano=${encodeURIComponent(ano())}`;
        try {
            const [D, despesas, distribuicoes] = await Promise.all([
                getJson('api_fechamento.php?' + q),
                getJson('api_despesas.php?action=list&' + q),
                getJson('api_distribuicao_lucros.php?action=list&' + q),
            ]);
            if (meu !== pedido) return; // trocou de mês no meio
            $('fec-erro').style.display = 'none';
            renderConta(D);
            renderGiro(D);
            renderAtrasados(D.atrasados, D.periodo.fim);
            renderSaidas(despesas, distribuicoes);
        } catch (err) {
            console.error('Fechamento:', err);
            $('fec-erro').style.display = 'block';
        }
    };

    const enviar = async (url, dados) => {
        const r = await fetch(url, { method: 'POST', body: dados });
        const j = await r.json();
        if (!j.success) throw new Error(j.message || 'Não foi possível salvar.');
    };

    // Máscara de dinheiro: só dígitos, sempre com centavos (o servidor recebe "1.250,00")
    ['valorDespesa', 'valorDistribuicao'].forEach(id => $(id).addEventListener('input', e => {
        const d = e.target.value.replace(/\D/g, '');
        e.target.value = d ? (parseInt(d, 10) / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
    }));

    // Data sugerida: hoje, se o mês filtrado é o atual; senão dia 1 do mês filtrado
    [['modalDespesa', 'dataDespesa'], ['modalDistribuicao', 'dataDistribuicao']].forEach(([modal, campo]) =>
        $(modal).addEventListener('show.bs.modal', () => {
            const hoje = new Date();
            const doMes = hoje.getMonth() + 1 === +mes() && hoje.getFullYear() === +ano();
            $(campo).value = `${ano()}-${String(mes()).padStart(2, '0')}-${String(doMes ? hoje.getDate() : 1).padStart(2, '0')}`;
        }));

    [['formDespesa', 'api_despesas.php', 'modalDespesa'], ['formDistribuicao', 'api_distribuicao_lucros.php', 'modalDistribuicao']].forEach(([form, url, modal]) =>
        $(form).addEventListener('submit', async e => {
            e.preventDefault();
            try {
                await enviar(url, new FormData(e.target));
                bootstrap.Modal.getInstance($(modal)).hide();
                e.target.reset();
                carregar();
            } catch (err) {
                alert(err.message);
            }
        }));

    document.addEventListener('click', async e => {
        const btn = e.target.closest('[data-excluir]');
        if (!btn) return;
        const [tipo, id] = btn.dataset.excluir.split(':');
        if (!confirm(`Excluir esta ${tipo === 'despesa' ? 'despesa' : 'distribuição'}?`)) return;
        const dados = new FormData();
        dados.append('action', 'delete');
        dados.append('id', id);
        dados.append('csrf_token', csrf);
        try {
            await enviar(tipo === 'despesa' ? 'api_despesas.php' : 'api_distribuicao_lucros.php', dados);
            carregar();
        } catch (err) {
            alert(err.message);
        }
    });

    ['mesFiltro', 'anoFiltro'].forEach(id => $(id).addEventListener('change', carregar));
    carregar();
});
</script>
</body>
</html>
