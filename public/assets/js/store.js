import { api } from './api.js';
/** Dados de apoio usados em vários formulários (pessoas, categorias, contas). */
export const refs = { members: [], categories: [], banks: [], cards: [], totalBalance: 0, loaded: false };
export async function loadRefs(force = false) {
  if (refs.loaded && !force) return refs;
  const [m, c, b, k] = await Promise.all([api('GET', '/members'), api('GET', '/categories'), api('GET', '/bank-accounts'), api('GET', '/cards')]);
  Object.assign(refs, { members: m.members, categories: c.categories, banks: b.bank_accounts, cards: k.cards, totalBalance: b.total_balance, loaded: true });
  return refs;
}
export const invalidate = () => { refs.loaded = false; };
export const memberName = (id) => (refs.members.find(m => m.id === id) || {}).name || '—';
