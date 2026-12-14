import { api, state } from '../api.js';
import { h, field, select, form, modal, toast, money, parseMoney, inputMoney, today, fmtDate, emptyState, put } from '../ui.js';
import { refs } from '../store.js';
import { refreshView } from '../app.js';

const FREQ = [['monthly', 'Mensal'], ['weekly', 'Semanal'], ['yearly', 'Anual']];
const TYPES = [['income', 'Receita (ex.: salário)'], ['expense', 'Despesa (ex.: aluguel, assinatura)'], ['investment', 'Investimento']];
const freqText = (x) => x.frequency === 'monthly' ? 'Todo dia ' + x.day_of_month : x.frequency === 'weekly' ? 'Toda semana' : 'Todo ano';

function openForm(x) {
  let m;
  const kindOf = (t) => t === 'income' ? 'income' : t === 'investment' ? 'investment' : 'expense';
  const typeL = select('type', 'Tipo', TYPES, x?.type || 'expense'), typeS = typeL.querySelector('select');
  const catL = select('category_id', 'Categoria', [['', '—']], x?.category_id), catS = catL.querySelector('select');
  const fillCats = () => { const keep = catS.value; catS.replaceChildren(h('option', { value: '' }, 'Sem categoria'), ...refs.categories.filter(c => c.kind === kindOf(typeS.value)).map(c => h('option', { value: c.id }, c.name))); catS.value = [...catS.options].some(o => o.value === keep) ? keep : ''; };
  const freqL = select('frequency', 'Frequência', FREQ, x?.frequency || 'monthly'), freqS = freqL.querySelector('select');
  const domL = field('day_of_month', 'Dia do mês', 'number', { value: x?.day_of_month || new Date().getDate(), required: false });
  const toggle = () => { domL.hidden = freqS.value !== 'monthly'; };
  typeS.addEventListener('change', fillCats); freqS.addEventListener('change', toggle);
  const f = form([typeL, field('description', 'Descrição', 'text', { value: x?.description, placeholder: 'Ex.: Salário João' }), field('amount', 'Valor', 'text', { inputmode: 'decimal', value: x ? inputMoney(x.amount) : '', placeholder: '0,00' }),
    h('div', { class: 'grid2' }, freqL, domL), h('div', { class: 'grid2' }, field('start_date', 'Data inicial', 'date', { value: x?.start_date || today() }), field('end_date', 'Data final', 'date', { value: x?.end_date || '', required: false })),
    catL, h('div', { class: 'grid2' }, select('bank_account_id', 'Conta', [['', '—'], ...refs.banks.map(b => [b.id, b.name])], x?.bank_account_id), select('responsible_user_id', 'Quem', refs.members.map(p => [p.id, p.name]), x?.responsible_user_id || state.user.id)),
    select('scope', 'Tipo de gasto', [['individual', 'Individual'], ['shared', 'Compartilhado (divide igualmente)']], x?.scope || 'individual'),
    x ? h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'is_active', checked: !!x.is_active }), 'Ativa') : null],
    async (d) => {
      const c = parseMoney(d.amount); if (Number.isNaN(c) || c <= 0) throw Object.assign(new Error('Informe um valor maior que zero.'), { fields: { amount: 'Informe um valor maior que zero.' } });
      await api(x ? 'PUT' : 'POST', '/recurring' + (x ? '/' + x.id : ''), { ...d, amount: c, day_of_month: d.day_of_month ? +d.day_of_month : null, category_id: d.category_id || null, bank_account_id: d.bank_account_id || null, responsible_user_id: +d.responsible_user_id, end_date: d.end_date || null, is_active: x ? !!d.is_active : true });
      m.close(); toast('Recorrência salva. Os próximos lançamentos foram gerados.'); refreshView();
    }, 'Salvar', { extra: x ? h('button', { class: 'btn ghost danger', type: 'button', onclick: async () => {
      if (!confirm('Excluir esta recorrência? Os lançamentos futuros pendentes serão removidos; o histórico permanece.')) return;
      try { await api('DELETE', '/recurring/' + x.id); m.close(); toast('Recorrência excluída.'); refreshView(); } catch (e) { toast(e.message, 'error'); } } }, 'Excluir') : null });
  m = modal(x ? 'Editar recorrência' : 'Nova recorrência', f); fillCats(); if (x?.category_id) catS.value = x.category_id; toggle();
}

export async function recurringView(root) {
  const { recurring } = await api('GET', '/recurring');
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Recorrentes'), h('button', { class: 'btn small', type: 'button', onclick: () => openForm() }, '+ Nova recorrência')),
    h('p', { class: 'hint' }, 'Salários, aluguel e assinaturas. Os lançamentos dos próximos 3 meses são criados automaticamente como pendentes; marque como pago quando acontecerem.'));
  if (!recurring.length) return put(root, emptyState('Você ainda não possui lançamentos recorrentes.', '+ Cadastrar primeiro', () => openForm()));
  put(root, h('ul', { class: 'cards' }, recurring.map(x => h('li', { class: 'card-item' + (x.is_active ? '' : ' off') },
    h('div', {}, h('b', {}, x.description), h('small', {}, [freqText(x), x.responsible_name, x.category_name, x.scope === 'shared' ? 'Compartilhado' : null, x.is_active ? null : 'Pausada'].filter(Boolean).join(' · '))),
    h('b', { class: 'big-s amt ' + x.type }, (x.type === 'income' ? '+ ' : '− ') + money(x.amount)),
    x.can_edit ? h('button', { class: 'btn ghost small', type: 'button', onclick: () => openForm(x), 'aria-label': 'Editar ' + x.description }, 'Editar') : null))));
}
