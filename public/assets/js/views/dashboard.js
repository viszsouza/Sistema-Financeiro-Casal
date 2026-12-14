import { api, state } from '../api.js';
import { h, money, today, fmtDate, put, fill, loading, emptyState, errorBox } from '../ui.js';
import { openTxForm } from './transactions.js';
import { groupedBars, lineChart, donut, hbars, monthShort, PALETTE } from '../charts.js';
import { refreshView } from '../app.js';
import { insightItem } from './insights.js';

const PERIODS = [['today', 'Hoje'], ['week', 'Esta semana'], ['month', 'Este mês'], ['prev_month', 'Mês anterior'], ['next_month', 'Próximo mês'], ['year', 'Este ano'], ['custom', 'Personalizado']];
const GROUPS = { essential: 'Gastos essenciais', personal: 'Gastos pessoais', leisure: 'Lazer', investment: 'Investimentos', reserve: 'Reserva', debt: 'Dívidas', ungrouped: 'Sem grupo' };
const P = { period: 'month', from: '', to: '' };           // o filtro persiste enquanto o usuário navega
const pct = (v, d = 1) => (v == null ? '—' : v.toFixed(d).replace('.', ',') + '%');
const panel = (title, ...kids) => h('section', { class: 'panel' }, h('h2', {}, title), ...kids);

/** Variação em relação ao período anterior. goodUp: true quando subir é bom (receita, investimento). */
function deltaRow(label, cur, prev, goodUp) {
  let txt = '—', cls = 'flat';
  if (prev === 0 && cur > 0) txt = 'novo'; else if (prev > 0) { const p = ((cur - prev) / prev) * 100; txt = (p > 0 ? '▲ +' : p < 0 ? '▼ ' : '') + p.toFixed(0) + '%'; if (Math.abs(p) >= 1) cls = (p > 0) === goodUp ? 'good' : 'bad'; }
  return h('li', { class: 'cmp' }, h('span', {}, label), h('span', { class: 'cmp-v' }, h('b', {}, money(cur)), h('small', {}, 'antes ' + money(prev))), h('span', { class: 'delta ' + cls }, txt));
}

