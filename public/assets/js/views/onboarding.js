import { api, state, loadSession } from '../api.js';
import { h, field, put, fill, money, parseMoney, toast } from '../ui.js';

const GOALS = ['Reserva de emergência', 'Viagem', 'Comprar um carro', 'Comprar uma casa', 'Casamento', 'Quitar dívidas', 'Investir mais', 'Outro'];
const choice = (type, name, value, label, checked, onchange) => h('label', { class: 'choice' }, h('input', { type, name, value, checked, onchange }), label);
const yesno = (name, val, onchange) => h('div', { class: 'choices', role: 'radiogroup' }, choice('radio', name, 'yes', 'Sim', val === 'yes', onchange), choice('radio', name, 'no', 'Não', val === 'no', onchange));

/** Primeiro acesso: 8 perguntas, uma por tela, que viram a configuração inicial da conta. */
export async function onboardingView(root) {
  const st = await api('GET', '/onboarding');
  const a = { name: state.user.name, partner_name: '', partner_email: '', income: '', income_day: '', expenses: ['Moradia', 'Alimentação', 'Transporte'].filter(c => st.categories.includes(c)), goals: {}, has_debts: 'no', has_investments: 'no', has_reserve: 'no', reserve_amount: '' };
  const box = h('div', { class: 'wizard' }); put(root, box); let i = 0;
  const bad = (msg, el) => { if (el) { el.setAttribute('aria-invalid', 'true'); el.focus(); } return msg; };
  const val = (el) => el.value.trim();

  const STEPS = [
    () => { const n = field('name', 'Seu nome', 'text', { value: a.name, autocomplete: 'name' }); return { title: 'Como você se chama?', nodes: [n], collect: () => { const v = val(n.querySelector('input')); if (!v) return bad('Informe seu nome.', n.querySelector('input')); a.name = v; } }; },
    () => { const n = field('partner_name', 'Nome de quem divide as finanças com você', 'text', { value: a.partner_name, required: false, hint: 'Opcional.' }), e = field('partner_email', 'E-mail para enviarmos o convite', 'email', { value: a.partner_email, required: false, hint: 'Opcional. A pessoa recebe um link para entrar na conta.' });
      return { title: 'Com quem você divide as finanças?', nodes: [n, e], collect: () => { const em = val(e.querySelector('input')); if (em && !/^\S+@\S+\.\S+$/.test(em)) return bad('E-mail inválido.', e.querySelector('input')); a.partner_name = val(n.querySelector('input')); a.partner_email = em; } }; },
    () => { const r = field('income', 'Renda mensal aproximada (sua)', 'text', { value: a.income, inputmode: 'decimal', required: false, placeholder: '0,00' }), d = field('income_day', 'Dia em que costuma receber', 'number', { value: a.income_day, required: false, hint: 'Se informar, criamos seu salário como receita recorrente mensal.' });
      return { title: 'Qual é a sua renda?', hint: 'Usamos para sugerir limites no Orçamento. Dá para mudar tudo depois.', nodes: [r, d], collect: () => { const v = val(r.querySelector('input')); if (v && Number.isNaN(parseMoney(v))) return bad('Informe um valor válido.', r.querySelector('input')); const dy = val(d.querySelector('input')); if (dy && (+dy < 1 || +dy > 31)) return bad('O dia deve estar entre 1 e 31.', d.querySelector('input')); a.income = v; a.income_day = dy; } }; },
    () => { const boxes = st.categories.map(c => choice('checkbox', 'exp', c, c, a.expenses.includes(c))); return { title: 'Quais são as principais despesas?', hint: 'Marque as categorias que mais pesam. Com a renda informada, sugerimos um limite mensal para cada uma.', nodes: [h('div', { class: 'choices' }, boxes)], collect: () => { a.expenses = boxes.filter(b => b.querySelector('input').checked).map(b => b.querySelector('input').value); } }; },
    () => { const rows = h('div'); const draw = () => fill(rows, ...GOALS.filter(g => a.goals[g]).map(g => h('div', { class: 'wz-goal' }, field('amt-' + g, g + ' — valor (opcional)', 'text', { inputmode: 'decimal', required: false, value: a.goals[g].amount, placeholder: '0,00' }), field('dl-' + g, 'Prazo (opcional)', 'date', { required: false, value: a.goals[g].deadline }))));
      const boxes = GOALS.map(g => choice('checkbox', 'goal', g, g, !!a.goals[g], (e) => { if (e.target.checked) a.goals[g] = a.goals[g] || { amount: '', deadline: '' }; else delete a.goals[g]; draw(); })); draw();
      return { title: 'Quais são os objetivos financeiros?', hint: 'Metas com valor são criadas já. As sem valor ficam anotadas para você definir depois.', nodes: [h('div', { class: 'choices' }, boxes), rows], collect: () => { for (const g of Object.keys(a.goals)) { const am = rows.querySelector(`[name="amt-${g}"]`), dl = rows.querySelector(`[name="dl-${g}"]`); const v = val(am); if (v && (Number.isNaN(parseMoney(v)) || parseMoney(v) <= 0)) return bad('Valor inválido em "' + g + '".', am); a.goals[g] = { amount: v, deadline: dl.value }; } } }; },
    () => ({ title: 'Vocês possuem dívidas?', hint: 'Se sim, deixamos o cadastro de dívidas nos seus próximos passos.', nodes: [yesno('d', a.has_debts, (e) => { a.has_debts = e.target.value; })], collect: () => {} }),
    () => ({ title: 'Vocês possuem investimentos?', hint: 'Se sim, lembramos você de cadastrá-los para acompanhar a rentabilidade.', nodes: [yesno('v', a.has_investments, (e) => { a.has_investments = e.target.value; })], collect: () => {} }),
    () => { const amt = field('reserve_amount', 'Valor atual da reserva', 'text', { inputmode: 'decimal', required: false, value: a.reserve_amount, placeholder: '0,00' }); amt.hidden = a.has_reserve !== 'yes';
      return { title: 'Vocês possuem reserva de emergência?', hint: 'Configuramos o acompanhamento da reserva, com meta inicial de 6 meses de despesas.', nodes: [yesno('r', a.has_reserve, (e) => { a.has_reserve = e.target.value; amt.hidden = a.has_reserve !== 'yes'; }), amt], collect: () => { const v = val(amt.querySelector('input')); if (a.has_reserve === 'yes' && v && Number.isNaN(parseMoney(v))) return bad('Informe um valor válido.', amt.querySelector('input')); a.reserve_amount = a.has_reserve === 'yes' ? v : ''; } }; },
  ];

  const skip = h('button', { class: 'btn ghost small', type: 'button', onclick: async () => { try { await api('POST', '/onboarding/skip'); location.hash = '#/inicio'; } catch (e) { toast(e.message, 'error'); } } }, 'Pular por enquanto');
  function show() {
    const s = STEPS[i](), total = STEPS.length, err = h('div', { class: 'alert error', role: 'alert', hidden: true });
    fill(box, h('div', { class: 'wz-progress' }, h('div', { class: 'row between' }, h('b', {}, `Passo ${i + 1} de ${total}`), skip), h('div', { class: 'meter', role: 'progressbar', 'aria-valuemin': 1, 'aria-valuemax': total, 'aria-valuenow': i + 1, 'aria-label': 'Progresso do cadastro inicial' }, h('span', { style: `width:${(i + 1) / total * 100}%` }))),
      h('form', { class: 'wz-card', novalidate: true, onsubmit: (e) => { e.preventDefault(); const m = s.collect(); if (m) { err.textContent = m; err.hidden = false; return; } i++; i < total ? show() : review(); } },
        h('h1', { tabindex: '-1' }, s.title), s.hint ? h('p', { class: 'hint' }, s.hint) : null, ...s.nodes, err,
        h('div', { class: 'wz-nav' }, i > 0 ? h('button', { class: 'btn ghost', type: 'button', onclick: () => { i--; show(); } }, 'Voltar') : h('span'), h('button', { class: 'btn', type: 'submit' }, i === total - 1 ? 'Revisar' : 'Próximo'))));
    box.querySelector('h1').focus();
  }

  function review() {
    const income = a.income ? parseMoney(a.income) : 0, goals = Object.entries(a.goals), lines = [`Você: ${a.name}`, a.partner_name ? `Parceiro(a): ${a.partner_name}${a.partner_email ? ' (enviaremos o convite para ' + a.partner_email + ')' : ''}` : null,
      income ? `Renda: ${money(income)}${a.income_day ? ` — criaremos o salário recorrente todo dia ${a.income_day}` : ''}` : 'Renda: não informada (não criaremos limites sugeridos)',
      income && a.expenses.length ? `Limites sugeridos no Orçamento para: ${a.expenses.join(', ')}` : null, goals.length ? 'Metas: ' + goals.map(([g, v]) => g + (v.amount ? ` (${money(parseMoney(v.amount))})` : ' (valor a definir)')).join(', ') : 'Metas: nenhuma por enquanto',
      'Dívidas: ' + (a.has_debts === 'yes' ? 'sim' : 'não'), 'Investimentos: ' + (a.has_investments === 'yes' ? 'sim' : 'não'), 'Reserva de emergência: ' + (a.has_reserve === 'yes' ? (a.reserve_amount ? money(parseMoney(a.reserve_amount)) : 'sim, valor a informar') : 'ainda não')].filter(Boolean);
    const err = h('div', { class: 'alert error', role: 'alert', hidden: true }); let btn;
    fill(box, h('div', { class: 'wz-progress' }, h('b', {}, 'Revisão'), h('div', { class: 'meter', 'aria-hidden': 'true' }, h('span', { style: 'width:100%' }))),
      h('section', { class: 'wz-card' }, h('h1', { tabindex: '-1' }, 'Tudo certo? Vamos montar sua configuração inicial'), h('ul', { class: 'review' }, lines.map(l => h('li', {}, l))), h('p', { class: 'hint' }, 'Tudo pode ser editado depois. Os limites do orçamento são apenas sugestões.'), err,
        h('div', { class: 'wz-nav' }, h('button', { class: 'btn ghost', type: 'button', onclick: () => { i = STEPS.length - 1; show(); } }, 'Voltar'), btn = h('button', { class: 'btn', type: 'button', onclick: async () => {
          btn.disabled = true; try { const g = goals.map(([name, v]) => ({ name, amount: v.amount ? parseMoney(v.amount) : '', deadline: v.deadline || null }));
            const d = await api('POST', '/onboarding', { name: a.name, partner_name: a.partner_name, partner_email: a.partner_email, income: income || '', income_day: a.income_day || '', expenses: a.expenses, goals: g, has_debts: a.has_debts === 'yes', has_investments: a.has_investments === 'yes', has_reserve: a.has_reserve === 'yes', reserve_amount: a.reserve_amount ? parseMoney(a.reserve_amount) : 0 });
            await loadSession(); done(d); } catch (e) { err.textContent = e.message; err.hidden = false; btn.disabled = false; } } }, 'Criar minha configuração'))));
    box.querySelector('h1').focus();
  }

  function done(d) {
    const s = d.summary, items = [s.recurring ? 'Salário cadastrado como receita recorrente' : null, s.budgets ? `${s.budgets} limites sugeridos no Orçamento` : null, s.goals ? `${s.goals} ${s.goals === 1 ? 'meta criada' : 'metas criadas'}` : null, s.reserve ? 'Acompanhamento da reserva de emergência configurado' : null,
      s.invite === 'sent' ? 'Convite enviado para ' + a.partner_name : (s.invite ? 'Convite não enviado: ' + s.invite : null)].filter(Boolean);
    fill(box, h('section', { class: 'wz-card' }, h('h1', { tabindex: '-1' }, 'Pronto, ' + a.name.split(' ')[0] + '!'), items.length ? h('ul', { class: 'review' }, items.map(x => h('li', {}, x))) : h('p', {}, 'Sua conta está pronta para começar.'),
      h('h2', {}, 'Próximos passos'), h('ul', { class: 'checklist' }, d.status.steps.map(x => h('li', { class: x.done ? 'done' : '' }, h('span', { class: 'tick', 'aria-hidden': 'true' }, x.done ? '✓' : ''), h('a', { href: '#/' + x.route }, x.title)))),
      h('div', { class: 'wz-nav' }, h('span'), h('a', { class: 'btn', href: '#/inicio' }, 'Ir para o painel'))));
    box.querySelector('h1').focus();
  }
  show();
}
