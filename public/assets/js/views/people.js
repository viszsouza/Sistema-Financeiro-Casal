import { api, state } from '../api.js';
import { h, form, toast, link, put, avatar } from '../ui.js';
import { refreshView } from '../app.js';

export async function peopleView(root) {
  const u = state.user, isAdmin = u.role === 'admin';
  const [{ members }, inv] = await Promise.all([api('GET', '/members'), isAdmin ? api('GET', '/invitations') : { invitations: [] }]);
  const act = (fn, msg) => async () => { try { await fn(); if (msg) toast(msg); refreshView(); } catch (e) { toast(e.message, 'error'); } };
  const people = h('ul', { class: 'people' }, members.map((m, i) => h('li', { class: 'person' },
    avatar({ name: m.name, avatar: m.avatar, color: m.color }),
    h('div', { class: 'who' }, h('b', {}, m.name + (m.id === u.id ? ' (você)' : '')), h('span', {}, m.email)),
    h('span', { class: 'badge' }, m.role === 'admin' ? 'Administrador' : 'Membro'),
    isAdmin && m.id !== u.id ? h('button', { class: 'btn ghost small', type: 'button', onclick: act(() => api('PUT', '/members/' + m.id + '/role', { role: m.role === 'admin' ? 'member' : 'admin' }), 'Permissão alterada.') }, m.role === 'admin' ? 'Tornar membro' : 'Tornar admin') : null,
    isAdmin && m.id !== u.id ? h('button', { class: 'btn ghost small', type: 'button', onclick: () => { if (confirm('Remover ' + m.name + ' desta conta?')) act(() => api('DELETE', '/members/' + m.id), 'Membro removido.')(); } }, 'Remover') : null)));
  const slots = 3 - members.length - inv.invitations.length;
  put(root, h('div', { class: 'page-head' }, h('h1', {}, u.account.name)),
    h('section', { class: 'panel' }, h('h2', {}, 'Quem tem acesso'), people),
    !isAdmin ? null : h('section', { class: 'panel' }, h('h2', {}, 'Convidar'),
      h('p', { class: 'hint' }, 'A conta comporta até 3 pessoas. ' + (slots > 0 ? 'Restam ' + slots + (slots === 1 ? ' vaga.' : ' vagas.') : 'Não há vagas livres.')),
      slots > 0 ? form([h('div', { class: 'row' }, h('input', { name: 'email', type: 'email', placeholder: 'email@exemplo.com', 'aria-label': 'E-mail do convidado', autocomplete: 'off' }))],
        async (d) => { await api('POST', '/invitations', d); toast('Convite enviado.'); refreshView(); }, 'Enviar convite') : null,
      inv.invitations.length ? h('ul', { class: 'people' }, inv.invitations.map(i => h('li', { class: 'person' }, h('div', { class: 'who' }, h('b', {}, i.email), h('span', {}, 'Convite pendente')),
        h('button', { class: 'btn ghost small', type: 'button', onclick: act(() => api('DELETE', '/invitations/' + i.id)) }, 'Cancelar')))) : null));
}
