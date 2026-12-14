import { api } from '../api.js';
import { h, select, money, fmtDateTime, emptyState, put, fill, avatar, errorBox } from '../ui.js';
import { refs } from '../store.js';

export async function activitiesView(root) {
  let user = '', items = [], next = null; const list = h('div'), foot = h('div', { class: 'row center' });
  const colorOf = (id) => (refs.members.find(m => m.id === id) || {}).color;
  const who = select('user', 'Pessoa', [['', 'Todas'], ...refs.members.map(m => [m.id, m.name])], '', { class: 'inline-sel' }); who.querySelector('select').addEventListener('change', (e) => { user = e.target.value; load(true); });
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Atividades recentes'), who), h('p', { class: 'hint' }, 'Quem fez o quê, e quando, nas finanças do casal.'), list, foot);
  async function load(reset) {
    const q = new URLSearchParams({ limit: 30 }); if (user) q.set('user', user); if (!reset && next) q.set('before', next);
    try { const d = await api('GET', '/activities?' + q); items = reset ? d.activities : items.concat(d.activities); next = d.next_before; paint(); } catch (e) { fill(list, errorBox(e, () => load(true))); }
  }
  function paint() {
    if (!items.length) { fill(list, emptyState('Ainda não há atividades registradas.')); fill(foot); return; }
    fill(list, h('ol', { class: 'timeline' }, items.map(a => h('li', { class: 'tl ' + a.kind }, avatar({ name: a.user_name, color: colorOf(a.user_id), avatar: (refs.members.find(m => m.id === a.user_id) || {}).avatar }), h('div', { class: 'tl-body' }, h('span', {}, a.text), h('small', {}, fmtDateTime(a.created_at))), a.amount != null ? h('b', { class: 'tl-amt' }, money(a.amount)) : null))));
    fill(foot, next ? h('button', { class: 'btn ghost', type: 'button', onclick: () => load(false) }, 'Carregar mais') : null);
  }
  load(true);
}
