import { api, state } from '../api.js';
import { h, field, select, form, modal, toast, money, cents, inputMoney, today, fmtDate, emptyState, put } from '../ui.js';
import { refs } from '../store.js';
import { refreshView } from '../app.js';

function openForm(g) {
  let m;
  const f = form([field('name', 'Nome da meta', 'text', { value: g?.name, placeholder: 'Ex.: Viagem para Maceió' }), field('target_amount', 'Valor objetivo', 'text', { inputmode: 'decimal', value: g ? inputMoney(g.target_amount) : '', placeholder: '0,00' }),
    g ? null : field('current_amount', 'Já guardado', 'text', { inputmode: 'decimal', required: false, placeholder: '0,00' }), field('deadline', 'Prazo', 'date', { value: g?.deadline || '', required: false, hint: 'Com prazo, calculamos quanto guardar por mês.' }),
    h('div', { class: 'grid2' }, select('owner_user_id', 'Responsável', refs.members.map(x => [x.id, x.name]), g?.owner_user_id || state.user.id), select('scope', 'Tipo', [['shared', 'Compartilhada'], ['individual', 'Individual']], g?.scope || 'shared'))],
    async (d) => { const body = { name: d.name, target_amount: cents(d.target_amount, 'target_amount', 'Valor objetivo'), deadline: d.deadline || null, owner_user_id: +d.owner_user_id, scope: d.scope };
      if (!g) body.current_amount = cents(d.current_amount, 'current_amount', 'Valor guardado', true) ?? 0;
      await api(g ? 'PUT' : 'POST', '/goals' + (g ? '/' + g.id : ''), body); m.close(); toast('Meta salva.'); refreshView(); }, 'Salvar',
    { extra: g ? h('button', { class: 'btn ghost danger', type: 'button', onclick: async () => { if (!confirm('Excluir a meta "' + g.name + '"?')) return; try { await api('DELETE', '/goals/' + g.id); m.close(); toast('Meta excluída.'); refreshView(); } catch (e) { toast(e.message, 'error'); } } }, 'Excluir') : null });
  m = modal(g ? 'Editar meta' : 'Nova meta', f);
}
function openContribute(g) {
  let m; let sign = 1;
  const seg = h('fieldset', { class: 'seg small' }, [['1', 'Guardar'], ['-1', 'Retirar']].map(([v, t]) => h('label', {}, h('input', { type: 'radio', name: 'sign', value: v, checked: v === '1', onchange: (e) => { sign = +e.target.value; } }), h('span', {}, t))));
  const f = form([h('p', {}, h('b', {}, g.name), ' · ' + money(g.current_amount) + ' de ' + money(g.target_amount)), seg, field('amount', 'Valor', 'text', { inputmode: 'decimal', placeholder: '0,00' }), field('date', 'Data', 'date', { value: today() }),
    h('p', { class: 'hint' }, 'O valor guardado numa meta é um controle seu: não altera o saldo das contas.')],
    async (d) => { const c = cents(d.amount, 'amount', 'Valor'); if (c === 0) throw Object.assign(new Error('Informe um valor.'), { fields: { amount: 'Informe um valor.' } });
      await api('POST', `/goals/${g.id}/contribute`, { amount: sign * c, date: d.date }); m.close(); toast(sign > 0 ? 'Valor guardado.' : 'Retirada registrada.'); refreshView(); }, 'Confirmar');
  m = modal('Movimentar meta', f);
}

export async function goalsView(root) {
  const { goals } = await api('GET', '/goals');
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Metas'), h('button', { class: 'btn small', type: 'button', onclick: () => openForm() }, '+ Nova meta')));
  if (!goals.length) return put(root, emptyState('Você ainda não possui metas cadastradas.', '+ Criar primeira meta', () => openForm()));
  put(root, h('ul', { class: 'cards' }, goals.map(g => h('li', { class: 'card-item col goal' + (g.achieved ? ' done' : '') },
    h('div', { class: 'row between' }, h('b', { class: 'goal-name' }, g.name), h('b', { class: 'big-s' }, Math.round(g.progress) + '%')),
    h('div', { class: 'meter', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': Math.round(g.progress), 'aria-label': 'Progresso da meta ' + g.name }, h('span', { class: g.achieved ? '' : g.overdue ? 'hot' : '', style: 'width:' + g.progress + '%' })),
    h('div', { class: 'row between' }, h('span', {}, h('b', {}, money(g.current_amount)), ' / ' + money(g.target_amount)), h('span', { class: 'hint' }, [g.owner_name, g.scope === 'shared' ? 'Compartilhada' : 'Individual'].join(' · '))),
    g.achieved ? h('p', { class: 'ok-msg' }, '🎯 Meta atingida!') : h('div', { class: 'goal-info' },
      g.deadline ? h('p', { class: 'hint' }, 'Prazo ' + fmtDate(g.deadline) + (g.overdue ? ' · vencido' : ' · faltam ' + g.months_left + (g.months_left === 1 ? ' mês' : ' meses'))) : h('p', { class: 'hint' }, 'Sem prazo definido'),
      g.monthly_needed ? h('p', {}, 'Para chegar no prazo, guarde ', h('b', {}, money(g.monthly_needed)), ' por mês.', g.on_track === null ? null : h('span', { class: 'badge ' + (g.on_track ? '' : 'wait') }, g.on_track ? 'No ritmo' : 'Abaixo do ritmo')) : null,
      g.monthly_pace ? h('p', { class: 'hint' }, 'Ritmo dos últimos 3 meses: ' + money(g.monthly_pace) + ' por mês.') : null),
    h('div', { class: 'row' }, h('button', { class: 'btn small', type: 'button', onclick: () => openContribute(g) }, 'Guardar / retirar'), g.can_edit ? h('button', { class: 'btn small ghost', type: 'button', onclick: () => openForm(g) }, 'Editar') : null)))));
}
