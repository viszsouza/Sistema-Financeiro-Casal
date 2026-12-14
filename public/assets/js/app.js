import { api, loadSession, state } from './api.js';
import { h, brand, link, toast, loading, modal, setCurrency, avatar } from './ui.js';
import { loadRefs } from './store.js';
import { dashboardView } from './views/dashboard.js';
import { planningView } from './views/planning.js';
import { transactionsView, openTxForm } from './views/transactions.js';
import { accountsView } from './views/accounts.js';
import { recurringView } from './views/recurring.js';
import { categoriesView } from './views/categories.js';
import { peopleView } from './views/people.js';
import { cardsView } from './views/cards.js';
import { installmentsView } from './views/installments.js';
import { payablesView } from './views/payables.js';
import { calendarView } from './views/calendar.js';
import { investmentsView } from './views/investments.js';
import { goalsView } from './views/goals.js';
import { budgetView } from './views/budget.js';
import { debtsView } from './views/debts.js';
import { reserveView } from './views/reserve.js';
import { networthView } from './views/networth.js';
import { notificationsView } from './views/notifications.js';
import { activitiesView } from './views/activities.js';
import { insightsView } from './views/insights.js';
import { reportsView } from './views/reports.js';
import { settingsView } from './views/settings.js';
import { onboardingView } from './views/onboarding.js';

const ROUTES = { inicio: ['Início', dashboardView], lancamentos: ['Lançamentos', transactionsView], pagar: ['A pagar', payablesView], cartoes: ['Cartões', cardsView], contas: ['Contas', accountsView],
  investimentos: ['Investimentos', investmentsView], metas: ['Metas', goalsView], orcamento: ['Orçamento', budgetView], planejamento: ['Planejamento', planningView],
  parcelamentos: ['Parcelas', installmentsView], calendario: ['Calendário', calendarView], recorrentes: ['Recorrentes', recurringView], dividas: ['Dívidas', debtsView], reserva: ['Reserva de emergência', reserveView],
  patrimonio: ['Patrimônio', networthView], categorias: ['Categorias', categoriesView], pessoas: ['Pessoas', peopleView] };
ROUTES.boasvindas = ['Boas-vindas', onboardingView]; ROUTES.relatorios = ['Relatórios', reportsView]; ROUTES.atividades = ['Atividades', activitiesView]; ROUTES.insights = ['Insights', insightsView]; ROUTES.notificacoes = ['Notificações', notificationsView]; ROUTES.configuracoes = ['Configurações', settingsView];
const PRIMARY = ['inicio', 'lancamentos', 'pagar', 'cartoes', 'contas', 'investimentos', 'metas', 'orcamento', 'planejamento', 'relatorios'];
const MORE = ['parcelamentos', 'calendario', 'dividas', 'reserva', 'patrimonio', 'recorrentes', 'categorias', 'atividades', 'insights', 'pessoas', 'configuracoes'];
let logoutCb = () => {}; let signupCb = () => {}; let poll = null; let lastKey = null;
export const rebuildShell = () => startApp(logoutCb, signupCb);
export function setBadge(n) { const b = document.querySelector('.bell-n'); if (!b) return; b.textContent = n > 99 ? '99+' : String(n); b.hidden = !n; const bell = document.querySelector('.bell'); if (bell) bell.setAttribute('aria-label', n ? `Notificações: ${n} não lidas` : 'Notificações'); }
let current = 'inicio';
export const refreshView = () => route();

