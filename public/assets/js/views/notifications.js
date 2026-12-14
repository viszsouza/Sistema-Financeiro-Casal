import { api } from '../api.js';
import { h, toast, fmtDateTime, emptyState, put, fill, errorBox } from '../ui.js';
import { setBadge } from '../app.js';

export async function notificationsView(root) {
  let kind = 'alerts', items = [], more = false, counts = { unread_alerts: 0, unread_activity: 0 };
  const tabs = h('div', { class: 'tabs', role: 'tablist' }); const list = h('div'), foot = h('div', { class: 'row center' });
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Notificações'), h('button', { class: 'btn small ghost', type: 'button', onclick: async () => { const c = await api('POST', '/notifications/read', { all: true, kind }); counts = c; setBadge(c.unread); await load(true); } }, 'Marcar todas como lidas')), tabs, list, foot);
  const paintTabs = () => fill(tabs, ...[['alerts', 'Alertas', counts.unread_alerts], ['activity', 'Atividade do casal', counts.unread_activity]].map(([k, t, n]) => h('button', { class: 'tab', role: 'tab', type: 'button', 'aria-selected': String(k === kind), onclick: () => { kind = k; load(true); } }, t + (n ? ' (' + n + ')' : ''))));
  async function load(reset) {
    const q = new URLSearchParams({ kind, limit: 30 }); if (!reset && items.length) q.set('before', items[items.length - 1].id);
    try { const d = await api('GET', '/notifications?' + q); items = reset ? d.notifications : items.concat(d.notifications); more = d.has_more; counts = d; setBadge(d.unread); paint(); } catch (e) { fill(list, errorBox(e, () => load(true))); }
  }
  function paint() {
    paintTabs();
    if (!items.length) { fill(list, emptyState(kind === 'alerts' ? 'Nenhum alerta por enquanto. Avisaremos sobre vencimentos, orçamento, metas e cartões.' : 'Quando alguém do casal registrar algo, você verá aqui.')); fill(foot); return; }
    fill(list, h('ul', { class: 'notifs' }, items.map(n => h('li', { class: 'notif' + (n.read_at ? '' : ' unread') },
      h('a', { href: '#/' + n.route, onclick: async () => { if (!n.read_at) { try { setBadge((await api('POST', '/notifications/read', { ids: [n.id] })).unread); } catch (e) { /* segue para a tela */ } } } },
        h('span', { class: 'n-dot', 'aria-hidden': 'true' }), h('span', { class: 'n-body' }, h('b', {}, n.title), h('small', {}, n.label + ' · ' + fmtDateTime(n.created_at)), n.read_at ? null : h('span', { class: 'sr' }, ' (não lida)')))))));
    fill(foot, more ? h('button', { class: 'btn ghost', type: 'button', onclick: () => load(false) }, 'Carregar mais') : null);
  }
  load(true);
}
