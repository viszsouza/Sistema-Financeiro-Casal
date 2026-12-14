import { api, state } from '../api.js';
import { h, form, field, select, modal, toast, emptyState, put } from '../ui.js';
import { refs, loadRefs } from '../store.js';
import { refreshView } from '../app.js';

const KINDS = [['expense', 'Despesas'], ['income', 'Receitas'], ['investment', 'Investimentos']];
const GROUPS = [['', 'Sem grupo'], ['essential', 'Essencial'], ['personal', 'Pessoal'], ['leisure', 'Lazer'], ['investment', 'Investimento'], ['reserve', 'Reserva'], ['debt', 'Dívidas']];
const guard = async (fn) => { try { await fn(); await loadRefs(true); refreshView(); } catch (e) { toast(e.message, 'error'); } };

function openForm(kind, c) {
  let m;
  const f = form([field('name', 'Nome', 'text', { value: c?.name }), select('kind', 'Tipo', KINDS, c?.kind || kind), select('budget_group', 'Grupo de gastos', GROUPS, c?.budget_group || '')],
    async (d) => { await api(c ? 'PUT' : 'POST', '/categories' + (c ? '/' + c.id : ''), d); m.close(); toast('Categoria salva.'); await loadRefs(true); refreshView(); }, 'Salvar',
    { extra: c ? h('button', { class: 'btn ghost danger', type: 'button', onclick: () => { if (confirm('Excluir a categoria "' + c.name + '"? Os lançamentos antigos continuam no histórico.')) { m.close(); guard(() => api('DELETE', '/categories/' + c.id)); } } }, 'Excluir') : null });
  m = modal(c ? 'Editar categoria' : 'Nova categoria', f);
}
function addSub(c) {
  let m;
  m = modal('Nova subcategoria em ' + c.name, form([field('name', 'Nome')], async (d) => { await api('POST', '/categories/' + c.id + '/subcategories', d); m.close(); await loadRefs(true); refreshView(); }, 'Adicionar'));
}

export async function categoriesView(root) {
  const admin = state.user.role === 'admin'; let kind = 'expense';
  const box = h('div');
  const tabs = h('div', { class: 'tabs', role: 'tablist' }, KINDS.map(([k, t]) => h('button', { class: 'tab', role: 'tab', type: 'button', 'aria-selected': String(k === kind), 'data-k': k, onclick: () => { kind = k; paint(); } }, t)));
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Categorias'), admin ? h('button', { class: 'btn small', type: 'button', onclick: () => openForm(kind) }, '+ Nova categoria') : null),
    admin ? null : h('p', { class: 'hint' }, 'Apenas o administrador altera as categorias.'), tabs, box);
  function paint() {
    tabs.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.k === kind)));
    const list = refs.categories.filter(c => c.kind === kind);
    if (!list.length) return box.replaceChildren(emptyState('Nenhuma categoria aqui ainda.', admin ? '+ Nova categoria' : null, () => openForm(kind)));
    box.replaceChildren(h('ul', { class: 'cards' }, list.map(c => h('li', { class: 'card-item col' },
      h('div', { class: 'row between' }, h('b', {}, c.name), admin ? h('span', { class: 'row' }, h('button', { class: 'btn ghost small', type: 'button', onclick: () => addSub(c), 'aria-label': 'Adicionar subcategoria em ' + c.name }, '+ Sub'), h('button', { class: 'btn ghost small', type: 'button', onclick: () => openForm(kind, c), 'aria-label': 'Editar ' + c.name }, 'Editar')) : null),
      c.subcategories.length ? h('div', { class: 'chips' }, c.subcategories.map(s => h('span', { class: 'chip' }, s.name,
        admin ? h('button', { type: 'button', 'aria-label': 'Remover ' + s.name, onclick: () => guard(() => api('DELETE', '/subcategories/' + s.id)) }, '×') : null))) : null))));
  }
  paint();
}
