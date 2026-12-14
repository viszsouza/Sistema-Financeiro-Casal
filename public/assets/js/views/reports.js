import { api, state } from '../api.js';
import { h, select, field, money, fmtDate, today, put, fill, emptyState, errorBox } from '../ui.js';
import { refs } from '../store.js';

const cell = (v, t) => v === null || v === undefined || v === '' ? '' : t === 'money' ? money(v) : t === 'pct' ? Number(v).toFixed(1).replace('.', ',') + '%' : t === 'date' ? fmtDate(v) : String(v);
const PRESETS = [['month', 'Este mês'], ['prev', 'Mês anterior'], ['year', 'Este ano'], ['last12', 'Últimos 12 meses']];
function range(p) {
  const t = new Date(), y = t.getFullYear(), m = t.getMonth(), f = (d) => d.toLocaleDateString('sv-SE');
  if (p === 'prev') return [f(new Date(y, m - 1, 1)), f(new Date(y, m, 0))]; if (p === 'year') return [y + '-01-01', y + '-12-31']; if (p === 'last12') return [f(new Date(y, m - 11, 1)), f(new Date(y, m + 1, 0))];
  return [f(new Date(y, m, 1)), f(new Date(y, m + 1, 0))];
}

export async function reportsView(root) {
  const { reports } = await api('GET', '/reports'); let cur = reports[0], [from, to] = range('month'), user = '';
  const sel = select('kind', 'Relatório', reports.map(r => [r.key, r.title]), cur.key), kindS = sel.querySelector('select');
  const desc = h('p', { class: 'hint' }), box = h('div'), dl = h('div', { class: 'row' });
  const fi = h('input', { type: 'date', value: from, 'aria-label': 'Data inicial' }), ti = h('input', { type: 'date', value: to, 'aria-label': 'Data final' });
  const pres = h('div', { class: 'chips-row', role: 'group', 'aria-label': 'Atalhos de período' }, PRESETS.map(([k, t]) => h('button', { class: 'pchip', type: 'button', onclick: () => { [from, to] = range(k); fi.value = from; ti.value = to; load(); } }, t)));
  const us = select('user', 'Pessoa', [['', 'Todas'], ...refs.members.map(m => [m.id, m.name])], ''), usS = us.querySelector('select');
  const periodRow = h('div', { class: 'row custom' }, h('span', {}, 'De'), fi, h('span', {}, 'até'), ti, h('button', { class: 'btn small', type: 'button', onclick: () => { from = fi.value; to = ti.value; load(); } }, 'Gerar'));
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Relatórios')), h('section', { class: 'panel' }, sel, desc, pres, periodRow, us, dl), box);
  const qs = () => { const q = new URLSearchParams(); if (cur.period) { q.set('from', from); q.set('to', to); } if (user && cur.user) q.set('user', user); return q; };
  kindS.addEventListener('change', () => { cur = reports.find(r => r.key === kindS.value); load(); }); usS.addEventListener('change', () => { user = usS.value; load(); });
  async function load() {
    desc.textContent = cur.description; pres.hidden = periodRow.hidden = !cur.period; us.hidden = !cur.user; if (!cur.user) user = '';
    const q = qs(); const base = 'api/reports/' + cur.key; const link = (f, t) => h('a', { class: 'btn small ghost', href: base + '?' + new URLSearchParams([...q, ['format', f]]), download: '' }, t);
    fill(dl, link('pdf', '⬇ Baixar PDF'), link('csv', '⬇ Baixar CSV (Excel)'));
    fill(box, h('p', { class: 'boot' }, 'Gerando…'));
    try { paint(await api('GET', '/reports/' + cur.key + '?' + q)); } catch (e) { fill(box, errorBox(e, load)); }
  }
  function paint(r) {
    const num = (c) => c.type !== 'text' && c.type !== 'date';
    const tr = (row, bold) => h('tr', { class: bold || row.bold ? 'tot' : '' }, r.columns.map(c => h(num(c) ? 'td' : 'td', { class: num(c) ? 'num' : '' }, cell(row[c.key], c.type))));
    fill(box, h('section', { class: 'panel' }, h('h2', {}, r.title), r.period ? h('p', { class: 'hint' }, fmtDate(r.period.from) + ' a ' + fmtDate(r.period.to)) : null,
      r.rows.length ? h('div', { class: 'tbl-wrap' }, h('table', { class: 'rep' }, h('thead', {}, h('tr', {}, r.columns.map(c => h('th', { class: num(c) ? 'num' : '', scope: 'col' }, c.label)))), h('tbody', {}, r.rows.map(x => tr(x, false)), r.totals ? tr(r.totals, true) : null))) : emptyState('Nada para mostrar neste período.'),
      r.notes.map(n => h('p', { class: 'hint' }, n))));
  }
  load();
}
