import { api, state, upload } from '../api.js';
import { h, field, select, form, toast, fmtDateTime, put, fill, avatar, emptyState, errorBox } from '../ui.js';
import { rebuildShell } from '../app.js';

let tab = 'perfil';
const ENTITIES = [['', 'Tudo'], ['transaction', 'Lançamentos'], ['purchase', 'Compras parceladas'], ['invoice_payment', 'Pagamento de fatura'], ['investment', 'Investimentos'], ['goal', 'Metas'], ['budget', 'Orçamento'], ['debt', 'Dívidas'], ['bank_account', 'Contas'], ['credit_card', 'Cartões'], ['category', 'Categorias'], ['member', 'Membros'], ['account', 'Conta'], ['report_export', 'Relatórios exportados'], ['data_export', 'Exportação de dados']];
const ACTIONS = { create: 'Criou', update: 'Alterou', delete: 'Excluiu', login: 'Entrou', logout: 'Saiu' };

function photoControl(label, current, name, endpoint, canEdit) {
  const input = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', class: 'sr', id: 'ph-' + endpoint, onchange: async (e) => {
    const f = e.target.files[0]; if (!f) return; try { const r = await upload(endpoint, f); state.user = r.user; toast('Foto atualizada.'); rebuildShell(); } catch (err) { toast(err.message, 'error'); } e.target.value = ''; } });
  const del = async () => { try { const r = await api('DELETE', endpoint); state.user = r.user; toast('Foto removida.'); rebuildShell(); } catch (e) { toast(e.message, 'error'); } };
  return h('div', { class: 'photo-ctl' }, avatar({ name, avatar: current }, 'big'), h('div', {}, h('b', {}, label), canEdit ? h('div', { class: 'row' }, input, h('label', { class: 'btn small ghost', for: 'ph-' + endpoint, tabindex: '0', role: 'button' }, current ? 'Trocar foto' : 'Enviar foto'), current ? h('button', { class: 'btn small ghost', type: 'button', onclick: del }, 'Remover') : null,
    h('span', { class: 'hint' }, 'JPG, PNG ou WebP, até 3 MB')) : h('span', { class: 'hint' }, 'Só o administrador altera.')));
}

