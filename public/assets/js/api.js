let csrf = '';
export const state = { user: null };

async function raw(method, path, body) {
  const fd = typeof FormData !== 'undefined' && body instanceof FormData;
  const res = await fetch('api' + path, {
    method, credentials: 'same-origin',
    headers: fd ? { 'X-CSRF-Token': csrf } : { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
    body: body === undefined ? undefined : (fd ? body : JSON.stringify(body)),
  });
  let data = {}; try { data = await res.json(); } catch (e) { /* resposta sem corpo */ }
  return { res, data };
}

export async function api(method, path, body) {
  let { res, data } = await raw(method, path, body);
  if (data.kind === 'csrf') { await loadSession(); ({ res, data } = await raw(method, path, body)); }   // token renovado
  if (data.csrf) csrf = data.csrf;
  if (!res.ok) { const e = new Error(data.error || 'Algo deu errado.'); e.status = res.status; e.fields = Array.isArray(data.fields) ? {} : (data.fields || {}); throw e; }
  return data;
}

export async function loadSession() {
  const { data } = await raw('GET', '/auth/session');
  csrf = data.csrf; state.user = data.user; return data.user;
}

/** Envia um arquivo (campo "file") para um endpoint de upload. */
export function upload(path, file) { const fd = new FormData(); fd.append('file', file); return api('POST', path, fd); }
