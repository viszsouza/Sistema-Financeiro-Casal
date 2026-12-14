/* Componentes de interface reutilizáveis. Todo texto dinâmico entra via textContent (sem XSS). */
export function h(tag, attrs = {}, ...kids) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === false || v == null) continue;
    if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else if (k === 'class') el.className = v;
    else if (k === 'value') el.value = v;
    else if (k === 'style') el.style.cssText = v;   // via CSSOM: a CSP bloqueia style="" inline, mas permite isto
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const c of kids.flat(Infinity)) if (c != null && c !== false) el.append(c.nodeType ? c : document.createTextNode(String(c)));
  return el;
}
export const RINGS = '<svg viewBox="0 0 100 100" aria-hidden="true"><circle cx="38" cy="50" r="30" fill="none" stroke="#35B6A3" stroke-width="9"/><circle cx="62" cy="50" r="30" fill="none" stroke="#E3A72F" stroke-width="9"/></svg>';
export function svg(html, cls) { const d = h('span', { class: cls }); d.innerHTML = html; return d; }   // somente HTML estático
export const brand = () => h('div', { class: 'brand' }, svg(RINGS), 'Finanças a Dois');
export const link = (text, fn) => h('a', { href: '#', onclick: (e) => { e.preventDefault(); fn(); } }, text);

export function toast(msg, type = '') {
  const t = h('div', { class: 'toast ' + type }, msg);
  document.getElementById('toasts').append(t); setTimeout(() => t.remove(), 4200);
}

/* ---------- formulários ---------- */
export function field(name, label, type = 'text', o = {}) {
  const id = 'f-' + name;
  return h('label', { for: id, class: o.class }, label,
    h('input', { id, name, type, autocomplete: o.autocomplete, required: o.required !== false, value: o.value ?? undefined, minlength: o.minlength, inputmode: o.inputmode, placeholder: o.placeholder, 'aria-describedby': id + '-e' }),
    o.hint ? h('span', { class: 'hint' }, o.hint) : null, h('span', { class: 'err', id: id + '-e' }));
}
/** opts: [[valor, rótulo], ...] */
export function select(name, label, opts, value, o = {}) {
  const id = 'f-' + name;
  const s = h('select', { id, name, required: o.required, 'aria-describedby': id + '-e' }, opts.map(([v, t]) => h('option', { value: v }, t)));
  s.value = value ?? ''; return h('label', { for: id, class: o.class }, label, s, h('span', { class: 'err', id: id + '-e' }));
}
export function form(children, onSubmit, label, o = {}) {
  const msg = h('div', { role: 'alert' });
  const btn = h('button', { class: 'btn', type: 'submit' }, label);
  const f = h('form', { novalidate: true, class: o.class }, children, msg, h('div', { class: 'row end' }, o.extra, btn));
  f.addEventListener('submit', async (e) => {
    e.preventDefault();
    f.querySelectorAll('.err').forEach(x => x.textContent = ''); f.querySelectorAll('[aria-invalid]').forEach(x => x.removeAttribute('aria-invalid'));
    msg.className = ''; msg.textContent = ''; btn.disabled = true;
    try { await onSubmit(Object.fromEntries(new FormData(f)), f); }
    catch (err) {
      msg.className = 'alert error'; msg.textContent = err.message;
      for (const [k, v] of Object.entries(err.fields || {})) {
        const i = f.querySelector('[name="' + k + '"]'); const e2 = f.querySelector('#f-' + k + '-e');
        if (i) i.setAttribute('aria-invalid', 'true'); if (e2) e2.textContent = v;
      }
      const bad = f.querySelector('[aria-invalid]'); if (bad) bad.focus();
    } finally { btn.disabled = false; }
  });
  return f;
}