export async function settingsView(root) {
  const u = state.user, admin = u.role === 'admin';
  const TABS = [['perfil', 'Perfil'], ['conta', 'Conta do casal'], ['notif', 'Notificações'], ['seg', 'Segurança'], ['dados', 'Dados'], ...(admin ? [['audit', 'Auditoria']] : [])];
  if (!TABS.some(t => t[0] === tab)) tab = 'perfil';
  const tabs = h('div', { class: 'tabs', role: 'tablist' }, TABS.map(([k, t]) => h('button', { class: 'tab', role: 'tab', type: 'button', 'data-k': k, 'aria-selected': String(k === tab), onclick: () => { tab = k; tabs.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.k === k))); show(); } }, t)));
  const body = h('div', { class: 'dash' }); put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Configurações')), tabs, body);
  const panel = (title, ...k) => h('section', { class: 'panel' }, h('h2', {}, title), ...k);

  async function show() {
    fill(body, h('p', { class: 'boot' }, 'Carregando…'));
    try { await ({ perfil, conta, notif, seg, dados, audit })[tab](); } catch (e) { fill(body, errorBox(e, show)); }
  }

  async function perfil() {
    fill(body,
      panel('Seu perfil', photoControl('Foto de perfil', u.avatar, u.name, '/profile/avatar', true),
        form([field('name', 'Nome', 'text', { value: u.name }), field('phone', 'Telefone', 'tel', { value: u.phone || '', required: false }), field('birth_date', 'Data de nascimento', 'date', { value: u.birth_date || '', required: false }),
          h('p', { class: 'hint' }, 'E-mail de acesso: ' + u.email)], async (d) => { const r = await api('PUT', '/profile', { name: d.name, phone: d.phone, birth_date: d.birth_date }); state.user = r.user; toast('Perfil atualizado.'); rebuildShell(); }, 'Salvar perfil')),
      panel('Alterar senha', form([field('current_password', 'Senha atual', 'password', { autocomplete: 'current-password' }), field('new_password', 'Nova senha', 'password', { autocomplete: 'new-password', hint: 'Mínimo de 8 caracteres, com letras e números.' }), field('confirm', 'Repita a nova senha', 'password', { autocomplete: 'new-password' })],
        async (d, f) => { if (d.new_password !== d.confirm) throw Object.assign(new Error('As senhas não conferem.'), { fields: { confirm: 'As senhas não conferem.' } }); await api('POST', '/auth/password', { current_password: d.current_password, new_password: d.new_password }); f.reset(); toast('Senha alterada.'); }, 'Alterar senha')));
  }

  async function conta() {
    const a = u.account;
    fill(body, panel('Conta do casal', photoControl('Foto do casal', a.photo, a.name, '/account/photo', admin),
      admin ? form([field('name', 'Nome do casal', 'text', { value: a.name }), select('currency', 'Moeda', [['BRL', 'Real (R$)'], ['USD', 'Dólar (US$)'], ['EUR', 'Euro (€)']], a.currency),
        h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'members_can_edit_shared', checked: a.members_can_edit_shared }), 'Membros podem editar lançamentos compartilhados'),
        h('p', { class: 'hint' }, 'A moeda muda só a forma de exibir os valores; não converte nada.')],
        async (d) => { const r = await api('PUT', '/account', { name: d.name, currency: d.currency, members_can_edit_shared: !!d.members_can_edit_shared }); u.account = r.account; toast('Conta atualizada.'); rebuildShell(); }, 'Salvar')
        : h('p', { class: 'hint' }, 'Só o administrador altera as configurações do casal. Nome atual: ' + a.name)),
      panel('Gerenciar', h('ul', { class: 'more-list' }, [['pessoas', 'Pessoas e convites'], ['categorias', 'Categorias e subcategorias'], ['contas', 'Contas bancárias'], ['cartoes', 'Cartões'], ['metas', 'Metas']].map(([k, t]) => h('li', {}, h('a', { href: '#/' + k }, t))))));
  }

  async function notif() {
    const p = await api('GET', '/settings/notifications'), boxes = {};
    fill(body, panel('Quais avisos você quer receber', h('p', { class: 'hint' }, 'Os avisos aparecem no sino do sistema. Cada pessoa do casal escolhe os seus.'),
      h('div', { class: 'checks' }, Object.entries(p.labels).map(([k, t]) => h('label', { class: 'check' }, boxes[k] = h('input', { type: 'checkbox', checked: p.types[k] }), t))),
      h('label', { class: 'check' }, boxes.email = h('input', { type: 'checkbox', checked: p.email }), 'Também enviar por e-mail (' + u.email + ')'), h('p', { class: 'hint' }, 'Em breve: avisos por WhatsApp e notificações push.'),
      h('button', { class: 'btn', type: 'button', onclick: async () => { try { await api('PUT', '/settings/notifications', { types: Object.fromEntries(Object.keys(p.labels).map(k => [k, boxes[k].checked])), email: boxes.email.checked }); toast('Preferências salvas.'); } catch (e) { toast(e.message, 'error'); } } }, 'Salvar preferências')));
  }

  async function seg() {
    const s = await api('GET', '/settings/security');
    fill(body, panel('Acesso', h('dl', { class: 'kv' }, h('dt', {}, 'E-mail'), h('dd', {}, s.email + (s.email_verified ? ' · confirmado' : ' · não confirmado')), h('dt', {}, 'Último acesso'), h('dd', {}, s.last_login_at ? fmtDateTime(s.last_login_at) : '—')),
      s.email_verified ? null : h('button', { class: 'btn small', type: 'button', onclick: async () => { try { await api('POST', '/auth/resend-verification', {}); toast('E-mail enviado.'); } catch (e) { toast(e.message, 'error'); } } }, 'Reenviar e-mail de confirmação')),
      panel('Acessos recentes', s.recent_logins.length ? h('ul', { class: 'mini' }, s.recent_logins.map(l => h('li', {}, h('span', {}, fmtDateTime(l.created_at)), h('small', {}, 'IP ' + (l.ip || '—'))))) : h('p', { class: 'empty' }, 'Sem registros.'), h('p', { class: 'hint' }, 'Se não reconhecer um acesso, troque a senha na aba Perfil.')));
  }

  async function dados() {
    fill(body, panel('Seus dados financeiros', h('p', {}, 'Os dados são do casal. Você pode baixar uma cópia completa a qualquer momento.'),
      admin ? h('a', { class: 'btn', href: 'api/export', download: '' }, '⬇ Exportar tudo (JSON)') : h('p', { class: 'hint' }, 'A exportação completa é feita pelo administrador. Os relatórios em PDF e CSV estão disponíveis para todos.'), h('a', { href: '#/relatorios' }, 'Ir para Relatórios')),
      admin ? panel('Excluir a conta do casal', h('div', { class: 'alert error' }, 'Atenção: isso encerra o acesso de todas as pessoas à conta. Exporte seus dados antes.'),
        form([field('password', 'Sua senha', 'password', { autocomplete: 'current-password' }), field('confirm', 'Digite EXCLUIR para confirmar', 'text', { autocomplete: 'off' })],
          async (d) => { if (!confirm('Excluir definitivamente a conta do casal?')) return; await api('POST', '/account/delete', d); location.hash = ''; location.reload(); }, 'Excluir conta', { class: 'danger-form' })) : null);
  }

  async function audit() {
    let ent = '', before = null, logs = []; const list = h('div'), foot = h('div', { class: 'row center' }); const es = select('entity', 'Tipo de registro', ENTITIES, '', { class: 'inline-sel' }); es.querySelector('select').addEventListener('change', (e) => { ent = e.target.value; load(true); });
    fill(body, panel('Auditoria', h('p', { class: 'hint' }, 'Toda alteração financeira fica registrada, com o valor anterior e o novo.'), es, list, foot));
    async function load(reset) {
      const q = new URLSearchParams({ limit: 30 }); if (ent) q.set('entity', ent); if (!reset && before) q.set('before', before);
      const d = await api('GET', '/audit?' + q); logs = reset ? d.logs : logs.concat(d.logs); before = d.next_before;
      fill(list, logs.length ? h('ul', { class: 'audit' }, logs.map(l => h('li', {}, h('details', {}, h('summary', {}, h('b', {}, (ACTIONS[l.action] || l.action) + ' · ' + l.entity + (l.entity_id ? ' #' + l.entity_id : '')), h('small', {}, (l.user_name || '—') + ' · ' + fmtDateTime(l.created_at) + (l.ip ? ' · ' + l.ip : ''))),
        h('div', { class: 'diff' }, l.old_data ? h('div', {}, h('b', {}, 'Antes'), h('pre', {}, JSON.stringify(l.old_data, null, 1))) : null, l.new_data ? h('div', {}, h('b', {}, 'Depois'), h('pre', {}, JSON.stringify(l.new_data, null, 1))) : null, !l.old_data && !l.new_data ? h('small', {}, 'Sem detalhes.') : null))))) : emptyState('Nenhum registro.'));
      fill(foot, before ? h('button', { class: 'btn ghost', type: 'button', onclick: () => load(false) }, 'Carregar mais') : null);
    }
    await load(true);
  }
  show();
}
