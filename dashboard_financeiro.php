<?php require_once 'auth_check.php'; ?>
<?php
// Relatório geral: "Hoje" (carteira, não muda com filtro) em cima, "No período" embaixo, gráficos e quem deve.
// Dados: api_dashboard_financeiro.php (regras em relatorios_dados.php)
$pageTitle = 'Relatório geral';
$withChart = true;
require_once 'head.php';
?>
    <style>
        .rel-head { display: flex; flex-wrap: wrap; gap: 4px 12px; align-items: baseline; justify-content: space-between; margin-bottom: var(--app-gap); }
        .rel-head h1 { font-size: 1.45rem; font-weight: 700; margin: 0; }
        .rel-head .sub { color: var(--app-neutral); font-size: .9rem; }
        .rel-band { border-radius: var(--app-radius-lg); border: 1px solid var(--app-border); padding: 14px 16px 16px; margin-bottom: var(--app-gap); }
        .rel-band.is-hoje { background: var(--app-info-soft); border-color: var(--app-info-border); }
        .rel-band.is-periodo { background: var(--app-surface); }
        .rel-band-h { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; justify-content: space-between; margin-bottom: 12px; }
        .rel-band-h .t { font-size: .78rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--app-ink); }
        .rel-band-h .hint { font-size: .8rem; color: var(--app-neutral); font-weight: 400; text-transform: none; letter-spacing: 0; margin-left: 6px; }
        .rel-chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .rel-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .rel-stat { background: var(--app-surface); border: 1px solid var(--app-border); border-left: 4px solid var(--app-border);
                    border-radius: var(--app-radius); padding: 12px 14px; min-width: 0; color: var(--app-ink); text-decoration: none; display: block; }
        a.rel-stat:hover { box-shadow: var(--app-shadow); color: var(--app-ink); }
        .rel-stat .l { font-size: .8rem; font-weight: 600; color: var(--app-neutral); }
        .rel-stat .v { font-size: 1.45rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.25; margin: 2px 0; overflow-wrap: anywhere; }
        .rel-stat .d { font-size: .8rem; color: var(--app-neutral); line-height: 1.4; }
        .rel-stat .d b { font-weight: 600; color: var(--app-ink); font-variant-numeric: tabular-nums; }
        .rel-stat.t-info { border-left-color: var(--app-info); }
        .rel-stat.t-danger { border-left-color: var(--app-danger); }
        .rel-stat.t-danger .v { color: var(--app-danger); }
        .rel-stat.t-profit { border-left-color: var(--app-profit); background: var(--app-profit-soft); border-color: var(--app-profit-border); border-left-color: var(--app-profit); }
        .rel-stat.t-profit .v { color: var(--app-profit); font-size: 1.7rem; }
        .rel-stat.t-zero .v { color: var(--app-neutral); }
        .rel-trend { display: inline-block; font-size: .72rem; font-weight: 600; padding: 1px 6px; border-radius: 4px; margin-top: 4px; font-variant-numeric: tabular-nums; }
        .rel-trend.up { color: var(--app-profit); background: var(--app-profit-soft); }
        .rel-trend.down { color: var(--app-danger); background: var(--app-danger-soft); }
        .rel-trend.flat { color: var(--app-neutral); background: var(--app-surface-2); }
        .rel-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--app-gap); margin-bottom: var(--app-gap); }
        .rel-card { background: var(--app-surface); border: 1px solid var(--app-border); border-radius: var(--app-radius-lg); overflow: hidden; min-width: 0; }
        .rel-card-h { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 12px; padding: 12px 16px; border-bottom: 1px solid var(--app-border); background: var(--app-surface-2); }
        .rel-card-h .t { font-weight: 700; }
        .rel-card-h .hint { font-size: .8rem; color: var(--app-neutral); }
        .rel-card-h .tot { margin-left: auto; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .rel-card-h.is-danger { background: var(--app-danger-soft); }
        .rel-card-h.is-danger .t, .rel-card-h.is-danger .tot { color: var(--app-danger); }
        .rel-chart { position: relative; height: 260px; padding: 12px 12px 8px; }
        .rel-legend { display: flex; flex-wrap: wrap; gap: 4px 14px; padding: 0 16px 12px; font-size: .8rem; color: var(--app-neutral); }
        .rel-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 5px; vertical-align: -1px; }
        .rel-faixas { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 16px; border-bottom: 1px solid var(--app-border); }
        .rel-faixas .filter-chip { cursor: default; }
        .rel-faixas .filter-chip.is-warn { background: var(--app-warn-soft); color: var(--app-warn); border-color: var(--app-warn-border); }
        .rel-faixas b { font-variant-numeric: tabular-nums; }
        .rel-sub { padding: 8px 16px 2px; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--app-neutral); }
        /* linha: quem | valores (valores colados à direita, alinhados com o total do cabeçalho) */
        .rel-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 14px; align-items: center; padding: 10px 16px; border-bottom: 1px solid var(--app-border); }
        .rel-row:last-child { border-bottom: 0; }
        .rel-row .who { font-weight: 600; overflow-wrap: anywhere; }
        .rel-row .who a { color: inherit; text-decoration: none; }
        .rel-row .who a:hover { color: var(--app-info); text-decoration: underline; }
        .rel-row .ctx { font-size: .8rem; color: var(--app-neutral); }
        .rel-row .val { font-weight: 700; font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
        .rel-row .val .ctx { font-weight: 400; display: block; }
        .rel-row .loss { color: var(--app-danger); }
        .rel-foot { padding: 10px 16px; font-size: .85rem; border-top: 1px solid var(--app-border); }
        .rel-vazio { padding: 16px; color: var(--app-neutral); }
        .rel-vazio i { color: var(--app-profit); }
        .rel-erro { display: none; }
        .rel-chart-vazio { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; text-align: center; }
        .rel-chart-vazio[hidden] { display: none; }
        @media (max-width: 991.98px) {
            .rel-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .rel-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 575.98px) {
            .rel-stats { grid-template-columns: 1fr; gap: 10px; }
            .rel-band { padding: 12px; }
            .rel-chart { height: 220px; }
        }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 mb-5 app-shell-width">
        <header class="rel-head">
            <h1>Relatório geral</h1>
            <span class="sub">Carteira de hoje e resultado do período escolhido</span>
        </header>

        <div class="alert alert-danger rel-erro" id="rel-erro" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i> Não foi possível carregar o relatório. Atualize a página; se continuar, avise o suporte.
        </div>

        <section class="rel-band is-hoje" aria-labelledby="hoje-t">
            <div class="rel-band-h"><span class="t" id="hoje-t">Hoje · carteira<span class="hint">não muda com o filtro</span></span></div>
            <div class="rel-stats">
                <div class="rel-stat t-info">
                    <div class="l">Na rua</div>
                    <div class="v" id="hoje-rua">—</div>
                    <div class="d" id="hoje-rua-d">capital emprestado ainda não devolvido</div>
                </div>
                <a class="rel-stat t-danger" href="#atraso" id="hoje-atraso-card">
                    <div class="l">Atrasado</div>
                    <div class="v" id="hoje-atraso">—</div>
                    <div class="d" id="hoje-atraso-d"></div>
                </a>
                <div class="rel-stat">
                    <div class="l">Lucro previsto</div>
                    <div class="v" id="hoje-previsto">—</div>
                    <div class="d">juros do que ainda vai vencer</div>
                </div>
                <div class="rel-stat">
                    <div class="l">Resultado acumulado</div>
                    <div class="v" id="hoje-acumulado">—</div>
                    <div class="d" id="hoje-acumulado-d">lucro desde o início − despesas − distribuições − perdas</div>
                </div>
            </div>
        </section>

        <section class="rel-band is-periodo" aria-labelledby="per-t">
            <div class="rel-band-h">
                <span class="t" id="per-t">No período<span class="hint" id="per-datas"></span></span>
                <div class="rel-chips" role="group" aria-label="Período">
                    <button type="button" class="filter-chip is-active" data-period="this_month" aria-pressed="true">Este mês</button>
                    <button type="button" class="filter-chip" data-period="last_month" aria-pressed="false">Mês passado</button>
                    <button type="button" class="filter-chip" data-period="last_30" aria-pressed="false">30 dias</button>
                    <button type="button" class="filter-chip" data-period="last_90" aria-pressed="false">90 dias</button>
                    <button type="button" class="filter-chip" data-period="this_year" aria-pressed="false">Este ano</button>
                    <button type="button" class="filter-chip" data-period="all" aria-pressed="false">Tudo</button>
                </div>
            </div>
            <div class="rel-stats">
                <div class="rel-stat t-profit">
                    <div class="l">Resultado</div>
                    <div class="v" id="per-resultado">—</div>
                    <div class="d" id="per-resultado-d"></div>
                </div>
                <div class="rel-stat">
                    <div class="l">Recebido</div>
                    <div class="v" id="per-recebido">—</div>
                    <div class="d" id="per-recebido-d"></div>
                </div>
                <div class="rel-stat">
                    <div class="l">Emprestado</div>
                    <div class="v" id="per-emprestado">—</div>
                    <div class="d" id="per-emprestado-d"></div>
                </div>
                <div class="rel-stat">
                    <div class="l">Pontualidade</div>
                    <div class="v" id="per-pont">—</div>
                    <div class="d" id="per-pont-d"></div>
                </div>
            </div>
        </section>

        <div class="rel-grid">
            <section class="rel-card">
                <div class="rel-card-h"><span class="t">Lucro por mês</span><span class="hint">últimos 12 meses</span></div>
                <div class="rel-chart"><canvas id="chartLucro" aria-label="Lucro por mês nos últimos 12 meses" role="img"></canvas><div class="rel-vazio rel-chart-vazio" hidden>Nenhum lucro nos últimos 12 meses.</div></div>
                <div class="rel-legend" data-legend></div>
            </section>
            <section class="rel-card">
                <div class="rel-card-h"><span class="t">A receber por mês</span><span class="hint">próximos 6 meses, saldo em aberto</span></div>
                <div class="rel-chart"><canvas id="chartReceber" aria-label="Valor a receber por mês nos próximos 6 meses" role="img"></canvas><div class="rel-vazio rel-chart-vazio" hidden>Nada a vencer nos próximos 6 meses.</div></div>
                <div class="rel-legend" data-legend></div>
            </section>
        </div>

        <div class="rel-grid">
            <section class="rel-card" id="atraso">
                <div class="rel-card-h is-danger"><span class="t">Quem está atrasado</span><span class="hint">hoje, por faixa de atraso</span><span class="tot" id="atraso-tot"></span></div>
                <div class="rel-faixas" id="atraso-faixas"></div>
                <div id="atraso-lista"></div>
                <div class="rel-foot"><a href="cobranca.php">Ver todos na Cobrança <i class="bi bi-arrow-right"></i></a></div>
            </section>
            <section class="rel-card">
                <div class="rel-card-h"><span class="t">Maiores devedores</span><span class="hint">saldo em aberto hoje, vencido ou não</span></div>
                <div id="maiores-lista"></div>
            </section>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const TIPOS = [['emprestimo', 'Empréstimo', '#2a78d6'], ['antecipacao', 'Antecipação', '#eb6834']]; // paleta validada (dataviz)
        const COR_LUCRO = '#198754', COR_RECEBER = '#2a78d6'; // um tipo só: cor do significado
        const brl = v => Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        const brlCurto = v => Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', notation: 'compact', maximumFractionDigits: 1 });
        const pct = v => Number(v || 0).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%';
        const dm = ymd => ymd ? ymd.slice(8, 10) + '/' + ymd.slice(5, 7) : '';
        const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const $ = id => document.getElementById(id);
        const cliente = (id, nome) => +id > 0 ? `<a href="visualizar_cliente.php?id=${+id}">${esc(nome)}</a>` : esc(nome);
        const charts = {};

        /** Seta contra o mesmo trecho do período anterior; vazio em "Tudo". */
        const seta = (atual, anterior, rotulo, menorMelhor = false) => {
            if (anterior === undefined) return '';
            if (!anterior) return atual ? '<span class="rel-trend flat">novo no período</span>' : '';
            const p = (atual - anterior) / Math.abs(anterior) * 100;
            const bom = menorMelhor ? p < 0 : p > 0;
            const cls = Math.abs(p) < 0.05 ? 'flat' : (bom ? 'up' : 'down');
            return `<br><span class="rel-trend ${cls}">${p >= 0 ? '↑' : '↓'} ${pct(Math.abs(p))} vs ${rotulo}</span>`;
        };
        /** "empréstimo R$ x · antecipação R$ y" — só quando existe antecipação. */
        const porTipo = (D, f) => D.tem_antecipacao
            ? TIPOS.map(([k, n]) => `<br>${n.toLowerCase()} <b>${brl(f(k))}</b>`).join('') : '';

        const renderHoje = (D) => {
            const c = D.hoje.carteira.total, a = D.hoje.atraso, cx = D.hoje.caixa;
            $('hoje-rua').textContent = brl(c.capital);
            $('hoje-rua-d').innerHTML = `capital ainda não devolvido · com juros, <b>${brl(c.aberto)}</b> a receber de ${plural(c.devedores, 'devedor', 'devedores')}`
                + porTipo(D, k => D.hoje.carteira[k].capital);
            $('hoje-atraso').textContent = brl(a.total);
            $('hoje-atraso-card').classList.toggle('t-danger', a.total > 0);
            $('hoje-atraso-card').classList.toggle('t-zero', a.total <= 0);
            $('hoje-atraso-d').innerHTML = a.qtd
                ? `${plural(a.qtd, 'parcela', 'parcelas')} de ${plural(a.devedores_qtd, 'devedor', 'devedores')} · <b>${pct(a.taxa)}</b> do capital na rua`
                : 'nada atrasado';
            $('hoje-previsto').textContent = brl(D.hoje.lucro_previsto);
            $('hoje-acumulado').textContent = brl(cx.disponivel);
            $('hoje-acumulado').style.color = cx.disponivel < 0 ? 'var(--app-danger)' : '';
            $('hoje-acumulado-d').innerHTML = `lucro <b>${brl(cx.lucro)}</b> − despesas <b>${brl(cx.despesas)}</b> − distribuído <b>${brl(cx.distribuido)}</b> − perdas <b>${brl(cx.perdas)}</b>, desde o início`;
        };

        const renderPeriodo = (D) => {
            const p = D.periodo.geral, a = D.anterior?.geral, r = D.range, pt = D.pontualidade;
            const rot = r ? `${dm(r.prev_ini)}–${dm(r.prev_fim)}` : '';
            $('per-datas').textContent = r ? `${dm(r.ini)} a ${dm(D.ate)}` : 'desde o início';
            $('per-resultado').textContent = brl(p.resultado);
            $('per-resultado').style.color = p.resultado < 0 ? 'var(--app-danger)' : '';
            $('per-resultado-d').innerHTML = `lucro <b>${brl(p.lucro)}</b> − perdas <b>${brl(p.perdas)}</b>`
                + (p.recuperado ? ` · recuperado de perdas <b>${brl(p.recuperado)}</b>` : '') + seta(p.resultado, a?.resultado, rot);
            $('per-recebido').textContent = brl(p.recebido);
            $('per-recebido-d').innerHTML = `capital <b>${brl(p.devolvido)}</b> + lucro <b>${brl(p.lucro)}</b>`
                + porTipo(D, k => D.periodo[k].recebido) + seta(p.recebido, a?.recebido, rot);
            $('per-emprestado').textContent = brl(p.emprestado);
            $('per-emprestado-d').innerHTML = `${plural(p.operacoes, 'operação', 'operações')}`
                + (p.operacoes ? ` · taxa média <b>${pct(p.taxa_media)} a.m.</b>` : '')
                + porTipo(D, k => D.periodo[k].emprestado) + seta(p.emprestado, a?.emprestado, rot);
            $('per-pont').textContent = pt.venceu ? pct(pt.pct) : '—';
            $('per-pont-d').innerHTML = pt.venceu
                ? `do que venceu no período, <b>${brl(pt.pago)}</b> de <b>${brl(pt.venceu)}</b> já foi pago`
                : 'nada venceu no período';
        };

        const renderAtraso = (a) => {
            $('atraso-tot').textContent = a.total ? brl(a.total) : '';
            $('atraso-faixas').innerHTML = Object.entries(a.faixas).map(([f, v]) =>
                `<span class="filter-chip ${v ? 'is-warn' : ''}">${f} dias <b>${v ? brl(v) : '—'}</b></span>`).join('');
            $('atraso-faixas').hidden = !a.total;
            $('atraso-lista').innerHTML = a.devedores.length ? a.devedores.map(d => `
                <div class="rel-row">
                    <div><div class="who">${cliente(d.devedor_id, d.devedor_nome)}</div>
                        <div class="ctx">${plural(d.qtd, 'parcela', 'parcelas')} · maior atraso ${plural(d.maior_atraso, 'dia', 'dias')}</div></div>
                    <div class="val loss">${brl(d.total)}</div>
                </div>`).join('')
                + (a.devedores_qtd > a.devedores.length ? `<div class="rel-row"><div class="ctx">e mais ${plural(a.devedores_qtd - a.devedores.length, 'devedor', 'devedores')}</div></div>` : '')
                : '<div class="rel-vazio"><i class="bi bi-check-circle-fill me-1"></i> Nada atrasado hoje.</div>';
        };

        const linhasMaiores = (lista) => lista.map(d => `
            <div class="rel-row">
                <div class="who">${cliente(d.id, d.nome)}</div>
                <div class="val">${brl(d.valor_em_aberto)}${+d.valor_vencido ? `<span class="ctx loss">${brl(d.valor_vencido)} vencido</span>` : '<span class="ctx">em dia</span>'}</div>
            </div>`).join('');

        const renderMaiores = (D) => {
            const m = D.maiores;
            const grupos = D.tem_antecipacao
                ? [['Empréstimo · tomadores', m.emprestimo], ['Antecipação · cedentes', m.cedentes], ['Antecipação · sacados', m.sacados]]
                : [['', m.emprestimo]];
            const html = grupos.filter(([, l]) => l.length)
                .map(([t, l]) => (t ? `<div class="rel-sub">${t}</div>` : '') + linhasMaiores(l)).join('');
            $('maiores-lista').innerHTML = html || '<div class="rel-vazio">Nenhum saldo em aberto.</div>';
        };

        /** Barras por mês. Um tipo: uma cor, sem legenda. Dois tipos: empilhado com legenda. */
        const renderBarras = (id, serie, corUnica, D) => {
            const tipos = D.tem_antecipacao ? TIPOS : [['emprestimo', '', corUnica]];
            const card = $(id).closest('.rel-card');
            const vazio = tipos.every(([k]) => serie[k].every(v => !v));
            card.querySelector('[data-legend]').innerHTML = D.tem_antecipacao && !vazio
                ? TIPOS.map(([, n, c]) => `<span><i style="background:${c}"></i>${n}</span>`).join('') : '';
            charts[id]?.destroy();
            card.querySelector('.rel-chart-vazio').hidden = !vazio;
            $(id).style.visibility = vazio ? 'hidden' : '';
            charts[id] = new Chart($(id), {
                type: 'bar',
                data: {
                    labels: serie.meses,
                    datasets: tipos.map(([k, n, c]) => ({ label: n, data: serie[k], backgroundColor: c, borderRadius: 4, borderSkipped: 'bottom', maxBarThickness: 44 })),
                },
                options: {
                    responsive: true, maintainAspectRatio: false, layout: { padding: { top: 18, right: 14 } },
                    scales: {
                        x: { stacked: true, grid: { display: false }, ticks: { color: '#6c757d', font: { size: 11 }, maxRotation: 0, autoSkipPadding: 8 } },
                        y: { stacked: true, beginAtZero: true, grid: { color: '#eef1f5' }, border: { display: false }, ticks: { color: '#6c757d', font: { size: 11 }, callback: v => brlCurto(v), maxTicksLimit: 5 } },
                    },
                    plugins: {
                        legend: { display: false },
                        datalabels: {
                            anchor: 'end', align: 'top', color: '#495057', font: { size: 10, weight: '600' },
                            display: ctx => ctx.datasetIndex === ctx.chart.data.datasets.length - 1 && ctx.chart.width > 420,
                            formatter: (v, ctx) => { const t = ctx.chart.data.datasets.reduce((s, ds) => s + (ds.data[ctx.dataIndex] || 0), 0); return t > 0 ? brlCurto(t) : ''; },
                        },
                        tooltip: { callbacks: { label: c => (c.dataset.label ? c.dataset.label + ': ' : '') + brl(c.raw) } },
                    },
                },
            });
        };

        let pedido = 0;
        const carregar = async (period) => {
            const meu = ++pedido;
            try {
                const res = await fetch('api_dashboard_financeiro.php?period=' + encodeURIComponent(period));
                const json = await res.json();
                if (meu !== pedido) return; // outro período foi pedido no meio
                if (!json.success) throw new Error(json.message);
                const D = json.data;
                $('rel-erro').style.display = 'none';
                renderHoje(D);
                renderPeriodo(D);
                renderAtraso(D.hoje.atraso);
                renderMaiores(D);
                renderBarras('chartLucro', D.grafico_lucro_12m, COR_LUCRO, D);
                renderBarras('chartReceber', D.grafico_recebimentos, COR_RECEBER, D);
            } catch (err) {
                console.error('Relatório geral:', err);
                $('rel-erro').style.display = 'block';
            }
        };

        Chart.register(ChartDataLabels);
        document.querySelectorAll('[data-period]').forEach(btn => btn.addEventListener('click', () => {
            document.querySelectorAll('[data-period]').forEach(b => {
                b.classList.toggle('is-active', b === btn);
                b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
            });
            carregar(btn.dataset.period);
        }));
        carregar('this_month');
    });
    </script>
</body>
</html>
