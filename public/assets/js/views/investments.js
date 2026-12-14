import { api, state } from '../api.js';
import { h, field, select, form, modal, toast, money, cents, inputMoney, today, fmtDate, emptyState, put } from '../ui.js';
import { refs } from '../store.js';
import { refreshView } from '../app.js';
import { lineChart, donut, monthShort, PALETTE } from '../charts.js';

export const INV_TYPES = [['fixed_income', 'Renda fixa'], ['cdb', 'CDB'], ['treasury', 'Tesouro Direto'], ['stocks', 'Ações'], ['etf', 'ETFs'], ['fund', 'Fundos'], ['crypto', 'Criptomoedas'], ['savings', 'Poupança'], ['other', 'Outros']];
const tName = (t) => (INV_TYPES.find(x => x[0] === t) || [, t])[1];
const pct = (v) => v == null ? '—' : (v > 0 ? '+' : '') + v.toFixed(2).replace('.', ',') + '%';

function openForm(i) {
  let m;
  const f = form([field('name', 'Nome', 'text', { value: i?.name, placeholder: 'Ex.: CDB 110% CDI' }), select('type', 'Tipo', INV_TYPES, i?.type || 'cdb'), field('institution', 'Instituição', 'text', { value: i?.institution, required: false }),
    i ? null : h('div', { class: 'grid2' }, field('invested_amount', 'Valor investido', 'text', { inputmode: 'decimal', placeholder: '0,00' }), field('current_value', 'Valor atual', 'text', { inputmode: 'decimal', required: false, hint: 'Se vazio, igual ao investido.' })),
    field('invested_at', 'Data do investimento', 'date', { value: i?.invested_at || '', required: false }),
    h('div', { class: 'grid2' }, select('owner_user_id', 'Responsável', refs.members.map(x => [x.id, x.name]), i?.owner_user_id || state.user.id), select('scope', 'Tipo', [['individual', 'Individual'], ['shared', 'Compartilhado']], i?.scope || 'individual'))],
    async (d) => {
      const body = { name: d.name, type: d.type, institution: d.institution, invested_at: d.invested_at || null, owner_user_id: +d.owner_user_id, scope: d.scope };
      if (!i) { body.invested_amount = cents(d.invested_amount, 'invested_amount', 'Valor investido'); const cv = cents(d.current_value, 'current_value', 'Valor atual', true); if (cv !== null) body.current_value = cv; }
      await api(i ? 'PUT' : 'POST', '/investments' + (i ? '/' + i.id : ''), body); m.close(); toast('Investimento salvo.'); refreshView();
    }, 'Salvar', { extra: i ? h('button', { class: 'btn ghost danger', type: 'button', onclick: async () => { if (!confirm('Excluir "' + i.name + '"? O histórico de lançamentos permanece.')) return;
      try { await api('DELETE', '/investments/' + i.id); m.close(); toast('Investimento excluído.'); refreshView(); } catch (e) { toast(e.message, 'error'); } } }, 'Excluir') : null });
  m = modal(i ? 'Editar investimento' : 'Novo investimento', f);
}

const OPS = { aporte: ['Aporte', 'Valor aportado', 'Debitar da conta (opcional)', 'Registrar aporte'], resgate: ['Resgate', 'Valor resgatado', 'Creditar na conta (opcional)', 'Registrar resgate'], valuation: ['Atualizar valor', 'Valor atual de mercado', null, 'Atualizar'] };
function openOp(kind, i) {
  let m; const [title, lbl, bankLbl, btn] = OPS[kind]; const key = kind === 'valuation' ? 'value' : 'amount';
  const f = form([h('p', {}, h('b', {}, i.name), ' · valor atual ', money(i.current_value)), field(key, lbl, 'text', { inputmode: 'decimal', placeholder: '0,00', value: kind === 'valuation' ? inputMoney(i.current_value) : '' }), field('date', 'Data', 'date', { value: today() }),
    bankLbl ? select('bank_account_id', bankLbl, [['', 'Não movimentar nenhuma conta'], ...refs.banks.map(b => [b.id, b.name])], '') : null,
    kind === 'resgate' ? h('p', { class: 'hint' }, 'O custo é reduzido proporcionalmente, então a rentabilidade do que fica não muda.') : null],
    async (d) => { await api('POST', `/investments/${i.id}/${kind}`, { [key]: cents(d[key], key, 'Valor'), date: d.date, bank_account_id: d.bank_account_id || null }); m.close(); toast(title + ' registrado.'); refreshView(); }, btn);
  m = modal(title + ' · ' + i.name, f);
}

export async function investmentsView(root) {
  const d = await api('GET', '/investments'), t = d.totals;
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Investimentos'), h('button', { class: 'btn small', type: 'button', onclick: () => openForm() }, '+ Novo investimento')));
  if (!d.investments.length) return put(root, emptyState('Você ainda não possui investimentos cadastrados.', '+ Cadastrar primeiro investimento', () => openForm()));
  put(root, h('section', { class: 'panel hero' }, h('span', {}, 'Patrimônio investido'), h('b', { class: 'big' }, money(t.current)),
      h('small', { class: 'hint' }, 'Investido ' + money(t.invested) + ' · Rentabilidade ', h('b', { class: t.return < 0 ? 'neg' : 'pos' }, money(t.return) + ' (' + pct(t.return_pct) + ')'))),
    h('div', { class: 'dash' },
      h('section', { class: 'panel' }, h('h2', {}, 'Evolução patrimonial'), lineChart({ labels: d.evolution.map(e => monthShort(e.month)), series: [{ name: 'Patrimônio investido', color: '#6B4FBB', values: d.evolution.map(e => e.value) }], label: 'Patrimônio investido ao fim de cada mês' })),
      h('section', { class: 'panel' }, h('h2', {}, 'Distribuição por tipo'), donut({ items: d.by_type.map((x, k) => ({ label: tName(x.type), value: x.value, color: PALETTE[k % 8] })), label: 'Distribuição por tipo de investimento', centerTop: money(t.current), centerBottom: 'investido' }))),
    h('ul', { class: 'cards' }, d.investments.map(i => h('li', { class: 'card-item col' },
      h('div', { class: 'row between' }, h('div', {}, h('b', {}, i.name), h('small', {}, [tName(i.type), i.institution, i.owner_name, i.scope === 'shared' ? 'Compartilhado' : null].filter(Boolean).join(' · '))), h('b', { class: 'big-s' }, money(i.current_value))),
      h('div', { class: 'row between' }, h('span', { class: 'hint' }, 'Investido ' + money(i.invested_amount)), h('b', { class: i.return_amount < 0 ? 'neg' : 'pos' }, money(i.return_amount) + ' (' + pct(i.return_pct) + ')')),
      i.can_edit ? h('div', { class: 'row' }, h('button', { class: 'btn small', type: 'button', onclick: () => openOp('aporte', i) }, '+ Aporte'), h('button', { class: 'btn small ghost', type: 'button', onclick: () => openOp('resgate', i) }, 'Resgatar'),
        h('button', { class: 'btn small ghost', type: 'button', onclick: () => openOp('valuation', i) }, 'Atualizar valor'), h('button', { class: 'btn small ghost', type: 'button', onclick: () => openForm(i) }, 'Editar')) : null))));
}
