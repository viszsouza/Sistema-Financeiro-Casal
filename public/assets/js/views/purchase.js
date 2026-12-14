import { api, state } from '../api.js';
import { h, field, select, form, modal, toast, money, parseMoney, today, fmtDate, radios, invoiceDue } from '../ui.js';
import { refs } from '../store.js';
import { refreshView } from '../app.js';

/** Compra no cartão ou parcelada (carnê/boleto). Cada parcela entra no mês certo automaticamente. */
export function openPurchaseForm(opts = {}) {
  let m; const me = state.user;
  const cardL = select('credit_card_id', 'Onde foi a compra', [['', 'Sem cartão (carnê, boleto, financiamento)'], ...refs.cards.map(c => [c.id, c.name])], opts.cardId || ''), cardS = cardL.querySelector('select');
  const amount = field('amount', 'Valor total', 'text', { inputmode: 'decimal', placeholder: '0,00', class: 'amount' });
  const nL = field('installments', 'Parcelas', 'number', { value: 1 }); const nI = nL.querySelector('input'); nI.min = 1; nI.max = 120;
  const dateL = field('date', 'Data da compra', 'date', { value: today() });
  const firstL = field('first_due_date', 'Vencimento da 1ª parcela', 'date', { value: today(), required: false });
  const bankL = select('bank_account_id', 'Conta de pagamento', [['', '—'], ...refs.banks.map(b => [b.id, b.name])], '');
  const catL = select('category_id', 'Categoria', [['', 'Sem categoria'], ...refs.categories.filter(c => c.kind === 'expense').map(c => [c.id, c.name])], '');
  const respL = select('responsible_user_id', 'Quem', refs.members.map(x => [x.id, x.name]), me.id);
  const scope = radios('scope', [['individual', 'Individual'], ['shared', 'Compartilhado (divide igualmente)']], 'individual', null, 'seg small');
  const info = h('p', { class: 'hint info', role: 'status', 'aria-live': 'polite' });
  const val = (l) => l.querySelector('input').value;
  function upd() {
    const card = refs.cards.find(c => c.id == cardS.value), total = parseMoney(val(amount)), n = Math.max(1, parseInt(val(nL), 10) || 1);
    bankL.hidden = firstL.hidden = !!card;
    const lines = [];
    if (total > 0) lines.push(n + 'x de ' + money(Math.floor(total / n)) + (total % n ? ' (as primeiras parcelas levam os centavos que sobram)' : ''));
    if (card && val(dateL)) {
      lines.push('1ª parcela na fatura que vence em ' + fmtDate(invoiceDue(val(dateL), card.closing_day, card.due_day)) + '.');
      if (total > 0) lines.push(total > card.available ? '⚠ Passa do limite disponível (' + money(card.available) + ').' : 'Limite disponível depois da compra: ' + money(card.available - total) + '.');
    }
    info.textContent = lines.join(' ');
  }
  [cardS, amount.querySelector('input'), nI, dateL.querySelector('input')].forEach(el => { el.addEventListener('input', upd); el.addEventListener('change', upd); });
  const f = form([desc(), amount, h('div', { class: 'grid2' }, nL, dateL), cardL, firstL, bankL, info, h('div', { class: 'grid2' }, catL, respL), scope],
    async (d) => {
      const cents = parseMoney(d.amount); if (Number.isNaN(cents) || cents <= 0) throw Object.assign(new Error('Informe o valor total.'), { fields: { amount: 'Informe o valor total.' } });
      const r = await api('POST', '/purchases', { description: d.description, amount: cents, installments: parseInt(d.installments, 10) || 1, date: d.date, credit_card_id: d.credit_card_id || null,
        bank_account_id: d.bank_account_id || null, first_due_date: d.first_due_date || null, category_id: d.category_id || null, responsible_user_id: +d.responsible_user_id, scope: d.scope });
      m.close(); toast(r.over_limit ? 'Compra registrada, mas ela ultrapassa o limite do cartão.' : 'Compra registrada. As parcelas já estão nos meses certos.', r.over_limit ? 'error' : ''); refreshView();
    }, 'Registrar compra', { class: 'txform' });
  function desc() { return field('description', 'O que foi comprado', 'text', { placeholder: 'Ex.: Notebook' }); }
  m = modal('Nova compra', f); upd();
}
