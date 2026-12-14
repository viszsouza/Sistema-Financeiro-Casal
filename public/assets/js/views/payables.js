import { api } from '../api.js';
import { h, form, select, field, modal, toast, money, fmtDate, today, emptyState, put } from '../ui.js';
import { refs } from '../store.js';
import { refreshView } from '../app.js';
import { openInvoice } from './cards.js';

const TABS = [['overdue', 'Vencidas'], ['today', 'Hoje'], ['week', 'Próx. 7 dias'], ['month', 'Próx. 30 dias'], ['paid', 'Pagas']];
const after = (msg) => { toast(msg); refreshView(); };

function payBill(it) {
  let m;
  const f = form([h('p', {}, h('b', {}, it.description), ' — ', money(it.amount), ' · vence em ' + fmtDate(it.due)),
    select('bank_account_id', 'Pago com a conta', [['', 'Não informar'], ...refs.banks.map(b => [b.id, b.name])], it.bank_account_id || '')],
    async (d) => { await api('POST', '/transactions/' + it.id + '/status', { status: 'paid', bank_account_id: d.bank_account_id || null }); m.close(); after('Conta marcada como paga.'); }, 'Marcar como paga');
  m = modal('Pagar conta', f);
}
function payInvoice(it) {
  let m;
  const f = form([h('p', {}, h('b', {}, it.description), ' — ', money(it.amount), ' · vence em ' + fmtDate(it.due)),
    select('bank_account_id', 'Pagar com a conta', [['', 'Escolha…'], ...refs.banks.map(b => [b.id, b.name + ' (' + money(b.balance) + ')'])], ''), field('paid_at', 'Data do pagamento', 'date', { value: today() })],
    async (d) => { await api('POST', `/cards/${it.card_id}/invoice/pay`, { due_date: it.due, bank_account_id: d.bank_account_id || null, paid_at: d.paid_at }); m.close(); after('Fatura paga.'); }, 'Pagar fatura');
  m = modal('Pagar fatura', f);
}

export async function payablesView(root) {
  const d = await api('GET', '/payables'); let tab = ['overdue', 'today', 'week', 'month'].find(k => d.buckets[k].length) || 'week';
  const tabs = h('div', { class: 'tabs', role: 'tablist' }, TABS.map(([k, t]) => h('button', { class: 'tab', role: 'tab', type: 'button', 'data-k': k, onclick: () => { tab = k; paint(); } }, t + (k !== 'paid' && d.counts[k] ? ' (' + d.counts[k] + ')' : ''))));
  const box = h('div'), alertBox = h('div');
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Contas a pagar')), alertBox, tabs, box);
  const dueTxt = (due) => { const diff = Math.round((new Date(due + 'T12:00:00') - new Date(today() + 'T12:00:00')) / 86400000); return diff === 0 ? 'vence hoje' : diff === 1 ? 'vence amanhã' : diff < 0 ? 'venceu há ' + (-diff) + (diff === -1 ? ' dia' : ' dias') : 'vence em ' + diff + ' dias'; };
  if (d.counts.overdue) alertBox.append(h('div', { class: 'alert error' }, `Você tem ${d.counts.overdue} ${d.counts.overdue === 1 ? 'conta vencida' : 'contas vencidas'} (${money(d.totals.overdue)}).`));
  else if (d.counts.today) alertBox.append(h('div', { class: 'alert notice' }, `${d.counts.today} ${d.counts.today === 1 ? 'conta vence hoje' : 'contas vencem hoje'} (${money(d.totals.today)}).`));
  function paint() {
    tabs.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.k === tab)));
    const list = d.buckets[tab];
    if (!list.length) return box.replaceChildren(emptyState(tab === 'paid' ? 'Nenhuma conta paga nos últimos 60 dias.' : 'Nada por aqui. 🎉'.replace(' 🎉', '')));
    box.replaceChildren(h('p', { class: 'hint' }, 'Total: ', h('b', {}, money(d.totals[tab]))), h('ul', { class: 'cards' }, list.map(it => h('li', { class: 'card-item' },
      h('div', {}, h('b', {}, it.description), h('small', {}, [tab === 'paid' ? 'em ' + fmtDate(it.due) : fmtDate(it.due) + ' · ' + dueTxt(it.due), it.responsible_name, it.category_name, it.kind === 'invoice' ? it.count + (it.count === 1 ? ' compra' : ' compras') : null, it.recurring ? 'Recorrente' : null, it.installment ? 'Parcela' : null].filter(Boolean).join(' · '))),
      h('div', { class: 'row' }, h('b', { class: 'big-s ' + (it.status === 'overdue' ? 'neg' : '') }, money(it.amount)),
        it.kind === 'bill' && tab !== 'paid' ? h('button', { class: 'btn small', type: 'button', onclick: () => payBill(it) }, 'Pagar') : null,
        it.kind === 'invoice' ? h('button', { class: 'btn small', type: 'button', onclick: () => payInvoice(it) }, 'Pagar fatura') : null,
        it.kind === 'invoice' ? h('button', { class: 'btn small ghost', type: 'button', onclick: () => openInvoice(refs.cards.find(c => c.id === it.card_id) || { id: it.card_id, name: it.description }, it.due.slice(0, 7)) }, 'Ver') : null,
        it.kind === 'bill' && tab === 'paid' ? h('button', { class: 'btn small ghost', type: 'button', onclick: async () => { try { await api('POST', '/transactions/' + it.id + '/status', { status: 'pending' }); after('Voltou para pendente.'); } catch (e) { toast(e.message, 'error'); } } }, 'Desfazer') : null,
        it.kind === 'invoice_payment' ? h('button', { class: 'btn small ghost', type: 'button', onclick: async () => { if (!confirm('Desfazer o pagamento desta fatura?')) return; try { await api('POST', `/cards/${it.card_id}/invoice/undo`, { payment_id: it.id }); after('Pagamento desfeito.'); } catch (e) { toast(e.message, 'error'); } } }, 'Desfazer') : null)))));
  }
  paint();
}
