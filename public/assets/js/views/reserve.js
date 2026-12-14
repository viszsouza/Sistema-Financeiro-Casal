import { api } from '../api.js';
import { h, field, form, toast, money, cents, inputMoney, put, fill } from '../ui.js';

const LEVEL = { critical: ['Crítica', 'low'], low: ['Baixa', 'mid'], good: ['Boa', 'good'], great: ['Excelente', 'good'] };

export async function reserveView(root) {
  const box = h('div', { class: 'dash' }); put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Reserva de emergência')), box);
  async function load() { paint(await api('GET', '/emergency-fund')); }
  function paint(d) {
    const [lt, lc] = d.level ? LEVEL[d.level] : ['—', 'none'];
    fill(box,
      h('section', { class: 'panel' }, h('h2', {}, 'Quanto tempo a reserva sustenta'),
        d.months == null ? h('p', { class: 'empty' }, 'Informe o valor da reserva e, se quiser, o custo mensal do casal para calcular.') : h('div', { class: 'health' },
          h('div', { class: 'ring ' + lc, style: '--p:' + d.progress, role: 'img', 'aria-label': d.months + ' meses de despesas, ' + Math.round(d.progress) + '% da meta' }, h('div', {}, h('b', {}, String(d.months).replace('.', ',')), h('small', {}, 'meses'))),
          h('div', {}, h('p', {}, 'A reserva atual de ', h('b', {}, money(d.reserve_amount)), ' equivale a ', h('b', {}, String(d.months).replace('.', ',') + ' meses'), ' de despesas (', money(d.monthly_cost), ' por mês).'),
            h('p', {}, 'Situação: ', h('span', { class: 'badge' }, lt)), d.missing > 0 ? h('p', { class: 'hint' }, 'Para chegar a ' + d.target_months + ' meses faltam ' + money(d.missing) + '.') : h('p', { class: 'ok-msg' }, 'Meta de ' + d.target_months + ' meses atingida.')))),
      h('section', { class: 'panel' }, h('h2', {}, 'Configurar'),
        form([field('reserve_amount', 'Valor atual da reserva', 'text', { inputmode: 'decimal', value: d.configured ? inputMoney(d.reserve_amount) : '', placeholder: '0,00' }),
          field('monthly_cost', 'Custo mensal do casal', 'text', { inputmode: 'decimal', required: false, value: d.monthly_cost_manual ? inputMoney(d.monthly_cost_manual) : '', placeholder: d.monthly_cost_auto ? 'Automático: ' + inputMoney(d.monthly_cost_auto) : '0,00',
            hint: d.monthly_cost_auto ? 'Se vazio, usamos a média das despesas dos últimos 3 meses (' + money(d.monthly_cost_auto) + ').' : 'Se vazio, usamos a média das suas despesas quando houver histórico.' }),
          field('target_months', 'Meta de meses', 'number', { value: d.target_months, hint: 'Costuma-se mirar entre 3 e 12 meses, conforme a estabilidade da renda.' })],
          async (v) => { paint(await api('PUT', '/emergency-fund', { reserve_amount: cents(v.reserve_amount, 'reserve_amount', 'Valor da reserva'), monthly_cost: cents(v.monthly_cost, 'monthly_cost', 'Custo mensal', true), target_months: +v.target_months })); toast('Reserva atualizada.'); }, 'Salvar')));
  }
  load();
}
