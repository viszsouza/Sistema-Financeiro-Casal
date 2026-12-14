/* Gráficos em SVG puro: sem biblioteca, sem CDN, sem build. Valores em centavos. */
const NS = 'http://www.w3.org/2000/svg';
const sv = (tag, attrs = {}, ...kids) => {
  const e = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
  kids.flat().forEach(c => c != null && e.append(c.nodeType ? c : document.createTextNode(String(c))));
  return e;
};
import { money } from './ui.js';
const compact = new Intl.NumberFormat('pt-BR', { notation: 'compact', maximumFractionDigits: 1 });
const full = money, short = (c) => compact.format(c / 100);
const MES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
export const monthShort = (ym) => MES[+ym.slice(5, 7) - 1] + (ym.slice(2, 4) !== String(new Date().getFullYear()).slice(2) ? '/' + ym.slice(2, 4) : '');
export const PALETTE = ['#0F7B6C', '#E3A72F', '#6B4FBB', '#C2410C', '#2F6FB5', '#B83280', '#5B6B8C', '#7A8B3A'];

function niceMax(v) { if (v <= 0) return 100; const p = Math.pow(10, Math.floor(Math.log10(v))), n = v / p; return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p; }
function wrap(svgEl, label, labels, series) {
  const d = document.createElement('div'); d.className = 'chart'; d.append(svgEl);
  const det = document.createElement('details'); det.className = 'chart-data';
  const sm = document.createElement('summary'); sm.textContent = 'Ver dados em tabela'; det.append(sm);
  const t = document.createElement('table'); const head = t.createTHead().insertRow();
  ['Período', ...series.map(x => x.name)].forEach(x => { const th = document.createElement('th'); th.textContent = x; head.append(th); });
  const tb = t.createTBody(); labels.forEach((l, i) => { const r = tb.insertRow(); r.insertCell().textContent = l; series.forEach(x => { r.insertCell().textContent = full(x.values[i]); }); });
  det.append(t); d.append(det); return d;
}

/** Barras agrupadas (ex.: receitas x despesas por mês). */
export function groupedBars({ labels, series, label }) {
  const W = 640, H = 240, L = 54, R = 8, T = 12, B = 28, iw = W - L - R, ih = H - T - B;
  const max = niceMax(Math.max(0, ...series.flatMap(s => s.values))), g = iw / labels.length, bw = Math.min(26, (g * 0.7) / series.length);
  const svg = sv('svg', { viewBox: `0 0 ${W} ${H}`, class: 'svg-chart', role: 'img', 'aria-label': label });
  for (let i = 0; i <= 4; i++) { const y = T + ih - (ih * i) / 4; svg.append(sv('line', { x1: L, x2: W - R, y1: y, y2: y, class: 'grid' }), sv('text', { x: L - 6, y: y + 4, class: 'axis', 'text-anchor': 'end' }, short((max * i) / 4))); }
  labels.forEach((lb, i) => {
    const cx = L + g * i + g / 2; svg.append(sv('text', { x: cx, y: H - 8, class: 'axis', 'text-anchor': 'middle' }, lb));
    series.forEach((s, k) => { const v = s.values[i], h = (v / max) * ih, x = cx - (bw * series.length) / 2 + bw * k;
      svg.append(sv('rect', { x, y: T + ih - h, width: bw - 2, height: Math.max(h, 0), rx: 3, fill: s.color }, sv('title', {}, `${lb} · ${s.name}: ${full(v)}`))); });
  });
  return wrap(svg, label, labels, series);
}

