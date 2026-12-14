import { api } from '../api.js';
import { h, money, today, monthLabel, shiftMonth, put, fill, errorBox } from '../ui.js';
import { groupedBars, monthShort } from '../charts.js';

export async function planningView(root) {
  let ym = today().slice(0, 7);
  const lbl = h('strong', { class: 'month-lbl', 'aria-live': 'polite' }), body = h('div', { class: 'dash' });
  const nav = (n) => h('button', { class: 'btn ghost small', type: 'button', 'aria-label': n < 0 ? 'Mês anterior' : 'Próximo mês', onclick: () => { ym = shiftMonth(ym, n); load(); } }, n < 0 ? '‹' : '›');
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Planejamento do mês'), h('div', { class: 'row' }, nav(-1), lbl, nav(1))), body);
  async function load() {
    lbl.textContent = monthLabel(ym);
    try { paint(await api('GET', '/planning?month=' + ym)); } catch (e) { fill(body, errorBox(e, load)); }
  }
  function paint(d) {
    const m = d.month, line = (sign, label, v, cls = '') => h('li', { class: 'eq ' + cls }, h('span', { class: 'eq-s', 'aria-hidden': 'true' }, sign), h('span', {}, label), h('b', {}, money(v)));
    const msg = m.balance > 0
      ? h('p', {}, 'Vocês podem gastar até ', h('b', {}, money(d.spendable)), ' a mais neste mês sem comprometer o planejamento', d.per_day != null ? ' (cerca de ' + money(d.per_day) + ' por dia nos ' + d.days_left + (d.days_left === 1 ? ' dia restante).' : ' dias restantes).') : '.')
      : m.balance < 0 ? h('p', {}, 'O que já está lançado passa da receita prevista em ', h('b', { class: 'neg' }, money(-m.balance)), '. Vale revisar as despesas ou os aportes do mês.')
      : h('p', {}, 'Receitas e compromissos estão empatados: qualquer gasto novo passa do planejado.');
    fill(body,
      h('section', { class: 'panel' }, h('h2', {}, 'Planejamento de ' + monthLabel(ym)),
        h('ul', { class: 'equation' }, line('', 'Receitas previstas', m.income, 'pos'), line('−', 'Despesas previstas', m.expense), line('−', 'Parcelamentos', m.installments), line('−', 'Investimentos planejados', m.investment),
          h('li', { class: 'eq total ' + (m.balance < 0 ? 'neg' : 'pos') }, h('span', { class: 'eq-s', 'aria-hidden': 'true' }, '='), h('span', {}, 'Saldo previsto'), h('b', {}, money(m.balance)))),
        h('div', { class: 'callout' }, msg), h('p', { class: 'hint' }, d.note)),
      h('section', { class: 'panel' }, h('h2', {}, 'Previsão dos próximos 3 meses'),
        groupedBars({ labels: d.forecast.map(f => monthShort(f.month)), series: [{ name: 'Receitas previstas', color: '#1E7A4C', values: d.forecast.map(f => f.income) }, { name: 'Despesas previstas', color: '#C2410C', values: d.forecast.map(f => f.expense + f.installments) }, { name: 'Investimentos', color: '#6B4FBB', values: d.forecast.map(f => f.investment) }], label: 'Previsão de receitas, despesas e investimentos' }),
        h('ul', { class: 'cmps' }, d.forecast.map(f => h('li', { class: 'cmp' }, h('span', {}, h('b', {}, monthLabel(f.month).replace(/ de \d+$/, ''))), h('span', { class: 'cmp-v' }, h('small', {}, 'Receita ' + money(f.income) + ' · Despesas ' + money(f.expense + f.installments)), h('small', {}, 'Investimentos ' + money(f.investment))), h('b', { class: f.balance < 0 ? 'neg' : 'pos' }, money(f.balance))))),
        h('p', { class: 'hint' }, 'Meses mais distantes ficam completos conforme as recorrências e parcelas são geradas.')));
  }
  load();
}
