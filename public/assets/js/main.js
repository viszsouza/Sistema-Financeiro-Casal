import { api, loadSession, state } from './api.js';
import { h, toast, svg, RINGS, brand, field, form, link } from './ui.js';
import { startApp } from './app.js';

const $app = document.getElementById('app');
const qs = new URLSearchParams(location.search);
const enter = () => startApp(() => loginView(), () => registerView());

function authShell(title, sub, body, links, extra) {
  $app.replaceChildren(h('div', { class: 'auth' },
    h('aside', { class: 'auth-side' }, brand(), h('p', { class: 'lead' }, 'As finanças de vocês dois, no mesmo lugar.'), svg(RINGS, 'rings')),
    h('main', { class: 'auth-main' }, h('div', { class: 'card' }, h('h1', {}, title), sub ? h('p', { class: 'sub' }, sub) : null, body, links ? h('div', { class: 'links' }, links) : null, extra || null))));
  document.title = title + ' · Finanças a Dois';
  const first = $app.querySelector('input'); if (first) first.focus();
}
function cleanUrl() { history.replaceState(null, '', location.pathname); }

/* ---------- telas de autenticação ---------- */
function demoBtn() {
  const b = h('button', { class: 'btn ghost', type: 'button', onclick: async () => { b.disabled = true; b.textContent = 'Preparando a demonstração…'; try { const r = await api('POST', '/auth/demo'); state.user = r.user; enter(); } catch (e) { b.disabled = false; b.textContent = 'Ver demonstração com dados fictícios'; toast(e.message, 'error'); } } }, 'Ver demonstração com dados fictícios');
  return h('div', { class: 'demo-cta' }, h('p', { class: 'hint' }, 'Quer só conhecer? Explore um casal de exemplo, sem cadastro.'), b);
}
function loginView() {
  authShell('Entrar', 'Acesse o painel financeiro de vocês.',
    form([field('email', 'E-mail', 'email', { autocomplete: 'email' }), field('password', 'Senha', 'password', { autocomplete: 'current-password' })],
      async (d) => { const r = await api('POST', '/auth/login', d); state.user = r.user; enter(); }, 'Entrar'),
    [link('Esqueci minha senha', forgotView), link('Criar conta', registerView)], demoBtn());
}

function registerView() {
  authShell('Criar conta', 'Você será o administrador. Depois, convide quem divide as finanças com você.',
    form([field('name', 'Seu nome', 'text', { autocomplete: 'name' }), field('account_name', 'Nome do casal', 'text', { required: false, hint: 'Opcional. Ex.: João e Maria' }),
      field('email', 'E-mail', 'email', { autocomplete: 'email' }), field('password', 'Senha', 'password', { autocomplete: 'new-password', minlength: 8, hint: 'Mínimo de 8 caracteres, com letras e números.' })],
      async (d) => { const r = await api('POST', '/auth/register', d); state.user = r.user; enter(); toast('Conta criada. Enviamos um e-mail de confirmação.'); }, 'Criar conta'),
    [h('span', {}, 'Já tem conta? ', link('Entrar', loginView))]);
}

function forgotView() {
  const box = h('div');
  authShell('Recuperar senha', 'Informe seu e-mail e enviaremos um link para criar uma nova senha.',
    form([field('email', 'E-mail', 'email', { autocomplete: 'email' })], async (d) => { const r = await api('POST', '/auth/forgot', d); box.className = 'alert ok'; box.textContent = r.message; }, 'Enviar link'),
    [link('Voltar para o login', loginView)]);
  $app.querySelector('form').after(box);
}

function resetView(token) {
  authShell('Nova senha', 'Escolha uma senha que você não usa em outros sites.',
    form([field('password', 'Nova senha', 'password', { autocomplete: 'new-password', minlength: 8, hint: 'Mínimo de 8 caracteres, com letras e números.' })],
      async (d) => { await api('POST', '/auth/reset', { token, password: d.password }); cleanUrl(); loginView(); toast('Senha alterada. Entre com a nova senha.'); }, 'Salvar nova senha'));
}

async function inviteView(token) {
  let info;
  try { info = await api('GET', '/invitations/preview?token=' + encodeURIComponent(token)); }
  catch (e) { return authShell('Convite indisponível', e.message + ' Peça um novo convite a quem convidou você.', null, [link('Ir para o login', () => { cleanUrl(); loginView(); })]); }
  authShell('Você foi convidado(a)', 'Entre em “' + info.account_name + '” usando ' + info.email + '.',
    form([field('name', 'Seu nome', 'text', { autocomplete: 'name' }), field('password', 'Crie uma senha', 'password', { autocomplete: 'new-password', minlength: 8, hint: 'Mínimo de 8 caracteres, com letras e números.' })],
      async (d) => { const r = await api('POST', '/invitations/accept', { token, ...d }); state.user = r.user; cleanUrl(); enter(); }, 'Aceitar convite'));
}

async function verifyView(token) {
  let ok = true, msg = 'E-mail confirmado. Obrigado!';
  try { await api('POST', '/auth/verify', { token }); } catch (e) { ok = false; msg = e.message; }
  cleanUrl();
  if (state.user) { await loadSession(); enter(); toast(msg, ok ? '' : 'error'); } else { loginView(); toast(msg, ok ? '' : 'error'); }
}

/* ---------- inicialização ---------- */
(async () => {
  await loadSession();
  const t = (k) => qs.get(k);
  if (t('reset')) return resetView(t('reset'));
  if (t('verify')) return verifyView(t('verify'));
  if (t('invite') && !state.user) return inviteView(t('invite'));
  state.user ? enter() : loginView();
})();
