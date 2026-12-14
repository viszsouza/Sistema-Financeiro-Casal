import { api } from '../api.js';
import { h, emptyState, put } from '../ui.js';

export const TONE = { attention: ['Atenção', 'late'], positive: ['Positivo', 'good'], info: ['Informativo', ''] };
export const insightItem = (i) => h('li', { class: 'insight ' + i.tone }, h('span', { class: 'badge ' + TONE[i.tone][1] }, TONE[i.tone][0]), h('span', { class: 'ins-t' }, i.text), h('a', { href: '#/' + (i.route === 'dashboard' ? 'inicio' : i.route) }, 'Ver'));

export async function insightsView(root) {
  const d = await api('GET', '/insights');
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Insights financeiros')), h('p', { class: 'hint' }, d.disclaimer),
    d.insights.length ? h('ul', { class: 'insights' }, d.insights.map(insightItem)) : emptyState('Ainda não há dados suficientes para gerar insights. Registre alguns lançamentos e volte aqui.'));
}