export function startApp(onLogout, onSignup) {
  logoutCb = onLogout; signupCb = onSignup || onLogout; const u = state.user; setCurrency(u.account.currency);
  const nav = h('nav', { class: 'nav', 'aria-label': 'Principal' }, PRIMARY.map(k => h('a', { href: '#/' + k, 'data-r': k }, ROUTES[k][0])));
  const more = h('button', { class: 'btn ghost small more-btn', type: 'button', 'aria-haspopup': 'dialog', onclick: () => { let mm; const box = h('ul', { class: 'more-list' }, MORE.map(k => h('li', {}, h('a', { href: '#/' + k, 'data-r': k, class: k === current ? 'on' : '', onclick: () => mm.close() }, ROUTES[k][0])))); mm = modal('Mais opções', box); } }, 'Mais ▾');
  const banner = u.email_verified ? null : h('div', { class: 'alert notice' }, 'Confirme seu e-mail para proteger a conta. ',
    link('Reenviar e-mail', async () => { try { await api('POST', '/auth/resend-verification', {}); toast('E-mail enviado.'); } catch (e) { toast(e.message, 'error'); } }));
  const search = h('form', { class: 'gsearch', role: 'search', onsubmit: (e) => { e.preventDefault(); const q = e.target.elements.q.value.trim(); location.hash = '#/lancamentos' + (q ? '?q=' + encodeURIComponent(q) : ''); } },
    h('input', { type: 'search', name: 'q', placeholder: 'Buscar lançamentos…', 'aria-label': 'Buscar lançamentos', autocomplete: 'off' }));
  const bell = h('a', { class: 'bell', href: '#/notificacoes', 'aria-label': 'Notificações' }, h('span', { 'aria-hidden': 'true' }, '🔔'), h('span', { class: 'bell-n', hidden: true }, '0'));
  const demo = !u.demo ? null : h('div', { class: 'demo-banner', role: 'note' }, 'Você está na conta de demonstração: os dados são fictícios e apagados em 24 horas.',
    link('Sair e criar minha conta', async () => { clearInterval(poll); await api('POST', '/auth/logout', {}); await loadSession(); window.onhashchange = null; location.hash = ''; signupCb(); }));
  const view = h('main', { class: 'wrap', id: 'view', tabindex: '-1' });
  const skipLink = h('a', { class: 'skip', href: '#', onclick: (e) => { e.preventDefault(); view.focus(); } }, 'Pular para o conteúdo');
  document.getElementById('app').replaceChildren(skipLink, demo,
    h('header', { class: 'top' }, brand(), search, h('div', { class: 'row top-r' }, bell, more,
      h('a', { class: 'me', href: '#/configuracoes', title: 'Configurações' }, avatar({ name: u.name, avatar: u.avatar, color: u.color }), h('span', { class: 'who-top' }, u.name.split(' ')[0])),
      h('button', { class: 'btn ghost small', type: 'button', onclick: async () => { clearInterval(poll); await api('POST', '/auth/logout', {}); await loadSession(); window.onhashchange = null; location.hash = ''; onLogout(); } }, 'Sair'))),
    nav, banner, view,
    h('button', { class: 'fab', type: 'button', 'aria-label': 'Novo lançamento', onclick: () => openTxForm(null, route) }, h('span', { 'aria-hidden': 'true' }, '+'), h('span', { class: 'fab-t' }, ' Novo lançamento')));
  api('GET', '/onboarding').then(o => { if (o.needed && !/boasvindas/.test(location.hash)) location.hash = '#/boasvindas'; }).catch(() => {});
  setBadge(u.unread || 0); api('GET', '/notifications/count').then(c => setBadge(c.unread)).catch(() => {}); clearInterval(poll); poll = setInterval(async () => { try { setBadge((await api('GET', '/notifications/count')).unread); } catch (e) { /* offline: tenta no próximo ciclo */ } }, 60000);
  window.onhashchange = route; route();
}

async function route() {
  const key = (location.hash.match(/^#\/(\w+)/) || [])[1]; current = ROUTES[key] ? key : 'inicio';
  document.querySelectorAll('.nav a').forEach(a => a.dataset.r === current ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
  const mb = document.querySelector('.more-btn'); if (mb) mb.classList.toggle('on', MORE.includes(current));
  const view = document.getElementById('view'); if (!view) return;
  document.title = ROUTES[current][0] + ' · ' + state.user.account.name;
  document.body.classList.toggle('wizard-mode', current === 'boasvindas');
  view.replaceChildren(loading());
  try { await loadRefs(true); view.replaceChildren(); await ROUTES[current][1](view);
    if (current !== lastKey) { lastKey = current; const t = view.querySelector('h1') || view; t.setAttribute('tabindex', '-1'); t.focus({ preventScroll: true }); } }
  catch (e) {
    if (e.status === 401) { location.reload(); return; }
    view.replaceChildren(h('div', { class: 'alert error' }, e.message), h('button', { class: 'btn small', type: 'button', onclick: route }, 'Tentar novamente'));
  }
}
