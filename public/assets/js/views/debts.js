import { api, state } from '../api.js';
import { h, field, select, form, modal, toast, money, cents, inputMoney, today, fmtDate, emptyState, put } from '../ui.js';
import { refs } from '../store.js';
import { refreshView } from '../app.js';

function openForm(x) {
  let m;
  const f = form([field('creditor', 'Credor', 'text', { value: x?.creditor, placeholder: 'Ex.: Banco X — financiamento do carro' }),
    h('div', { class: 'grid2' }, field('original_amount', 'Valor original', 'text', { inputmode: 'decimal', value: x ? inputMoney(x.original_amount) : '', placeholder: '0,00' }), field('current_amount', 'Saldo devedor atual', 'text', { inputmode: 'decimal', value: x ? inputMoney(x.current_amount) : '', required: false, hint: 'Se vazio, igual ao original.' })),
    field('interest_rate', 'Taxa de juros (% ao mês)', 'text', { inputmode: 'decimal', value: x?.interest_rate ?? '', required: false, placeholder: 'Ex.: 1,5' }),
    h('div', { class: 'grid2' }, field('total_installments', 'Total de parcelas', 'number', { value: x?.total_installments ?? '', required: false }), field('paid_installments', 'Parcelas pagas', 'number', { value: x?.paid_installments ?? 0, required: false })),
    h('div', { class: 'grid2' }, field('due_day', 'Dia do vencimento', 'number', { value: x?.due_day ?? '', required: false }), select('responsible_user_id', 'Responsável', refs.members.map(p => [p.id, p.name]), x?.responsible_user_id || state.user.id))],
    async (d) => { await api(x ? 'PUT' : 'POST', '/debts' + (x ? '/' + x.id : ''), { creditor: d.creditor, original_amount: cents(d.original_amount, 'original_amount', 'Valor original'), current_amount: cents(d.current_amount, 'current_amount', 'Saldo devedor', true) ?? '',
        interest_rate: d.interest_rate === '' ? null : parseFloat(String(d.interest_rate).replace(',', '.')), total_installments: d.total_installments, paid_installments: d.paid_installments || 0, due_day: d.due_day, responsible_user_id: +d.responsible_user_id });
      m.close(); toast('Dívida salva.'); refreshView(); }, 'Salvar',
    { extra: x ? h('button', { class: 'btn ghost danger', type: 'button', onclick: async () => { if (!confirm('Excluir esta dívida?')) return; try { await api('DELETE', '/debts/' + x.id); m.close(); toast('Dívida excluída.'); refreshView(); } catch (e) { toast(e.message, 'error'); } } }, 'Excluir') : null });
  m = modal(x ? 'Editar dívida' : 'Nova dívida', f);
}
function openPay(x) {
  let m;
  const f = form([h('p', {}, h('b', {}, x.creditor), ' · saldo devedor ', money(x.current_amount)), field('amount', 'Valor pago', 'text', { inputmode: 'decimal', placeholder: '0,00', value: x.estimated_payment ? inputMoney(Math.min(x.estimated_payment, x.current_amount)) : '' }), field('date', 'Data do pagamento', 'date', { value: today() }),
    select('bank_account_id', 'Pago com a conta (opcional)', [['', 'Não movimentar nenhuma conta'], ...refs.banks.map(b => [b.id, b.name])], ''), h('p', { class: 'hint' }, 'O pagamento vira uma despesa no grupo Dívidas e abate o saldo devedor.')],
    async (d) => { await api('POST', `/debts/${x.id}/pay`, { amount: cents(d.amount, 'amount', 'Valor'), date: d.date, bank_account_id: d.bank_account_id || null }); m.close(); toast('Pagamento registrado.'); refreshView(); }, 'Registrar pagamento');
  m = modal('Pagar dívida', f);
}

export async function debtsView(root) {
  const d = await api('GET', '/debts'), t = d.totals;
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Dívidas'), h('button', { class: 'btn small', type: 'button', onclick: () => openForm() }, '+ Nova dívida')));
  if (!d.debts.length) return put(root, emptyState('Você ainda não possui dívidas cadastradas.', '+ Cadastrar dívida', () => openForm()));
  put(root, h('div', { class: 'stats' }, h('div', { class: 'stat' }, h('span', {}, 'Total de dívidas'), h('b', {}, money(t.original)), h('small', {}, 'valor original')), h('div', { class: 'stat pos' }, h('span', {}, 'Total pago'), h('b', {}, money(t.paid)), h('small', {}, 'pagamentos registrados')),
      h('div', { class: 'stat neg' }, h('span', {}, 'Total restante'), h('b', {}, money(t.remaining)), h('small', {}, 'saldo devedor')), h('div', { class: 'stat' }, h('span', {}, 'Juros estimados'), h('b', {}, money(t.interest)), h('small', {}, 'sobre o saldo restante'))),
    h('ul', { class: 'cards' }, d.debts.map(x => h('li', { class: 'card-item col' + (x.current_amount === 0 ? ' off' : '') },
      h('div', { class: 'row between' }, h('div', {}, h('b', {}, x.creditor), h('small', {}, [x.responsible_name, x.due_day ? 'vence dia ' + x.due_day : null, x.interest_rate != null ? x.interest_rate.toString().replace('.', ',') + '% ao mês' : null].filter(Boolean).join(' · '))), h('b', { class: 'big-s' }, money(x.current_amount))),
      h('div', { class: 'meter', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': Math.round(x.progress), 'aria-label': 'Quitado de ' + x.creditor }, h('span', { style: 'width:' + x.progress + '%' })),
      h('div', { class: 'row between' }, h('span', { class: 'hint' }, 'Original ' + money(x.original_amount) + ' · ' + Math.round(x.progress) + '% quitado'), h('span', { class: 'hint' }, x.total_installments ? x.paid_installments + ' de ' + x.total_installments + ' parcelas · restam ' + x.remaining_installments : 'Sem parcelas definidas')),
      x.current_amount > 0 && (x.estimated_payment || x.estimated_interest) ? h('p', { class: 'hint' }, x.estimated_payment ? ['Parcela estimada ', h('b', {}, money(x.estimated_payment)), ' · '] : null, x.interest_basis === 'total' ? 'juros estimados até o fim: ' + money(x.estimated_interest) : 'juros estimados: ~' + money(x.estimated_interest) + ' por mês') : null,
      h('div', { class: 'row' }, x.current_amount > 0 ? h('button', { class: 'btn small', type: 'button', onclick: () => openPay(x) }, 'Pagar') : null,
        x.paid_total > 0 ? h('button', { class: 'btn small ghost', type: 'button', onclick: async () => { if (!confirm('Desfazer o último pagamento de "' + x.creditor + '"?')) return; try { await api('POST', `/debts/${x.id}/undo`); toast('Último pagamento desfeito.'); refreshView(); } catch (e) { toast(e.message, 'error'); } } }, 'Desfazer último') : null,
        h('button', { class: 'btn small ghost', type: 'button', onclick: () => openForm(x) }, 'Editar'))))),
    h('p', { class: 'hint' }, 'Estimativas pela tabela Price com a taxa informada; o contrato real pode diferir.'));
}
