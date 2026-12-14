import { api } from '../api.js';
import { h, field, select, form, modal, toast, money, cents, inputMoney, today, monthLabel, shiftMonth, emptyState, put, fill, errorBox } from '../ui.js';

const LEVEL = { ok: ['', ''], info: ['Aviso · 50%', 'info'], alert: ['Alerta · 80%', 'wait'], reached: ['Orçamento atingido', 'late'] };

export async function budgetView(root) {
  let ym = today().slice(0, 7);
  const lbl = h('strong', { class: 'month-lbl', 'aria-live': 'polite' }), body = h('div');
  const nav = (n) => h('button', { class: 'btn ghost small', type: 'button', 'aria-label': n < 0 ? 'Mês anterior' : 'Próximo mês', onclick: () => { ym = shiftMonth(ym, n); load(); } }, n < 0 ? '‹' : '›');
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Orçamento'), h('div', { class: 'row' }, nav(-1), lbl, nav(1))), body);
  async function load() { lbl.textContent = monthLabel(ym); try { paint(await api('GET', '/budgets?month=' + ym)); } catch (e) { fill(body, errorBox(e, load)); } }
  const after = (msg) => { if (msg) toast(msg); load(); };

  function openLimit(it, cat) {
    let m; const f = form([h('p', {}, h('b', {}, it ? it.name : cat.name), it ? ' · gasto no mês ' + money(it.spent) : ' · gasto no mês ' + money(cat.spent)), field('limit', 'Limite do mês', 'text', { inputmode: 'decimal', placeholder: '0,00', value: it ? inputMoney(it.limit) : '' })],
      async (d) => { await api('PUT', '/budgets', { category_id: it ? it.category_id : cat.category_id, month: ym, limit: cents(d.limit, 'limit', 'Limite') }); m.close(); after('Orçamento salvo.'); }, 'Salvar',
      { extra: it ? h('button', { class: 'btn ghost danger', type: 'button', onclick: async () => { try { await api('DELETE', '/budgets/' + it.id); m.close(); after('Orçamento removido.'); } catch (e) { toast(e.message, 'error'); } } }, 'Remover') : null });
    m = modal(it ? 'Editar limite' : 'Definir limite', f);
  }
  function paint(d) {
    const t = d.totals;
    fill(body,
      d.items.length ? h('section', { class: 'panel hero' }, h('span', {}, 'Consumo do orçamento'), h('b', { class: 'big' }, Math.round(t.pct) + '%'),
        h('div', { class: 'meter', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': Math.min(100, Math.round(t.pct)), 'aria-label': 'Consumo total do orçamento' }, h('span', { class: t.pct >= 100 ? 'hot' : t.pct >= 80 ? 'warm' : '', style: 'width:' + Math.min(100, t.pct) + '%' })),
        h('small', { class: 'hint' }, money(t.spent) + ' de ' + money(t.limit) + ' nas categorias com limite')) : null,
      d.items.length ? h('ul', { class: 'cards' }, d.items.map(i => { const [txt, cls] = LEVEL[i.level];
        return h('li', { class: 'card-item col' }, h('div', { class: 'row between' }, h('b', {}, i.name), txt ? h('span', { class: 'badge ' + cls }, txt) : null),
          h('div', { class: 'meter', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': Math.min(100, Math.round(i.pct)), 'aria-label': 'Consumo de ' + i.name }, h('span', { class: i.level === 'reached' ? 'hot' : i.level === 'alert' ? 'warm' : '', style: 'width:' + Math.min(100, i.pct) + '%' })),
          h('div', { class: 'row between' }, h('span', {}, h('b', {}, money(i.spent)), ' de ' + money(i.limit) + ' · ' + Math.round(i.pct) + '%'), h('span', { class: 'hint' }, i.remaining >= 0 ? 'sobram ' + money(i.remaining) : 'passou ' + money(-i.remaining))),
          h('div', { class: 'row end' }, h('button', { class: 'btn ghost small', type: 'button', onclick: () => openLimit(i) }, 'Editar limite'))); }))
        : emptyState('Você ainda não definiu limites para ' + monthLabel(ym) + '.', null),
      h('div', { class: 'row' }, h('button', { class: 'btn small ghost', type: 'button', onclick: async () => { try { const r = await api('POST', '/budgets/copy', { from: shiftMonth(ym, -1), to: ym }); after(r.copied ? 'Limites copiados do mês anterior.' : 'Nada novo para copiar do mês anterior.'); } catch (e) { toast(e.message, 'error'); } } }, 'Copiar limites do mês anterior')),
      d.without_budget.length ? h('section', { class: 'panel' }, h('h2', {}, 'Categorias sem limite'), h('ul', { class: 'mini' }, d.without_budget.map(c => h('li', {}, h('span', {}, h('b', {}, c.name), h('small', {}, c.spent ? ' gasto ' + money(c.spent) : ' sem gastos')), h('button', { class: 'btn ghost small', type: 'button', onclick: () => openLimit(null, c) }, 'Definir limite'))))) : null);
  }
  load();
}
