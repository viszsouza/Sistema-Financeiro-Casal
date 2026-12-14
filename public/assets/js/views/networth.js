import { api } from '../api.js';
import { h, field, form, modal, toast, money, cents, inputMoney, put, fill } from '../ui.js';
import { lineChart, monthShort } from '../charts.js';
import { refreshView } from '../app.js';

function openOther(items) {
  let m; const list = h('div', { class: 'split-rows' });
  const row = (it = { name: '', value: '' }) => { const r = h('div', { class: 'row other-row' }, h('input', { name: 'n', value: it.name, placeholder: 'Ex.: Carro', 'aria-label': 'Nome do ativo' }), h('input', { name: 'v', inputmode: 'decimal', value: it.value === '' ? '' : inputMoney(it.value), placeholder: '0,00', 'aria-label': 'Valor' }),
    h('button', { class: 'btn ghost small', type: 'button', 'aria-label': 'Remover', onclick: () => r.remove() }, '✕')); return r; };
  (items.length ? items : [undefined]).forEach(it => list.append(row(it)));
  const f = form([h('p', { class: 'hint' }, 'Bens que entram no patrimônio, como imóvel, veículo ou participações. Atualize o valor de tempos em tempos.'), list, h('button', { class: 'btn ghost small', type: 'button', onclick: () => list.append(row()) }, '+ Adicionar item')],
    async () => { const out = [...list.querySelectorAll('.other-row')].map(r => ({ name: r.querySelector('[name=n]').value.trim(), value: r.querySelector('[name=v]').value })).filter(x => x.name || x.value);
      await api('PUT', '/net-worth/other-assets', { items: out.map(x => ({ name: x.name, value: cents(x.value || '0', 'items', 'Valor de "' + x.name + '"') })) }); m.close(); toast('Outros ativos salvos.'); refreshView(); }, 'Salvar');
  m = modal('Outros ativos', f);
}

export async function networthView(root) {
  const d = await api('GET', '/net-worth');
  const col = (title, rows, total, cls) => h('section', { class: 'panel' }, h('h2', {}, title), h('ul', { class: 'mini' }, rows.map(r => h('li', {}, h('span', {}, r.label), h('b', { class: r.value < 0 ? 'neg' : '' }, money(r.value))))), h('div', { class: 'total-row' }, h('span', {}, 'Total'), h('b', { class: cls }, money(total))));
  put(root, h('div', { class: 'page-head' }, h('h1', {}, 'Patrimônio'), h('button', { class: 'btn small ghost', type: 'button', onclick: () => openOther(d.other_assets) }, 'Editar outros ativos')),
    h('section', { class: 'panel hero' }, h('span', {}, 'Patrimônio líquido estimado'), h('b', { class: 'big ' + (d.net_worth < 0 ? 'neg' : '') }, money(d.net_worth)), h('small', { class: 'hint' }, 'Ativos ' + money(d.total_assets) + ' − passivos ' + money(d.total_liabilities))),
    h('div', { class: 'dash' }, col('Ativos', d.assets, d.total_assets, 'pos'), col('Passivos', d.liabilities, d.total_liabilities, 'neg'),
      h('section', { class: 'panel', style: 'grid-column:1/-1' }, h('h2', {}, 'Evolução ao longo do tempo'),
        d.history.length >= 2 ? lineChart({ labels: d.history.map(x => monthShort(x.month)), series: [{ name: 'Patrimônio líquido', color: '#0F7B6C', values: d.history.map(x => x.net) }], label: 'Patrimônio líquido por mês' })
          : h('p', { class: 'empty' }, 'A evolução se forma conforme você usa o sistema: guardamos uma foto do patrimônio por dia. Volte nos próximos dias e meses para ver a linha.'))));
}
