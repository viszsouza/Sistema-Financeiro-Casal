import { api, state, upload } from '../api.js';
import { h, field, select, form, modal, toast, fill, curSym, money, parseMoney, inputMoney, today, fmtDate, monthLabel, monthRange, shiftMonth, emptyState, put } from '../ui.js';
import { refs, loadRefs, memberName } from '../store.js';

const TYPES = [['expense', 'Despesa'], ['income', 'Receita'], ['transfer', 'Transferência'], ['investment', 'Investimento']];
const METHODS = [['', '—'], ['pix', 'Pix'], ['debit', 'Débito'], ['credit', 'Crédito'], ['cash', 'Dinheiro'], ['boleto', 'Boleto'], ['transfer', 'Transferência'], ['other', 'Outro']];
const kindOf = (t) => t === 'income' ? 'income' : t === 'investment' ? 'investment' : 'expense';
const setOpts = (sel, opts, keep) => { sel.replaceChildren(...opts.map(([v, t]) => h('option', { value: v }, t))); sel.value = keep != null && opts.some(o => String(o[0]) === String(keep)) ? keep : ''; };
const radios = (name, opts, val, onchange, cls = 'seg') => h('fieldset', { class: cls }, opts.map(([v, t]) => h('label', {}, h('input', { type: 'radio', name, value: v, checked: v === val, onchange }), h('span', {}, t))));

