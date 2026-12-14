import { api, state } from '../api.js';
import { h, field, select, form, modal, toast, money, parseMoney, inputMoney, emptyState, put, today, fmtDate, shiftMonth, loading } from '../ui.js';
import { refs } from '../store.js';
import { refreshView } from '../app.js';
import { openPurchaseForm } from './purchase.js';

const STATUS = { paid: ['Paga', ''], pending: ['Em aberto', 'wait'], overdue: ['Vencida', 'late'], empty: ['Sem compras', ''] };
const mLabel = (ym) => { const [y, m] = ym.split('-'); return ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'][+m - 1] + '/' + y; };

function openCardForm(c) {
  let m; const admin = state.user.role === 'admin';
  const f = form([field('name', 'Nome do cartão', 'text', { value: c?.name, placeholder: 'Ex.: Nubank João' }), h('div', { class: 'grid2' }, field('bank', 'Banco', 'text', { value: c?.bank, required: false }), field('brand', 'Bandeira', 'text', { value: c?.brand, required: false, placeholder: 'Visa, Master…' })),
    field('credit_limit', 'Limite', 'text', { inputmode: 'decimal', value: c ? inputMoney(c.credit_limit) : '', placeholder: '0,00' }),
    h('div', { class: 'grid2' }, field('closing_day', 'Dia de fechamento', 'number', { value: c?.closing_day, hint: 'Compras até este dia entram na fatura do mês.' }), field('due_day', 'Dia de vencimento', 'number', { value: c?.due_day })),
    admin ? select('owner_user_id', 'Responsável', refs.members.map(x => [x.id, x.name]), c?.owner_user_id || state.user.id) : null],
    async (d) => {
      const lim = parseMoney(d.credit_limit || '0'); if (Number.isNaN(lim) || lim < 0) throw Object.assign(new Error('Limite inválido.'), { fields: { credit_limit: 'Limite inválido.' } });
      await api(c ? 'PUT' : 'POST', '/cards' + (c ? '/' + c.id : ''), { ...d, credit_limit: lim, closing_day: +d.closing_day, due_day: +d.due_day, owner_user_id: d.owner_user_id ? +d.owner_user_id : undefined });
      m.close(); toast('Cartão salvo.'); refreshView();
    }, 'Salvar', { extra: c ? h('button', { class: 'btn ghost danger', type: 'button', onclick: async () => {
      if (!confirm('Excluir o cartão "' + c.name + '"?')) return; try { await api('DELETE', '/cards/' + c.id); m.close(); toast('Cartão excluído.'); refreshView(); } catch (e) { toast(e.message, 'error'); } } }, 'Excluir') : null });
  m = modal(c ? 'Editar cartão' : 'Novo cartão', f);
}

export function openInvoice(card, ym) {
  const box = h('div'); modal('Fatura · ' + card.name, box);
  async function load() {
    box.replaceChildren(loading());
    try { paint(await api('GET', `/cards/${card.id}/invoice?month=${ym}`)); } catch (e) { box.replaceChildren(h('div', { class: 'alert error' }, e.message)); }
  }
  const act = (fn, msg) => async () => { try { await fn(); toast(msg); refreshView(); await load(); } catch (e) { toast(e.message, 'error'); } };
  function payForm(inv) {
    box.replaceChildren(h('p', {}, 'Pagar ', h('b', {}, money(inv.pending)), ' da fatura que vence em ', fmtDate(inv.due_date), '.'),
      form([select('bank_account_id', 'Pagar com a conta', [['', 'Escolha…'], ...refs.banks.map(b => [b.id, b.name + ' (' + money(b.balance) + ')'])], ''), field('paid_at', 'Data do pagamento', 'date', { value: today() })],
        async (d) => { await api('POST', `/cards/${card.id}/invoice/pay`, { due_date: inv.due_date, bank_account_id: d.bank_account_id || null, paid_at: d.paid_at }); toast('Fatura paga.'); refreshView(); await load(); }, 'Confirmar pagamento',
        { extra: h('button', { class: 'btn ghost', type: 'button', onclick: () => paint(inv) }, 'Voltar') }));
  }
  function paint(inv) {
    const [stText, stCls] = STATUS[inv.status];
    const nav = (n) => h('button', { class: 'btn ghost small', type: 'button', 'aria-label': n < 0 ? 'Fatura anterior' : 'Próxima fatura', onclick: () => { ym = shiftMonth(ym, n); load(); } }, n < 0 ? '‹' : '›');
    box.replaceChildren(
      h('div', { class: 'row between' }, nav(-1), h('strong', {}, 'Vence em ' + fmtDate(inv.due_date)), nav(1)),
      h('div', { class: 'stats tight' }, h('div', { class: 'stat' }, h('span', {}, 'Total da fatura'), h('b', {}, money(inv.total))),
        h('div', { class: 'stat' }, h('span', {}, 'Situação'), h('b', {}, h('span', { class: 'badge ' + stCls }, stText))),
        h('div', { class: 'stat' }, h('span', {}, 'Fechamento'), h('b', {}, fmtDate(inv.closing_date) + (inv.closed ? ' · fechada' : ' · aberta')))),
      inv.items.length ? h('ul', { class: 'mini' }, inv.items.map(i => h('li', {}, h('span', {}, h('b', {}, i.description), h('small', {}, ' ' + fmtDate(i.purchase_date || i.date) + (i.responsible_name ? ' · ' + i.responsible_name : '') + (i.category_name ? ' · ' + i.category_name : ''))),
        h('span', { class: 'row' }, h('b', {}, money(i.amount)), i.status === 'pending' && i.installment_id ? h('button', { class: 'btn ghost small', type: 'button', 'aria-label': 'Excluir compra ' + i.description,
          onclick: () => { if (confirm('Excluir "' + i.description + '"? As parcelas ainda não pagas serão canceladas.')) act(() => api('DELETE', '/purchases/' + i.installment_id), 'Compra excluída.')(); } }, '✕') : null)))) : h('p', { class: 'empty' }, 'Nenhuma compra nesta fatura.'),
      h('div', { class: 'row end' }, inv.payment ? h('span', { class: 'hint' }, 'Paga em ' + fmtDate(inv.payment.date) + (inv.payment.bank_account_name ? ' com ' + inv.payment.bank_account_name : '')) : null,
        inv.payment ? h('button', { class: 'btn ghost', type: 'button', onclick: () => { if (confirm('Desfazer o pagamento desta fatura?')) act(() => api('POST', `/cards/${card.id}/invoice/undo`, { payment_id: inv.payment.id }), 'Pagamento desfeito.')(); } }, 'Desfazer pagamento') : null,
        inv.pending > 0 ? h('button', { class: 'btn', type: 'button', onclick: () => payForm(inv) }, 'Pagar fatura') : null));
  }
  load();
}

export async function cardsView(root) {
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Cartões'), h('div', { class: 'row' }, refs.cards.length ? h('button', { class: 'btn small', type: 'button', onclick: () => openPurchaseForm() }, '+ Compra') : null,
    h('button', { class: 'btn small ghost', type: 'button', onclick: () => openCardForm() }, '+ Novo cartão'))));
  if (!refs.cards.length) return put(root, emptyState('Você ainda não possui cartões cadastrados.', '+ Cadastrar primeiro cartão', () => openCardForm()));
  put(root, h('ul', { class: 'cards' }, refs.cards.map(c => {
    const pct = c.credit_limit ? Math.min(100, Math.round(c.used / c.credit_limit * 100)) : 0, ni = c.next_invoice;
    return h('li', { class: 'card-item col' },
      h('div', { class: 'row between' }, h('div', {}, h('b', {}, c.name), h('small', {}, [c.brand, c.bank, c.owner_name].filter(Boolean).join(' · '))), h('span', { class: 'hint' }, 'Fecha dia ' + c.closing_day + ' · vence dia ' + c.due_day)),
      h('div', { class: 'meter', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': pct, 'aria-label': 'Limite usado' }, h('span', { class: pct >= 90 ? 'hot' : pct >= 70 ? 'warm' : '', style: 'width:' + pct + '%' })),
      h('div', { class: 'row between' }, h('span', {}, 'Disponível ', h('b', {}, money(c.available))), h('span', { class: 'hint' }, 'Usado ' + money(c.used) + ' de ' + money(c.credit_limit))),
      ni ? h('p', { class: 'hint' }, 'Próxima fatura: ', h('b', {}, money(ni.amount)), ' · vence em ' + fmtDate(ni.due_date)) : h('p', { class: 'hint' }, 'Nenhuma fatura em aberto.'),
      h('div', { class: 'row' }, h('button', { class: 'btn small', type: 'button', onclick: () => openInvoice(c, (ni ? ni.due_date : today()).slice(0, 7)) }, 'Ver fatura'),
        h('button', { class: 'btn small ghost', type: 'button', onclick: () => openPurchaseForm({ cardId: c.id }) }, '+ Compra'), c.can_edit ? h('button', { class: 'btn small ghost', type: 'button', onclick: () => openCardForm(c) }, 'Editar') : null));
  })));
}