/** Linhas (evolução do saldo / dos aportes). */
export function lineChart({ labels, series, label }) {
  const W = 640, H = 240, L = 54, R = 14, T = 12, B = 28, iw = W - L - R, ih = H - T - B;
  const all = series.flatMap(s => s.values); let lo = Math.min(0, ...all), hi = Math.max(...all, 1); if (hi === lo) hi = lo + 100;
  const top = niceMax(hi - Math.min(lo, 0)) + Math.min(lo, 0), span = top - lo || 1;
  const X = (i) => L + (labels.length === 1 ? iw / 2 : (iw * i) / (labels.length - 1)), Y = (v) => T + ih - ((v - lo) / span) * ih;
  const svg = sv('svg', { viewBox: `0 0 ${W} ${H}`, class: 'svg-chart', role: 'img', 'aria-label': label });
  for (let i = 0; i <= 4; i++) { const v = lo + (span * i) / 4, y = Y(v); svg.append(sv('line', { x1: L, x2: W - R, y1: y, y2: y, class: 'grid' }), sv('text', { x: L - 6, y: y + 4, class: 'axis', 'text-anchor': 'end' }, short(v))); }
  labels.forEach((lb, i) => svg.append(sv('text', { x: X(i), y: H - 8, class: 'axis', 'text-anchor': 'middle' }, lb)));
  series.forEach(s => {
    const pts = s.values.map((v, i) => `${X(i)},${Y(v)}`).join(' ');
    svg.append(sv('polygon', { points: `${X(0)},${Y(Math.max(lo, 0))} ${pts} ${X(s.values.length - 1)},${Y(Math.max(lo, 0))}`, fill: s.color, opacity: '.12' }), sv('polyline', { points: pts, fill: 'none', stroke: s.color, 'stroke-width': 3, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
    s.values.forEach((v, i) => svg.append(sv('circle', { cx: X(i), cy: Y(v), r: 4, fill: s.color, stroke: 'var(--paper)', 'stroke-width': 2 }, sv('title', {}, `${labels[i]} · ${s.name}: ${full(v)}`))));
  });
  return wrap(svg, label, labels, series);
}

/** Rosca + legenda (ex.: despesas por categoria). */
export function donut({ items, label, centerTop, centerBottom }) {
  const total = items.reduce((a, b) => a + b.value, 0) || 1; let acc = 0;
  const svg = sv('svg', { viewBox: '0 0 42 42', class: 'svg-donut', role: 'img', 'aria-label': label }, sv('circle', { cx: 21, cy: 21, r: 15.9155, fill: 'none', stroke: 'var(--mist)', 'stroke-width': 6 }));
  items.forEach(it => { const p = (it.value / total) * 100; svg.append(sv('circle', { cx: 21, cy: 21, r: 15.9155, fill: 'none', stroke: it.color, 'stroke-width': 6, 'stroke-dasharray': `${p} ${100 - p}`, 'stroke-dashoffset': 25 - acc }, sv('title', {}, `${it.label}: ${full(it.value)} (${p.toFixed(1).replace('.', ',')}%)`))); acc += p; });
  svg.append(sv('text', { x: 21, y: 20.5, class: 'donut-t', 'text-anchor': 'middle' }, centerTop || ''), sv('text', { x: 21, y: 25.5, class: 'donut-s', 'text-anchor': 'middle' }, centerBottom || ''));
  const ul = document.createElement('ul'); ul.className = 'legend-list';
  items.forEach(it => { const li = document.createElement('li'); const i = document.createElement('i'); i.className = 'dot'; i.style.background = it.color;
    const n = document.createElement('span'); n.textContent = it.label; const v = document.createElement('b'); v.textContent = full(it.value);
    const p = document.createElement('small'); p.textContent = ((it.value / total) * 100).toFixed(1).replace('.', ',') + '%'; li.append(i, n, v, p); ul.append(li); });
  const d = document.createElement('div'); d.className = 'donut-wrap'; d.append(svg, ul); return d;
}

/** Barras horizontais em HTML (acessíveis por padrão). items: [{label,value,color,sub}] */
export function hbars(items, max) {
  const m = max || Math.max(1, ...items.map(i => i.value)), ul = document.createElement('ul'); ul.className = 'hbars';
  items.forEach(it => { const li = document.createElement('li'); const top = document.createElement('div'); top.className = 'hb-top';
    const n = document.createElement('span'); n.textContent = it.label; const v = document.createElement('b'); v.textContent = it.text ?? full(it.value); top.append(n, v);
    const bar = document.createElement('div'); bar.className = 'hb-bar'; const f = document.createElement('span'); f.style.width = Math.max(0, Math.min(100, (it.value / m) * 100)) + '%'; f.style.background = it.color || 'var(--a)'; bar.append(f);
    li.append(top, bar); if (it.sub) { const s = document.createElement('small'); s.textContent = it.sub; li.append(s); } ul.append(li); });
  return ul;
}