/* ============ Formulário de lançamento (criar / editar) ============ */
export function openTxForm(tx, onSaved, preset) {
  const isEdit = !!tx; const me = state.user; let m;
  const type0 = tx?.type || preset || 'expense';
  const seg = radios('type', TYPES, type0, () => refresh(), 'seg seg-type');
  const amount = field('amount', 'Valor', 'text', { inputmode: 'decimal', placeholder: '0,00', value: tx ? inputMoney(tx.amount) : '', class: 'amount' });
  const desc = field('description', 'Descrição', 'text', { value: tx?.description, required: false, placeholder: 'Ex.: Mercado' });
  const date = field('date', 'Data', 'date', { value: tx?.date || today() });
  const catL = select('category_id', 'Categoria', [['', '—']], tx?.category_id), catS = catL.querySelector('select');
  const subL = select('subcategory_id', 'Subcategoria', [['', '—']], tx?.subcategory_id), subS = subL.querySelector('select');
  const respL = select('responsible_user_id', 'Quem', refs.members.map(x => [x.id, x.name]), tx?.responsible_user_id || me.id);
  const scope = radios('scope', [['individual', 'Individual'], ['shared', 'Compartilhado']], tx?.scope || 'individual', () => refresh(), 'seg small');
  const bankL = select('bank_account_id', 'Conta', [['', '—'], ...refs.banks.map(b => [b.id, b.name])], tx?.bank_account_id);
  const toL = select('to_bank_account_id', 'Conta de destino', [['', '—'], ...refs.banks.map(b => [b.id, b.name])], tx?.to_bank_account_id);
  const methL = select('payment_method', 'Forma de pagamento', METHODS, tx?.payment_method || '');
  const status = radios('status', [['paid', 'Pago'], ['pending', 'Pendente']], tx ? (tx.status === 'pending' ? 'pending' : 'paid') : 'paid', null, 'seg small');
  const notes = h('label', { for: 'f-notes' }, 'Observação', h('input', { id: 'f-notes', name: 'notes', value: tx?.notes || '' }));
  const tags = h('label', { for: 'f-tags' }, 'Tags', h('input', { id: 'f-tags', name: 'tags', value: (tx?.tags || []).join(', '), placeholder: 'separe por vírgula' }));

  /* divisão do casal */
  const splitBox = h('div', { class: 'split' }); let mode = 'equal';
  const sum = h('p', { class: 'hint', 'aria-live': 'polite' });
  const rowsBox = h('div', { class: 'split-rows' });
  const modeL = select('split_mode', 'Como dividir', [['equal', 'Igualmente'], ['percent', 'Percentuais'], ['amount', 'Valores']], 'equal'), modeS = modeL.querySelector('select');
  splitBox.append(modeL, rowsBox, sum);
  const curAmount = () => { const c = parseMoney(amount.querySelector('input').value); return Number.isNaN(c) ? 0 : c; };
  function renderSplit(prefill) {
    mode = modeS.value; const n = refs.members.length; const total = curAmount(); rowsBox.replaceChildren();
    refs.members.forEach((p, i) => {
      const pre = prefill?.find(s => s.user_id === p.id);
      let ctl;
      if (mode === 'equal') ctl = h('input', { type: 'checkbox', 'data-uid': p.id, checked: prefill ? !!pre : true, onchange: upd, 'aria-label': 'Incluir ' + p.name });
      else {
        const base = mode === 'percent' ? (i === 0 ? 100 - Math.floor(10000 / n) / 100 * (n - 1) : Math.floor(10000 / n) / 100) : (total ? (Math.floor(total / n) + (i < total - Math.floor(total / n) * n ? 1 : 0)) / 100 : '');
        const v = pre ? (mode === 'percent' ? pre.percent : pre.amount / 100) : base;
        ctl = h('input', { type: 'text', inputmode: 'decimal', 'data-uid': p.id, value: v === '' ? '' : String(Number(v).toFixed(2)).replace('.', ','), oninput: upd, 'aria-label': p.name + (mode === 'percent' ? ' (%)' : ' (' + curSym() + ')') });
      }
      rowsBox.append(h('label', { class: 'split-row' }, h('span', {}, p.name), ctl, mode === 'percent' ? '%' : mode === 'amount' ? curSym() : null));
    }); upd();
  }
  function splitPayload() {
    const ctls = [...rowsBox.querySelectorAll('input')];
    if (mode === 'equal') return { mode, items: ctls.filter(c => c.checked).map(c => ({ user_id: +c.dataset.uid })) };
    return { mode, items: ctls.map(c => ({ user_id: +c.dataset.uid, value: mode === 'percent' ? parseFloat(c.value.replace(',', '.')) || 0 : parseMoney(c.value) })) };
  }
  function upd() {
    const ctls = [...rowsBox.querySelectorAll('input')]; const total = curAmount();
    if (mode === 'equal') { const k = ctls.filter(c => c.checked).length; sum.textContent = k && total ? 'Cada pessoa paga cerca de ' + money(total / k) + '.' : (k ? '' : 'Marque ao menos uma pessoa.'); }
    else if (mode === 'percent') { const s = ctls.reduce((a, c) => a + (parseFloat(c.value.replace(',', '.')) || 0), 0); sum.textContent = 'Soma: ' + s.toFixed(2).replace('.', ',') + '% de 100%'; }
    else { const s = ctls.reduce((a, c) => a + (parseMoney(c.value) || 0), 0); sum.textContent = 'Soma: ' + money(s) + ' de ' + money(total); }
  }
  modeS.addEventListener('change', () => renderSplit());
  amount.querySelector('input').addEventListener('input', upd);

  function refresh() {
    const type = f.querySelector('input[name=type]:checked').value, sc = f.querySelector('input[name=scope]:checked').value, tr = type === 'transfer';
    const kind = kindOf(type), keepC = catS.value;
    setOpts(catS, [['', 'Sem categoria'], ...refs.categories.filter(c => c.kind === kind).map(c => [c.id, c.name])], keepC);
    refreshSubs();
    catL.hidden = subL.hidden = tr; scope.hidden = tr; respL.hidden = false; toL.hidden = !tr; splitBox.hidden = tr || sc !== 'shared';
    bankL.firstChild.textContent = tr ? 'Conta de origem' : 'Conta'; methL.hidden = tr;
    if (!splitBox.hidden && !rowsBox.children.length) {
      const sp = tx?.splits?.length ? tx.splits : null;
      if (sp) { const a = sp.map(x => x.amount); modeS.value = Math.max(...a) - Math.min(...a) <= 1 ? 'equal' : 'amount'; }   // preserva divisão desigual
      renderSplit(sp);
    }
    status.closest('.fld-status').hidden = false;
  }
  function refreshSubs() { const c = refs.categories.find(x => x.id == catS.value); setOpts(subS, [['', '—'], ...(c ? c.subcategories : []).map(s => [s.id, s.name])], subS.value); }
  catS.addEventListener('change', refreshSubs);

  const del = isEdit && tx.can_edit !== false ? h('button', { class: 'btn ghost danger', type: 'button', onclick: async () => {
    if (!confirm('Excluir este lançamento?')) return;
    try { await api('DELETE', '/transactions/' + tx.id); m.close(); toast('Lançamento excluído.'); onSaved && onSaved(); } catch (e) { toast(e.message, 'error'); } } }, 'Excluir') : null;

  const f = form([seg, amount, desc, h('div', { class: 'grid2' }, date, respL), scope, splitBox, h('div', { class: 'grid2' }, catL, subL), h('div', { class: 'grid2' }, bankL, toL, methL),
    h('div', { class: 'fld-status' }, h('span', { class: 'lbl' }, 'Situação'), status), notes, tags],
    async (d) => {
      const cents = parseMoney(d.amount); if (Number.isNaN(cents) || cents <= 0) throw Object.assign(new Error('Informe um valor maior que zero.'), { fields: { amount: 'Informe um valor maior que zero.' } });
      const type = d.type, shared = type !== 'transfer' && d.scope === 'shared';
      const body = { type, description: d.description, amount: cents, date: d.date, category_id: d.category_id || null, subcategory_id: d.subcategory_id || null, responsible_user_id: +d.responsible_user_id,
        scope: type === 'transfer' ? 'individual' : d.scope, bank_account_id: d.bank_account_id || null, to_bank_account_id: d.to_bank_account_id || null, payment_method: d.payment_method || null,
        status: d.status, notes: d.notes, tags: d.tags.split(',').map(s => s.trim()).filter(Boolean) };
      if (shared) { mode = modeS.value; body.split = splitPayload(); if (body.split.mode === 'amount' && body.split.items.some(i => Number.isNaN(i.value))) throw new Error('Informe o valor de cada pessoa.'); }
      await api(isEdit ? 'PUT' : 'POST', '/transactions' + (isEdit ? '/' + tx.id : ''), body);
      m.close(); toast(isEdit ? 'Lançamento atualizado.' : 'Lançamento salvo.'); onSaved && onSaved();
    }, isEdit ? 'Salvar' : 'Adicionar', { class: 'txform', extra: del });
  m = modal(isEdit ? 'Editar lançamento' : 'Novo lançamento', isEdit && tx.can_edit !== false ? h('div', {}, f, attachSection(tx)) : f);
  if (!isEdit) { const a = amount.querySelector('input'); a.focus(); }
  refresh();
}