export async function dashboardView(root) {
  const chips = h('div', { class: 'chips-row', role: 'group', 'aria-label': 'Período' }, PERIODS.map(([k, t]) => h('button', { type: 'button', class: 'pchip', 'aria-pressed': String(P.period === k), 'data-k': k,
    onclick: () => { P.period = k; chips.querySelectorAll('.pchip').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.k === k))); custom.hidden = k !== 'custom'; if (k !== 'custom') load(); } }, t)));
  const fi = h('input', { type: 'date', value: P.from || today().slice(0, 8) + '01', 'aria-label': 'Data inicial' }), ti = h('input', { type: 'date', value: P.to || today(), 'aria-label': 'Data final' });
  const cerr = h('span', { class: 'err', role: 'alert' });
  const custom = h('div', { class: 'row custom', hidden: P.period !== 'custom' }, fi, h('span', {}, 'até'), ti, h('button', { class: 'btn small', type: 'button', onclick: () => {
    if (!fi.value || !ti.value || fi.value > ti.value) { cerr.textContent = 'Informe um período válido.'; return; } cerr.textContent = ''; P.from = fi.value; P.to = ti.value; load(); } }, 'Aplicar'), cerr);
  const sub = h('span', { class: 'hint' }), content = h('div', { class: 'dash' });
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Olá, ' + state.user.name.split(' ')[0]), sub), chips, custom, content);

  async function load() {
    content.replaceChildren(loading());
    try { const q = new URLSearchParams({ period: P.period }); if (P.period === 'custom') { q.set('from', P.from); q.set('to', P.to); } const [d, ck] = await Promise.all([api('GET', '/dashboard?' + q), api('GET', '/onboarding').catch(() => null)]); paint(d, ck); }
    catch (e) { fill(content, errorBox(e, load)); }
  }

  function paint(d, ck) {
    const s = d.summary, r = d.range, pv = d.previous, people = d.couple.people;
    sub.textContent = fmtDate(r.from) + (r.from === r.to ? '' : ' a ' + fmtDate(r.to));
    const stat = (l, v, c, note) => h('div', { class: 'stat ' + c }, h('span', {}, l), h('b', {}, money(v)), note ? h('small', {}, note) : null);
    const empty = s.income + s.expense + s.investment === 0;
    const months = d.monthly.map(m => monthShort(m.month)), mm = d.monthly;
    const catTop = d.categories.slice(0, 6), rest = d.categories.slice(6).reduce((a, c) => a + c.amount, 0);
    const catItems = [...catTop.map((c, i) => ({ label: c.name, value: c.amount, color: PALETTE[i] })), ...(rest ? [{ label: 'Outras', value: rest, color: '#9AA9A5' }] : [])];

    /* casal */
    const personCard = (p) => h('div', { class: 'person-card', style: '--pc:' + p.color }, h('b', {}, p.name),
      h('dl', {}, h('dt', {}, 'Receitas'), h('dd', {}, money(p.income)), h('dt', {}, 'Gastos'), h('dd', {}, money(p.expense)), h('dt', {}, 'Investimentos'), h('dd', {}, money(p.investment)), h('dt', {}, 'Economizou'), h('dd', { class: p.saved < 0 ? 'neg' : '' }, money(p.saved))));
    const share = (title, key) => { const tot = people.reduce((a, p) => a + p[key.replace('_share', '')], 0);
      return h('div', { class: 'share' }, h('span', { class: 'hint' }, title), tot ? h('div', { class: 'share-bar', role: 'img', 'aria-label': title + ': ' + people.map(p => p.name + ' ' + pct(p[key])).join(', ') }, people.map(p => h('span', { style: `width:${p[key]}%;background:${p.color}`, title: p.name + ' ' + pct(p[key]) }, p[key] >= 12 ? pct(p[key], 0) : ''))) : h('div', { class: 'share-bar empty' }),
        h('div', { class: 'share-legend' }, people.map(p => h('span', {}, h('i', { class: 'dot', style: 'background:' + p.color }), p.name + ' ' + pct(p[key])))));
    };
    const sumP = (k) => people.reduce((a, p) => a + p[k], 0);

    /* saúde */
    const hl = d.health, hcls = hl.score == null ? 'none' : hl.score >= 75 ? 'good' : hl.score >= 50 ? 'mid' : 'low';
    const health = panel('Saúde financeira', h('div', { class: 'health' },
      h('div', { class: 'ring ' + hcls, style: '--p:' + (hl.score || 0), role: 'img', 'aria-label': hl.score == null ? 'Sem dados' : 'Nota ' + hl.score + ' de 100, ' + hl.level }, h('div', {}, h('b', {}, hl.score == null ? '—' : hl.score), h('small', {}, hl.level))),
      h('ul', { class: 'criteria' }, hl.criteria.map(c => h('li', {}, h('div', { class: 'row between' }, h('span', {}, c.name), h('small', {}, c.score == null ? 'sem dados' : c.score + '/100 · peso ' + c.weight)),
        h('div', { class: 'meter', 'aria-hidden': 'true' }, h('span', { class: c.score == null ? '' : c.score >= 75 ? '' : c.score >= 50 ? 'warm' : 'hot', style: 'width:' + (c.score || 0) + '%' })), h('small', { class: 'hint' }, c.value || 'Lance dados para avaliar este critério.'))))),
      h('details', { class: 'chart-data' }, h('summary', {}, 'Como calculamos'), h('ul', { class: 'rules' }, hl.criteria.map(c => h('li', {}, h('b', {}, c.name + ' (peso ' + c.weight + '): '), c.rule)), h('li', {}, 'A nota é a média ponderada dos critérios com dados. ' + hl.note))));

    /* distribuição da renda */
    const dist = d.distribution, used = Object.values(dist.groups).reduce((a, b) => a + b, 0);
    const distItems = dist.income > 0 ? [...Object.entries(dist.groups).filter(([, v]) => v > 0).map(([k, v], i) => ({ label: GROUPS[k], value: v, text: pct(v / dist.income * 100) + ' · ' + money(v), color: PALETTE[i % 8] })), ...(dist.income > used ? [{ label: 'Sobra', value: dist.income - used, text: pct((dist.income - used) / dist.income * 100) + ' · ' + money(dist.income - used), color: '#1E7A4C' }] : [])] : [];

    fill(content,
      h('section', { class: 'panel hero' }, h('span', {}, 'Saldo atual nas contas'), h('b', { class: 'big' }, money(s.current_balance)),
        h('small', { class: 'hint' }, 'Disponível após as contas a pagar até ' + fmtDate(r.to) + ': ', h('b', { class: s.available < 0 ? 'neg' : '' }, money(s.available)))),
      h('div', { class: 'stats' }, stat('Receitas', s.income, 'pos', 'recebido ' + money(s.income_paid)), stat('Despesas', s.expense, 'neg', 'pago ' + money(s.expense_paid)), stat('Investimentos', s.investment, '', 'aportado ' + money(s.investment_paid)),
        stat('Resultado do período', s.balance_period, s.balance_period < 0 ? 'neg' : 'pos', 'receitas − despesas − investimentos'), stat('Total investido', s.total_invested, '', s.investments_return == null ? 'soma dos aportes' : 'rentabilidade ' + money(s.investments_return)), stat('Parcelas futuras', s.installments_future, '', s.accounts_count + (s.accounts_count === 1 ? ' conta' : ' contas')),
        stat('Total de dívidas', s.total_debts, s.total_debts ? 'neg' : '', 'saldo devedor'), stat('Patrimônio líquido', s.net_worth, s.net_worth < 0 ? 'neg' : 'pos', 'ativos − passivos')),
      s.overdue.count ? h('div', { class: 'alert error' }, `Você tem ${s.overdue.count} ${s.overdue.count === 1 ? 'conta vencida' : 'contas vencidas'} (${money(s.overdue.total)}). `, h('a', { href: '#/pagar' }, 'Ver contas a pagar')) : null,
      ck && !ck.needed && !ck.dismissed && !ck.completed ? panel('Primeiros passos', h('p', { class: 'hint' }, ck.done_count + ' de ' + ck.steps.length + ' concluídos'), h('div', { class: 'meter', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': ck.steps.length, 'aria-valuenow': ck.done_count, 'aria-label': 'Primeiros passos concluídos' }, h('span', { style: 'width:' + (ck.done_count / ck.steps.length * 100) + '%' })),
        h('ul', { class: 'checklist' }, ck.steps.map(x => h('li', { class: x.done ? 'done' : '' }, h('span', { class: 'tick', 'aria-hidden': 'true' }, x.done ? '✓' : ''), h('a', { href: '#/' + x.route }, x.title), x.done ? h('span', { class: 'sr' }, ' (concluído)') : null))),
        h('button', { class: 'btn ghost small', type: 'button', onclick: async () => { try { await api('POST', '/onboarding/dismiss'); load(); } catch (e) { /* mantém o painel */ } } }, 'Dispensar')) : null,
      empty ? panel('Sem lançamentos neste período', emptyState('Você ainda não possui lançamentos neste período.', '+ Adicionar lançamento', () => openTxForm(null, refreshView))) : null,
      d.upcoming.length ? panel('Próximos vencimentos', h('ul', { class: 'mini' }, d.upcoming.map(i => h('li', {}, h('span', {}, h('b', {}, i.description), h('small', {}, ' ' + fmtDate(i.due))), h('b', { class: i.status === 'overdue' ? 'neg' : '' }, money(i.amount))))), h('a', { href: '#/pagar' }, 'Ver todas as contas')) : null,
      d.insights.length ? panel('Insights financeiros', h('ul', { class: 'insights' }, d.insights.map(insightItem)), h('a', { href: '#/insights' }, 'Ver todos os insights'), h('p', { class: 'hint' }, 'Baseados apenas nos dados registrados.')) : null,
      d.budget.alerts.length || d.budget.totals.limit ? panel('Orçamento do mês', h('p', { class: 'hint' }, 'Consumo total: ' + Math.round(d.budget.totals.pct) + '% (' + money(d.budget.totals.spent) + ' de ' + money(d.budget.totals.limit) + ')'),
        d.budget.alerts.length ? h('ul', { class: 'hbars' }, d.budget.alerts.map(a => h('li', {}, h('div', { class: 'hb-top' }, h('span', {}, a.name), h('b', {}, Math.round(a.pct) + '% · ' + (a.level === 'reached' ? 'atingido' : a.level === 'alert' ? 'alerta' : 'aviso'))),
          h('div', { class: 'hb-bar' }, h('span', { style: `width:${Math.min(100, a.pct)}%;background:${a.level === 'reached' ? 'var(--danger)' : a.level === 'alert' ? 'var(--b)' : 'var(--a)'}` }))))) : h('p', { class: 'empty' }, 'Nenhuma categoria passou de 50% do limite.'), h('a', { href: '#/orcamento' }, 'Ver orçamento')) : null,
      d.goals.length ? panel('Metas', h('ul', { class: 'hbars' }, d.goals.map(g => h('li', {}, h('div', { class: 'hb-top' }, h('span', {}, g.name), h('b', {}, Math.round(g.progress) + '%')), h('div', { class: 'hb-bar' }, h('span', { style: `width:${g.progress}%;background:var(--a)` })),
        h('small', {}, money(g.current_amount) + ' de ' + money(g.target_amount) + (g.monthly_needed ? ' · guarde ' + money(g.monthly_needed) + '/mês' : ''))))), h('a', { href: '#/metas' }, 'Ver metas')) : null,
      d.emergency.months != null ? panel('Reserva de emergência', h('p', {}, h('b', {}, String(d.emergency.months).replace('.', ',') + ' meses'), ' de despesas cobertos (meta: ' + d.emergency.target_months + ').'), h('div', { class: 'meter', 'aria-hidden': 'true' }, h('span', { class: d.emergency.progress >= 100 ? '' : d.emergency.progress >= 50 ? 'warm' : 'hot', style: 'width:' + d.emergency.progress + '%' })), h('a', { href: '#/reserva' }, 'Ver reserva')) : null,
      panel('Comparação do casal', h('p', { class: 'hint' }, 'Uma visão para organizar as finanças juntos. Gastos compartilhados entram pela divisão combinada.'),
        h('div', { class: 'people-cards' }, people.map(personCard)),
        h('div', { class: 'shares' }, share('Participação nas despesas', 'expense_share'), share('Participação nas receitas', 'income_share')),
        h('div', { class: 'total-row' }, h('span', {}, 'Total conjunto'), h('span', {}, 'Receitas ', h('b', {}, money(sumP('income')))), h('span', {}, 'Gastos ', h('b', {}, money(sumP('expense')))), h('span', {}, 'Investimentos ', h('b', {}, money(sumP('investment')))), h('span', {}, 'Economizaram ', h('b', {}, money(sumP('saved'))))),
        d.couple.shared_expense ? h('p', { class: 'hint' }, 'Despesas compartilhadas no período: ' + money(d.couple.shared_expense)) : null),
      panel('Este período × anterior', h('ul', { class: 'cmps' }, deltaRow('Receitas', s.income, pv.income, true), deltaRow('Despesas', s.expense, pv.expense, false), deltaRow('Investimentos', s.investment, pv.investment, true)),
        d.categories.length ? h('details', { class: 'chart-data' }, h('summary', {}, 'Comparação por categoria'), h('ul', { class: 'cmps' }, d.categories.slice(0, 8).map(c => deltaRow(c.name, c.amount, c.previous, false)))) : null),
      panel('Receitas × despesas', groupedBars({ labels: months, series: [{ name: 'Receitas', color: '#1E7A4C', values: mm.map(m => m.income) }, { name: 'Despesas', color: '#C2410C', values: mm.map(m => m.expense) }], label: 'Receitas e despesas por mês' }),
        h('p', { class: 'hint' }, 'Inclui lançamentos pendentes (previstos).')),
      panel('Despesas por categoria', catItems.length ? donut({ items: catItems, label: 'Despesas por categoria', centerTop: money(s.expense).replace(/\s/g, ' '), centerBottom: 'no período' }) : h('p', { class: 'empty' }, 'Sem despesas neste período.')),
      panel('Despesas de cada pessoa', hbars(people.map(p => ({ label: p.name, value: p.expense, color: p.color, sub: p.expense_share == null ? '' : pct(p.expense_share) + ' das despesas' })))),
      panel('Evolução do saldo', lineChart({ labels: months, series: [{ name: 'Saldo nas contas', color: '#0F7B6C', values: mm.map(m => m.balance) }], label: 'Evolução do saldo nas contas ao fim de cada mês' })),
      panel('Evolução dos investimentos', lineChart({ labels: months, series: [{ name: 'Aportes acumulados', color: '#6B4FBB', values: mm.map(m => m.invested_total) }], label: 'Aportes acumulados ao fim de cada mês' }), h('p', { class: 'hint' }, 'Soma dos aportes lançados. A rentabilidade entra com o módulo de investimentos.')),
      panel('Para onde vai a renda', distItems.length ? hbars(distItems, dist.income) : h('p', { class: 'empty' }, 'Lance receitas no período para ver a distribuição.')),
      health,
      panel('Últimos lançamentos', d.recent.length ? h('ul', { class: 'mini' }, d.recent.map(x => h('li', {}, h('span', {}, h('b', {}, x.description), h('small', {}, ' ' + fmtDate(x.date) + (x.responsible_name ? ' · ' + x.responsible_name : ''))),
        h('b', { class: 'amt ' + x.type }, (x.type === 'income' ? '+ ' : '− ') + money(x.amount))))) : emptyState('Você ainda não possui lançamentos registrados.', '+ Adicionar primeiro lançamento', () => openTxForm(null, refreshView))));
  }
  load();
}
