import { api } from '../api.js';
import { h, money, today, fmtDate, monthLabel, shiftMonth, put, errorBox, fill } from '../ui.js';

const KINDS = { income: 'Receita', expense: 'Despesa', installment: 'Parcela', invoice: 'Fatura', closing: 'Fechamento', investment: 'Investimento', goal: 'Meta' };
const STATUS = { paid: 'pago', pending: 'pendente', overdue: 'atrasado', info: '' };

export async function calendarView(root) {
  let ym = today().slice(0, 7), sel = today();
  const grid = h('div', { class: 'cal', role: 'grid' }), detail = h('section', { class: 'panel' }), lbl = h('strong', { class: 'month-lbl', 'aria-live': 'polite' });
  const nav = (n) => h('button', { class: 'btn ghost small', type: 'button', 'aria-label': n < 0 ? 'Mês anterior' : 'Próximo mês', onclick: () => { ym = shiftMonth(ym, n); sel = ym === today().slice(0, 7) ? today() : ym + '-01'; load(); } }, n < 0 ? '‹' : '›');
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Calendário'), h('div', { class: 'row' }, nav(-1), lbl, nav(1))), grid,
    h('ul', { class: 'legend' }, Object.entries(KINDS).map(([k, t]) => h('li', {}, h('i', { class: 'dot k-' + k }), t))), detail);
  let events = [];
  async function load() {
    lbl.textContent = monthLabel(ym);
    try { events = (await api('GET', '/calendar?month=' + ym)).events; paint(); } catch (e) { fill(grid, errorBox(e, load)); }
  }
  function paint() {
    const [y, m] = ym.split('-').map(Number), first = new Date(y, m - 1, 1).getDay(), days = new Date(y, m, 0).getDate(), by = {};
    events.forEach(e => (by[e.date] ||= []).push(e));
    const cells = [...['D', 'S', 'T', 'Q', 'Q', 'S', 'S'].map((d, i) => h('div', { class: 'cal-h', role: 'columnheader', 'aria-label': ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][i] }, d)), ...Array(first).fill(0).map(() => h('div', { class: 'cal-x' }))];
    for (let d = 1; d <= days; d++) {
      const date = ym + '-' + String(d).padStart(2, '0'), ev = by[date] || [], kinds = [...new Set(ev.map(e => e.kind))];
      cells.push(h('button', { class: 'cal-d' + (date === today() ? ' today' : '') + (date === sel ? ' sel' : ''), type: 'button', role: 'gridcell', 'aria-selected': String(date === sel), 'aria-label': 'Dia ' + d + (ev.length ? ', ' + ev.length + (ev.length === 1 ? ' evento' : ' eventos') : ', sem eventos'), onclick: () => { sel = date; paint(); } },
        h('span', {}, d), h('span', { class: 'dots' }, kinds.slice(0, 5).map(k => h('i', { class: 'dot k-' + k })))));
    }
    grid.replaceChildren(...cells);
    const list = by[sel] || [];
    detail.replaceChildren(h('h2', {}, fmtDate(sel)), list.length ? h('ul', { class: 'mini' }, list.map(e => h('li', {}, h('span', {}, h('i', { class: 'dot k-' + e.kind }), ' ', h('b', {}, e.title), h('small', {}, ' ' + KINDS[e.kind] + (STATUS[e.status] ? ' · ' + STATUS[e.status] : '') + (e.who ? ' · ' + e.who : ''))), e.amount != null ? h('b', {}, money(e.amount)) : null)))
      : h('p', { class: 'empty' }, 'Nada previsto para este dia.'));
  }
  load();
}
