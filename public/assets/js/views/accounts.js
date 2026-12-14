import { api, state } from '../api.js';
import { h, field, select, form, modal, toast, money, parseMoney, inputMoney, emptyState, put } from '../ui.js';
import { refs, memberName } from '../store.js';
import { refreshView } from '../app.js';

const TYPES = [['checking', 'Conta corrente'], ['savings', 'Poupança'], ['wallet', 'Carteira digital'], ['cash', 'Dinheiro'], ['other', 'Outra']];
const typeName = (t) => (TYPES.find(x => x[0] === t) || [, t])[1];

function openForm(b) {
  const admin = state.user.role === 'admin'; let m;
  const shared = h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'is_shared', checked: !!b?.is_shared, disabled: !admin }), 'Conta compartilhada', admin ? null : h('span', { class: 'hint' }, ' (só o administrador)'));
  const f = form([field('name', 'Nome', 'text', { value: b?.name, placeholder: 'Ex.: Nubank João' }), field('bank', 'Banco', 'text', { value: b?.bank, required: false }),
    select('type', 'Tipo', TYPES, b?.type || 'checking'), field('opening_balance', 'Saldo inicial', 'text', { inputmode: 'decimal', value: b ? inputMoney(b.opening_balance) : '0,00', hint: 'Quanto havia na conta quando você começou a usar o sistema.' }),
    admin ? select('owner_user_id', 'Responsável', refs.members.map(x => [x.id, x.name]), b?.owner_user_id || state.user.id) : null, shared],
    async (d) => {
      const c = parseMoney(d.opening_balance); if (Number.isNaN(c)) throw Object.assign(new Error('Saldo inicial inválido.'), { fields: { opening_balance: 'Saldo inicial inválido.' } });
      await api(b ? 'PUT' : 'POST', '/bank-accounts' + (b ? '/' + b.id : ''), { name: d.name, bank: d.bank, type: d.type, opening_balance: c, owner_user_id: d.owner_user_id ? +d.owner_user_id : undefined, is_shared: !!d.is_shared });
      m.close(); toast('Conta salva.'); refreshView();
    }, 'Salvar', { extra: b ? h('button', { class: 'btn ghost danger', type: 'button', onclick: async () => {
      if (!confirm('Excluir esta conta? Os lançamentos continuam no histórico.')) return;
      try { await api('DELETE', '/bank-accounts/' + b.id); m.close(); toast('Conta excluída.'); refreshView(); } catch (e) { toast(e.message, 'error'); } } }, 'Excluir') : null });
  m = modal(b ? 'Editar conta' : 'Nova conta', f);
}

export async function accountsView(root) {
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Contas'), h('button', { class: 'btn small', type: 'button', onclick: () => openForm() }, '+ Nova conta')),
    h('section', { class: 'panel hero' }, h('span', {}, 'Saldo total'), h('b', { class: 'big' }, money(refs.totalBalance))));
  if (!refs.banks.length) return put(root, emptyState('Você ainda não possui contas cadastradas.', '+ Cadastrar primeira conta', () => openForm()));
  const me = state.user;
  put(root, h('ul', { class: 'cards' }, refs.banks.map(b => h('li', { class: 'card-item' },
    h('div', {}, h('b', {}, b.name), h('small', {}, [typeName(b.type), b.bank, b.is_shared ? 'Compartilhada' : memberName(b.owner_user_id)].filter(Boolean).join(' · '))),
    h('b', { class: 'big-s ' + (b.balance < 0 ? 'neg' : '') }, money(b.balance)),
    me.role === 'admin' || b.owner_user_id === me.id ? h('button', { class: 'btn ghost small', type: 'button', onclick: () => openForm(b), 'aria-label': 'Editar ' + b.name }, 'Editar') : null))));
}
