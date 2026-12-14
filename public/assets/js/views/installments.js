import { api } from '../api.js';
import { h, toast, money, fmtDate, emptyState, put } from '../ui.js';
import { refreshView } from '../app.js';
import { openPurchaseForm } from './purchase.js';

const mLabel = (ym) => { const [y, m] = ym.split('-'); return ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'][+m - 1] + '/' + y.slice(2); };

export async function installmentsView(root) {
  const d = await api('GET', '/installments');
  const open = d.installments.filter(x => x.remaining_count > 0), done = d.installments.filter(x => x.remaining_count === 0);
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Parcelamentos'), h('button', { class: 'btn small', type: 'button', onclick: () => openPurchaseForm() }, '+ Compra parcelada')));
  if (!d.installments.length) return put(root, emptyState('Você ainda não possui compras parceladas.', '+ Registrar compra parcelada', () => openPurchaseForm()));
  const max = Math.max(1, ...d.by_month.map(m => m.amount));
  put(root, h('section', { class: 'panel hero' }, h('span', {}, 'Comprometimento futuro com parcelas'), h('b', { class: 'big' }, money(d.future_commitment)),
    d.by_month.length ? h('div', { class: 'bars', role: 'img', 'aria-label': 'Parcelas a pagar por mês' }, d.by_month.slice(0, 12).map(m => h('div', { class: 'bar' }, h('span', { class: 'bar-fill', style: 'height:' + Math.max(6, Math.round(m.amount / max * 100)) + '%', title: money(m.amount) }), h('small', {}, mLabel(m.month))))) : null));
  const card = (x) => {
    const pct = Math.round(x.paid_count / x.total_installments * 100);
    return h('li', { class: 'card-item col' },
      h('div', { class: 'row between' }, h('div', {}, h('b', {}, x.description), h('small', {}, [x.card_name || 'Sem cartão', x.responsible_name].filter(Boolean).join(' · '))), h('b', { class: 'big-s' }, money(x.installment_amount) + ' × ' + x.total_installments)),
      h('div', { class: 'meter', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': pct, 'aria-label': 'Parcelas pagas' }, h('span', { style: 'width:' + pct + '%' })),
      h('div', { class: 'row between' }, h('span', {}, x.paid_count + ' de ' + x.total_installments + ' pagas · ' + (x.remaining_count ? 'restam ' + x.remaining_count : 'quitado')), h('span', { class: 'hint' }, 'Total ' + money(x.total_amount))),
      x.remaining_count ? h('p', { class: 'hint' }, 'Próxima: ', h('b', {}, money(x.next_amount)), ' em ' + fmtDate(x.next_date) + ' · Restante: ' + money(x.remaining_amount)) : null,
      x.remaining_count && x.can_delete ? h('div', { class: 'row end' }, h('button', { class: 'btn ghost small danger', type: 'button', onclick: async () => {
        if (!confirm('Cancelar as ' + x.remaining_count + ' parcelas restantes de "' + x.description + '"? As já pagas continuam no histórico.')) return;
        try { await api('DELETE', '/purchases/' + x.id); toast('Parcelas restantes canceladas.'); refreshView(); } catch (e) { toast(e.message, 'error'); } } }, 'Cancelar restantes')) : null);
  };
  put(root, open.length ? h('ul', { class: 'cards' }, open.map(card)) : h('p', { class: 'empty' }, 'Nenhum parcelamento em andamento.'),
    done.length ? h('details', { class: 'filters' }, h('summary', {}, 'Quitados (' + done.length + ')'), h('ul', { class: 'cards', style: 'margin-top:.7rem' }, done.map(card))) : null);
}