/* ---------- modal acessível ---------- */
let openModals = 0;
export function modal(title, body) {
  const prev = document.activeElement; openModals++; const appEl = document.getElementById('app'); if (appEl) appEl.inert = true;   // o fundo não recebe foco nem leitor de tela
  const box = h('div', { class: 'modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': title },
    h('div', { class: 'modal-head' }, h('h2', {}, title), h('button', { class: 'btn ghost small', type: 'button', 'aria-label': 'Fechar', onclick: () => close() }, '✕')), body);
  const back = h('div', { class: 'backdrop', onmousedown: (e) => { if (e.target === back) close(); } }, box);
  const key = (e) => {
    if (e.key === 'Escape') { close(); return; }
    if (e.key !== 'Tab') return; const f = [...box.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select,textarea,[tabindex]:not([tabindex="-1"])')].filter(x => !x.closest('[hidden]'));
    if (!f.length) { e.preventDefault(); return; } const first = f[0], last = f[f.length - 1];
    if (e.shiftKey && (document.activeElement === first || !box.contains(document.activeElement))) { e.preventDefault(); last.focus(); } else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  };
  let closed = false;
  function close() { if (closed) return; closed = true; document.removeEventListener('keydown', key); back.remove(); openModals = Math.max(0, openModals - 1); if (!openModals) { document.body.classList.remove('noscroll'); if (appEl) appEl.inert = false; } prev && prev.focus && prev.focus(); }
  document.addEventListener('keydown', key); document.body.append(back); document.body.classList.add('noscroll');
  const first = box.querySelector('input:not([type=radio]),select,textarea'); (first || box).focus && (first || box).focus();
  return { close };
}

/* ---------- dinheiro e datas (valores trafegam em centavos) ---------- */
let FMT = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
export function setCurrency(c) { try { FMT = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: c || 'BRL' }); } catch (e) { /* mantém o formato anterior */ } }
export const curSym = () => (FMT.formatToParts(0).find(p => p.type === 'currency') || { value: 'R$' }).value;
export const money = (c) => FMT.format((Number(c) || 0) / 100);
export const fmtDateTime = (iso) => { const d = new Date(iso.replace(' ', 'T')); return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }); };
export const initial = (n) => (n || '?').trim().charAt(0).toUpperCase();
/** Bolinha com a foto da pessoa (ou a inicial). */
export const avatar = (m, cls = '') => m.avatar ? h('img', { class: 'avatar ' + cls, src: m.avatar, alt: '', loading: 'lazy' }) : h('span', { class: 'avatar ph ' + cls, style: m.color ? 'background:' + m.color : '', 'aria-hidden': 'true' }, initial(m.name));
export function parseMoney(s) {
  s = String(s ?? '').trim().replace(/[R$\s]/g, ''); if (s === '') return NaN;
  const neg = s.startsWith('-'); s = s.replace('-', '');
  if (s.includes(',')) s = s.replace(/\./g, '').replace(',', '.'); else if ((s.match(/\./g) || []).length > 1) s = s.replace(/\./g, '');
  if (!/^\d+(\.\d{1,2})?$/.test(s)) return NaN;
  const c = Math.round(parseFloat(s) * 100); return neg ? -c : c;
}
export const inputMoney = (c) => (c / 100).toFixed(2).replace('.', ',');
export const today = () => new Date().toLocaleDateString('sv-SE');
export const fmtDate = (d) => { const [y, m, dd] = d.split('-'); return dd + '/' + m + '/' + y; };
const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
export const monthLabel = (ym) => { const [y, m] = ym.split('-'); return MONTHS[+m - 1] + ' de ' + y; };
export const monthRange = (ym) => { const [y, m] = ym.split('-').map(Number); const last = new Date(y, m, 0).getDate(); return [ym + '-01', ym + '-' + String(last).padStart(2, '0')]; };
export const shiftMonth = (ym, n) => { const [y, m] = ym.split('-').map(Number); const d = new Date(y, m - 1 + n, 1); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'); };
export const emptyState = (text, btnText, fn) => h('div', { class: 'empty-state' }, h('p', {}, text), btnText ? h('button', { class: 'btn', type: 'button', onclick: fn }, btnText) : null);
export const loading = () => h('p', { class: 'boot' }, 'Carregando…');

export const put = (root, ...kids) => { root.append(...kids.flat(Infinity).filter(k => k != null && k !== false)); return root; };
export const radios = (name, opts, val, onchange, cls = 'seg') => h('fieldset', { class: cls }, opts.map(([v, t]) => h('label', {}, h('input', { type: 'radio', name, value: v, checked: v === val, onchange }), h('span', {}, t))));
const dim = (y, m) => new Date(y, m, 0).getDate();
const pad2 = (n) => String(n).padStart(2, '0');
/** Vencimento da fatura em que cai uma compra (mesma regra do servidor). */
export function invoiceDue(p, closing, due) {
  let [y, m, d] = p.split('-').map(Number);
  if (d > Math.min(closing, dim(y, m))) { m++; if (m > 12) { m = 1; y++; } }
  if (due <= closing) { m++; if (m > 12) { m = 1; y++; } }
  return y + '-' + pad2(m) + '-' + pad2(Math.min(due, dim(y, m)));
}
/** replaceChildren que ignora null/false (o nativo escreveria "null" na tela). */
export const fill = (el, ...kids) => { el.replaceChildren(...kids.flat(Infinity).filter(k => k != null && k !== false)); return el; };
/** Lê um valor em reais do formulário e devolve centavos (ou lança erro ligado ao campo). */
export function cents(v, field, label, allowEmpty = false) {
  if (allowEmpty && String(v ?? '').trim() === '') return null;
  const c = parseMoney(v); if (Number.isNaN(c) || c < 0) throw Object.assign(new Error(label + ' inválido.'), { fields: { [field]: label + ' inválido.' } }); return c;
}

/** Estado de erro: mensagem + botão para tentar de novo. */
export const errorBox = (e, retry) => h('div', { class: 'err-box' }, h('div', { class: 'alert error', role: 'alert' }, (e && e.message) || 'Algo deu errado.'), retry ? h('button', { class: 'btn small', type: 'button', onclick: retry }, 'Tentar novamente') : null);