/* ---- Comprovantes (PDF ou imagem, até 5 por lançamento) ---- */
function attachSection(tx) {
  const box = h('div', { class: 'attach' }), listEl = h('ul', { class: 'attach-list' }), err = h('span', { class: 'err', role: 'alert' });
  const kb = (n) => n >= 1048576 ? (n / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
  const paint = (items) => { fill(listEl, ...(items.length ? items.map(a => h('li', {}, h('a', { href: 'api/attachments/' + a.id, target: '_blank', rel: 'noopener' }, a.original_name), h('small', {}, kb(a.size_bytes)),
    h('button', { class: 'btn ghost small', type: 'button', 'aria-label': 'Remover ' + a.original_name, onclick: async () => { try { paint((await api('DELETE', '/attachments/' + a.id)).attachments); } catch (e) { err.textContent = e.message; } } }, '✕'))) : [h('li', { class: 'hint' }, 'Nenhum comprovante anexado.')])); };
  const input = h('input', { type: 'file', class: 'sr', id: 'att-' + tx.id, accept: 'application/pdf,image/jpeg,image/png,image/webp', onchange: async (e) => { const f = e.target.files[0]; if (!f) return; err.textContent = ''; try { paint((await upload('/transactions/' + tx.id + '/attachments', f)).attachments); } catch (x) { err.textContent = x.message; } e.target.value = ''; } });
  box.append(h('h3', {}, 'Comprovantes'), listEl, h('div', { class: 'row' }, input, h('label', { class: 'btn small ghost', for: 'att-' + tx.id, role: 'button', tabindex: '0' }, '+ Anexar arquivo'), h('small', { class: 'hint' }, 'PDF, JPG, PNG ou WebP · até 5 MB')), err);
  api('GET', '/transactions/' + tx.id + '/attachments').then(d => paint(d.attachments)).catch(() => paint([]));
  return box;
}

/* ============ Lista de lançamentos ============ */
const fmtShort = (d) => { const dt = new Date(d + 'T12:00:00'); return dt.toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: 'short' }); };
export async function transactionsView(root) {
  const S = { month: today().slice(0, 7), all: false, q: '', type: '', user: '', category: '', bank_account: '', status: '', scope: '', card: '', min: '', max: '', from: '', to: '', page: 1 };
  S.q = new URLSearchParams(location.hash.split('?')[1] || '').get('q') || ''; if (S.q) S.all = true;   // busca global procura em todos os períodos
  const listBox = h('div'), totalsBox = h('div', { class: 'totals' }), more = h('div', { class: 'row center' });
  let items = [], total = 0, timer;
  const monthLbl = h('strong', { class: 'month-lbl', 'aria-live': 'polite' });
  const nav = (n) => h('button', { class: 'btn ghost small', type: 'button', 'aria-label': n < 0 ? 'Mês anterior' : 'Próximo mês', onclick: () => { S.month = shiftMonth(S.month, n); S.all = false; load(true); } }, n < 0 ? '‹' : '›');
  const allBtn = h('button', { class: 'btn ghost small', type: 'button', onclick: () => { S.all = !S.all; load(true); } });
  const flt = (name, label, opts) => { const l = select(name, label, opts, ''); l.querySelector('select').addEventListener('change', (e) => { S[name] = e.target.value; load(true); }); return l; };
  const search = h('input', { type: 'search', value: S.q, placeholder: 'Buscar por descrição, observação ou tag', 'aria-label': 'Buscar lançamentos', oninput: (e) => { clearTimeout(timer); timer = setTimeout(() => { S.q = e.target.value; load(true); }, 300); } });
  const inp = (label, type, key, conv = (v) => v, ph) => h('label', {}, label, h('input', { type, inputmode: type === 'text' ? 'decimal' : undefined, placeholder: ph, value: S[key], onchange: (e) => { const v = e.target.value.trim(); const c = v === '' ? '' : conv(v); if (Number.isNaN(c)) { e.target.setAttribute('aria-invalid', 'true'); return; } e.target.removeAttribute('aria-invalid'); S[key] = c; load(true); } }));
  const filters = h('details', { class: 'filters' }, h('summary', {}, 'Filtros'), h('div', { class: 'grid3' },
    flt('type', 'Tipo', [['', 'Todos'], ...TYPES]), flt('user', 'Pessoa', [['', 'Todas'], ...refs.members.map(x => [x.id, x.name])]),
    flt('category', 'Categoria', [['', 'Todas'], ...refs.categories.map(c => [c.id, c.name])]), flt('bank_account', 'Conta', [['', 'Todas'], ...refs.banks.map(b => [b.id, b.name])]),
    flt('status', 'Situação', [['', 'Todas'], ['paid', 'Pago'], ['pending', 'Pendente'], ['overdue', 'Atrasado']]), flt('scope', 'Tipo de gasto', [['', 'Todos'], ['individual', 'Individual'], ['shared', 'Compartilhado']]),
    flt('card', 'Cartão', [['', 'Todos'], ...refs.cards.map(c => [c.id, c.name])]), inp('Valor mínimo', 'text', 'min', (v) => { const c = parseMoney(v); return Number.isNaN(c) ? c : c; }, '0,00'), inp('Valor máximo', 'text', 'max', (v) => parseMoney(v), '0,00'),
    inp('De (data)', 'date', 'from'), inp('Até (data)', 'date', 'to')));
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Lançamentos'), h('div', { class: 'row' }, nav(-1), monthLbl, nav(1), allBtn)), search, filters, totalsBox, listBox, more);

  async function load(reset) {
    if (reset) { S.page = 1; items = []; }
    const p = new URLSearchParams({ page: S.page, per_page: 30 });
    const custom = S.from || S.to; if (custom) { if (S.from) p.set('from', S.from); if (S.to) p.set('to', S.to); } else if (!S.all) { const [a, b] = monthRange(S.month); p.set('from', a); p.set('to', b); }
    for (const k of ['q', 'type', 'user', 'category', 'bank_account', 'status', 'scope', 'card', 'min', 'max']) if (S[k] !== '') p.set(k, S[k]);
    monthLbl.textContent = custom ? 'Período personalizado' : S.all ? 'Todo o período' : monthLabel(S.month); allBtn.textContent = S.all ? 'Ver por mês' : 'Todo o período';
    try {
      const r = await api('GET', '/transactions?' + p); items = items.concat(r.transactions); total = r.total; paint(r.totals);
    } catch (e) { listBox.replaceChildren(h('div', { class: 'alert error' }, e.message)); }
  }
  function paint(t) {
    const bal = t.income - t.expense - t.investment;
    totalsBox.replaceChildren(...[['Receitas', t.income, 'pos'], ['Despesas', t.expense, 'neg'], ['Investimentos', t.investment, ''], ['Resultado', bal, bal < 0 ? 'neg' : 'pos']].map(([l, v, c]) => h('div', { class: 'tot ' + c }, h('span', {}, l), h('b', {}, money(v)))));
    if (!items.length) {
      const filtered = S.q || S.type || S.user || S.category || S.bank_account || S.status || S.scope || S.card || S.min !== '' || S.max !== '' || S.from || S.to;
      listBox.replaceChildren(filtered ? emptyState('Nenhum lançamento encontrado com esses filtros.') : emptyState(S.all ? 'Você ainda não possui lançamentos registrados.' : 'Nenhum lançamento neste mês.', '+ Adicionar primeiro lançamento', () => openTxForm(null, () => load(true))));
      more.replaceChildren(); return;
    }
    const byDate = new Map(); items.forEach(i => { if (!byDate.has(i.date)) byDate.set(i.date, []); byDate.get(i.date).push(i); });
    listBox.replaceChildren(...[...byDate].map(([d, rows]) => h('section', { class: 'day' }, h('h3', {}, fmtShort(d)), h('ul', { class: 'tx-list' }, rows.map(row)))));
    more.replaceChildren(...(items.length < total ? [h('button', { class: 'btn ghost', type: 'button', onclick: () => { S.page++; load(); } }, 'Carregar mais')] : []));
  }
  function row(t) {
    const sign = t.type === 'income' ? '+' : t.type === 'transfer' ? '' : '−';
    const meta = [t.type === 'transfer' ? (t.bank_account_name || (t.investment_id ? 'Investimento' : '?')) + ' → ' + (t.to_bank_account_name || (t.card_name ? 'Fatura ' + t.card_name : '?')) : (t.category_name ? t.category_name + (t.subcategory_name ? ' / ' + t.subcategory_name : '') : 'Sem categoria'), t.responsible_name, t.type !== 'transfer' ? (t.card_name ? 'Cartão ' + t.card_name : t.bank_account_name) : null].filter(Boolean).join(' · ');
    const st = t.status_effective; const open = () => openTxForm(t, () => load(true));
    return h('li', { class: 'tx ' + t.type },
      h('button', { class: 'tx-main', type: 'button', disabled: !t.can_edit, onclick: open, 'aria-label': (t.can_edit ? 'Editar ' : '') + t.description },
        h('span', { class: 'tx-dot ' + t.type, 'aria-hidden': 'true' }, (t.category_name || TYPES.find(x => x[0] === t.type)[1]).charAt(0).toUpperCase()),
        h('span', { class: 'tx-info' }, h('b', {}, t.description), h('small', {}, meta),
          t.splits.length ? h('small', { class: 'splits' }, t.splits.map(s => memberName(s.user_id) + ' ' + money(s.amount)).join(' · ')) : null),
        h('span', { class: 'tx-right' }, h('b', { class: 'amt ' + t.type }, sign + ' ' + money(t.amount)),
          h('span', { class: 'badges' }, t.attachment_count ? h('span', { class: 'badge', title: 'Comprovantes anexados' }, '📎 ' + t.attachment_count) : null, t.locked ? h('span', { class: 'badge' }, t.card_name ? 'Cartão' : t.investment_id ? 'Investimento' : 'Parcela') : null, t.scope === 'shared' ? h('span', { class: 'badge' }, 'Compartilhado') : null, st !== 'paid' ? h('span', { class: 'badge ' + (st === 'overdue' ? 'late' : 'wait') }, st === 'overdue' ? 'Atrasado' : 'Pendente') : null))),
      st !== 'paid' && t.can_edit ? h('button', { class: 'btn small ghost pay', type: 'button', 'aria-label': 'Marcar ' + t.description + ' como pago', onclick: async () => { try { await api('POST', '/transactions/' + t.id + '/status', { status: 'paid' }); toast('Marcado como pago.'); load(true); } catch (e) { toast(e.message, 'error'); } } }, '✓ Pagar') : null);
  }
  load(true);
}
