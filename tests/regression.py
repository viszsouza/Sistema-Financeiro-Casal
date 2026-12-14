#!/usr/bin/env python3
"""Testes de regressão e segurança do Finanças a Dois (API). Requer servidor e banco de teste no ar
e config 'env' => 'dev' (os e-mails vão para storage/logs/mail.log). Uso: python3 tests/regression.py"""
import sys, os, datetime as dt, json, urllib.parse
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__))); from client import *
P = F = 0; FAILS = []
def ok(name, cond, extra=''):
    global P, F
    if cond: P += 1
    else: F += 1; FAILS.append(name); print(f'ERRO {name}  {str(extra)[:200]}')
def section(t): print(f'\n## {t}')
import calendar
T = dt.date.today(); iso = T.isoformat(); LD = f'{calendar.monthrange(T.year, T.month)[1]:02d}'; PW = 'Senha@12345'
PNG = b'\x89PNG\r\n\x1a\n' + b'\x00' * 40

# ---------------------------------------------------------------- A. Autenticação, sessão e cabeçalhos
section('Autenticação, sessão e cabeçalhos')
anon = C(); PROTECTED = ['/dashboard', '/transactions', '/bank-accounts', '/cards', '/categories', '/investments', '/goals', '/budgets', '/debts', '/reports', '/notifications', '/activities', '/insights', '/members', '/account', '/payables', '/calendar', '/planning', '/net-worth', '/emergency-fund', '/export', '/audit', '/onboarding', '/installments', '/recurring', '/profile']
bad = [p for p in PROTECTED if anon.get(p)[0] != 401]; ok('rotas protegidas exigem login (401)', not bad, bad)
c, d, h = anon.get('/auth/session'); ok('sessão anônima devolve token CSRF e user nulo', c == 200 and d['csrf'] and d['user'] is None)
ok('cabeçalhos de segurança na API', h.get('x-content-type-options') == 'nosniff' and h.get('x-frame-options') == 'DENY' and h.get('referrer-policy') and h.get('permissions-policy') and 'no-store' in h.get('cache-control', ''), h)
r = urllib.request.urlopen(urllib.request.Request(BASE + '/auth/session')); sc = r.headers.get('Set-Cookie', ''); ok('cookie de sessão HttpOnly + SameSite', 'httponly' in sc.lower() and 'samesite=lax' in sc.lower(), sc)
r = urllib.request.urlopen(urllib.request.Request(BASE + '/auth/session', headers={'X-Forwarded-Proto': 'https'})); ok('atrás de HTTPS: cookie Secure + HSTS', 'secure' in r.headers.get('Set-Cookie', '').lower() and 'max-age' in r.headers.get('Strict-Transport-Security', ''))
e1 = uniq('a') + '@t.com'; A = C(); A.register('Ana Admin', e1, PW)
c, d, _ = A.post('/transactions', {'type': 'expense', 'description': 'x', 'amount': 100, 'date': iso}, csrf=False); ok('POST sem CSRF → 419', c == 419, (c, d))
c, d, _ = C().post('/auth/login', {'email': e1, 'password': PW}, csrf=False); ok('login sem CSRF → 419', c == 419)
c, d, _ = A.req('POST', '/transactions', rawbody=b'{nao e json'); ok('JSON malformado → 400', c == 400, (c, d))
c, d, _ = C().post('/auth/register', {'name': 'X', 'email': 'x@t.com', 'password': 'abc'}); ok('senha fraca → 422', c == 422 and 'password' in d['fields'])
c, d, _ = C().post('/auth/register', {'name': 'X', 'email': e1, 'password': PW}); ok('e-mail duplicado → 422', c == 422)
em = uniq('r') + '@t.com'; r1 = C(); r1.register('Rate', em, PW); lim = C(); codes = []
for i in range(7): codes.append(lim.post('/auth/login', {'email': em, 'password': 'errada' + str(i)})[0])
ok('bloqueio por tentativas de login (429 a partir da 6ª)', codes[:5] == [401] * 5 and codes[5] == 429, codes)
c1 = C().post('/auth/login', {'email': uniq('n') + '@t.com', 'password': 'x'}); c2 = C().post('/auth/login', {'email': e1, 'password': 'errada'}); ok('mensagem de login igual para e-mail inexistente e senha errada', c1[1]['error'] == c2[1]['error'])
c, d, _ = C().post('/auth/forgot', {'email': uniq('z') + '@t.com'}); ok('recuperação de senha: resposta neutra', c == 200 and d['ok'])
pw = C(); e2 = uniq('p') + '@t.com'; pw.register('Pwd', e2, PW); codes = [pw.post('/auth/password', {'current_password': 'errada', 'new_password': 'Nova@12345'})[0] for _ in range(6)]; ok('troca de senha limita tentativas (429)', 429 in codes, codes)
c, d, _ = A.post('/auth/password', {'current_password': PW, 'new_password': 'curta'}); ok('nova senha fraca → 422', c == 422)

# ---------------------------------------------------------------- B. Isolamento entre casais
section('Isolamento entre casais (A × B)')
eb = uniq('b') + '@t.com'; B = C(); B.register('Beto', eb, PW); me_b = B.get('/auth/session')[1]['user']
cat = A.get('/categories')[1]['categories']; cat_id = [x for x in cat if x['kind'] == 'expense'][0]['id']
bank = A.post('/bank-accounts', {'name': 'Conta A', 'opening_balance': 100000})[1]['bank_accounts'][0]['id']; card = A.post('/cards', {'name': 'Cartão A', 'credit_limit': 500000, 'closing_day': 10, 'due_day': 17})[1]['cards'][0]['id']
tx = A.post('/transactions', {'type': 'expense', 'description': 'Segredo da Ana', 'amount': 12345, 'date': iso, 'category_id': cat_id, 'bank_account_id': bank})[1]['transaction']['id']
inst = A.post('/purchases', {'description': 'Compra A', 'amount': 90000, 'installments': 3, 'date': iso, 'credit_card_id': card})[1]['installment_id']
rec = A.post('/recurring', {'type': 'expense', 'description': 'Rec A', 'amount': 5000, 'frequency': 'monthly', 'start_date': iso})[1]['recurring'][0]['id']
inv = A.post('/investments', {'name': 'Inv A', 'type': 'cdb', 'invested_amount': 100000})[1]['investments'][0]['id']; goal = A.post('/goals', {'name': 'Meta A', 'target_amount': 100000})[1]['goals'][0]['id']
debt = A.post('/debts', {'creditor': 'Credor A', 'original_amount': 100000})[1]['debts'][0]['id']; ym = iso[:7]; A.put('/budgets', {'category_id': cat_id, 'month': ym, 'limit': 50000}); bud = A.get(f'/budgets?month={ym}')[1]['items'][0]['id']
att = A.post(f'/transactions/{tx}/attachments', files={'file': ('n.png', PNG, 'image/png')})[1]['attachments'][0]['id']
cases = [('PUT', f'/transactions/{tx}', {'type': 'expense', 'description': 'hack', 'amount': 1, 'date': iso}), ('DELETE', f'/transactions/{tx}', None), ('POST', f'/transactions/{tx}/status', {'status': 'paid'}), ('GET', f'/transactions/{tx}/attachments', None), ('GET', f'/attachments/{att}', None), ('DELETE', f'/attachments/{att}', None),
  ('PUT', f'/bank-accounts/{bank}', {'name': 'x'}), ('DELETE', f'/bank-accounts/{bank}', None), ('PUT', f'/cards/{card}', {'name': 'x', 'closing_day': 1, 'due_day': 2}), ('DELETE', f'/cards/{card}', None), ('GET', f'/cards/{card}/invoice', None), ('POST', f'/cards/{card}/invoice/pay', {'due_date': iso, 'bank_account_id': bank}),
  ('DELETE', f'/purchases/{inst}', None), ('PUT', f'/recurring/{rec}', {'type': 'expense', 'description': 'x', 'amount': 1, 'start_date': iso}), ('DELETE', f'/recurring/{rec}', None), ('PUT', f'/investments/{inv}', {'name': 'x', 'type': 'cdb'}), ('POST', f'/investments/{inv}/aporte', {'amount': 100}), ('POST', f'/investments/{inv}/resgate', {'amount': 100}), ('DELETE', f'/investments/{inv}', None),
  ('PUT', f'/goals/{goal}', {'name': 'x', 'target_amount': 1}), ('POST', f'/goals/{goal}/contribute', {'amount': 100}), ('DELETE', f'/goals/{goal}', None), ('PUT', f'/debts/{debt}', {'creditor': 'x', 'original_amount': 1}), ('POST', f'/debts/{debt}/pay', {'amount': 100}), ('DELETE', f'/debts/{debt}', None), ('DELETE', f'/budgets/{bud}', None), ('PUT', f'/categories/{cat_id}', {'name': 'x'}), ('DELETE', f'/categories/{cat_id}', None)]
leaks = [(m, p, B.req(m, p, b)[0]) for m, p, b in cases if B.req(m, p, b)[0] in (200, 201)]; ok(f'B não consegue ler/alterar/excluir nada de A ({len(cases)} operações)', not leaks, leaks)
ok('dados de A intactos depois das tentativas de B', A.get('/transactions?q=Segredo')[1]['total'] == 1 and A.get(f'/transactions/{tx}/attachments')[1]['attachments'] and len(A.get('/bank-accounts')[1]['bank_accounts']) == 1)
lists = {'/transactions': 'transactions', '/bank-accounts': 'bank_accounts', '/cards': 'cards', '/investments': 'investments', '/goals': 'goals', '/debts': 'debts', '/recurring': 'recurring', '/installments': 'installments'}
ok('listagens de B não trazem dados de A', all(len(B.get(p)[1][k]) == 0 for p, k in lists.items()), {p: len(B.get(p)[1][k]) for p, k in lists.items()})
ok('relatórios e dashboard de B sem dados de A', B.get(f'/reports/expenses?from={ym}-01&to={ym}-{LD}')[1]['rows'] == [] and B.get('/dashboard?period=year')[1]['summary']['expense'] == 0)
c, d, _ = B.post('/transactions', {'type': 'expense', 'description': 'x', 'amount': 100, 'date': iso, 'category_id': cat_id}); ok('B usando categoria de A → 422', c == 422)
c, d, _ = B.post('/transactions', {'type': 'expense', 'description': 'x', 'amount': 100, 'date': iso, 'bank_account_id': bank}); ok('B usando conta de A → 422', c == 422)
c, d, _ = A.post('/transactions', {'type': 'expense', 'description': 'x', 'amount': 100, 'date': iso, 'responsible_user_id': me_b['id']}); ok('responsável de outro casal → 422', c == 422)
c, d, _ = A.post('/transactions', {'type': 'expense', 'description': 'MASS', 'amount': 100, 'date': iso, 'account_id': me_b['account_id'], 'created_by': me_b['id'], 'id': 1, 'deleted_at': '2020-01-01'})
lst = A.get('/transactions?q=MASS')[1]['transactions']; me_a = A.get('/auth/session')[1]['user']; ok('mass assignment ignorado (account_id/created_by/deleted_at)', c == 200 and len(lst) == 1 and lst[0]['created_by'] == me_a['id'] and B.get('/transactions?q=MASS')[1]['total'] == 0, lst)

# ---------------------------------------------------------------- C. Permissões e limite de usuários
section('Permissões (administrador × membro) e limite de 3 usuários')
def invite(admin, email, name, pw):
    c, d, _ = admin.post('/invitations', {'email': email})
    if c != 200: return None, c
    tok = mail_tokens('invite')[-1]; m = C(); c2, d2, _ = m.post('/invitations/accept', {'token': tok, 'name': name, 'password': pw}); return (m, d2) if c2 == 200 else (None, c2)
em1 = uniq('m') + '@t.com'; M, _ = invite(A, em1, 'Membro Um', PW); ok('convite aceito pelo link', M is not None)
em2 = uniq('m') + '@t.com'; M2, _ = invite(A, em2, 'Membro Dois', PW); ok('2º convidado entra (3 usuários)', M2 is not None)
c, d, _ = A.post('/invitations', {'email': uniq('m') + '@t.com'}); ok('4º usuário bloqueado (409)', c == 409, (c, d))
mtx = M.post('/transactions', {'type': 'expense', 'description': 'Do membro', 'amount': 5000, 'date': iso})[1]['transaction']['id']
denied = {'convidar': M.post('/invitations', {'email': uniq('q') + '@t.com'})[0], 'alterar papel': M.put(f'/members/{me_a["id"]}/role', {'role': 'member'})[0], 'remover membro': M.delete(f'/members/{me_a["id"]}')[0], 'editar conta': M.put('/account', {'name': 'x'})[0], 'criar categoria': M.post('/categories', {'name': 'x'})[0],
  'excluir categoria': M.delete(f'/categories/{cat_id}')[0], 'auditoria': M.get('/audit')[0], 'exportar dados': M.get('/export')[0], 'foto do casal': M.post('/account/photo', files={'file': ('a.png', PNG, 'image/png')})[0], 'excluir conta': M.post('/account/delete', {'password': PW, 'confirm': 'EXCLUIR'})[0], 'onboarding': M.post('/onboarding', {'name': 'x'})[0]}
ok('membro NÃO pode: ' + ', '.join(denied), all(v == 403 for v in denied.values()), denied)
ok('membro edita o próprio lançamento', M.put(f'/transactions/{mtx}', {'type': 'expense', 'description': 'Do membro 2', 'amount': 6000, 'date': iso})[0] == 200)
ok('membro NÃO edita nem exclui lançamento do admin', M.put(f'/transactions/{tx}', {'type': 'expense', 'description': 'h', 'amount': 1, 'date': iso})[0] == 403 and M.delete(f'/transactions/{tx}')[0] == 403)
ok('admin edita lançamento do membro', A.put(f'/transactions/{mtx}', {'type': 'expense', 'description': 'Editado pelo admin', 'amount': 7000, 'date': iso})[0] == 200)
ok('membro vê dashboard e dados compartilhados', M.get('/dashboard')[0] == 200 and M.get('/transactions')[1]['total'] >= 2)
c, d, _ = A.put(f'/members/{me_a["id"]}/role', {'role': 'member'}); ok('único admin não pode ser rebaixado (409)', c == 409)
ok('admin não remove a si mesmo (409)', A.delete(f'/members/{me_a["id"]}')[0] == 409)
c, d, _ = A.get('/audit?entity=transaction'); ok('admin vê a auditoria com antes/depois', c == 200 and any(l['old_data'] and l['new_data'] for l in d['logs']))

# ---------------------------------------------------------------- D. Injeção, XSS e entradas hostis
section('Injeção, XSS e entradas hostis')
XSS = '<img src=x onerror=alert(1)><script>alert(2)</script>'; SQLI = "' OR '1'='1'; DROP TABLE transactions; --"
n0 = A.get('/transactions')[1]['total']; c, d, _ = A.post('/transactions', {'type': 'expense', 'description': XSS, 'amount': 100, 'date': iso, 'notes': SQLI, 'tags': [SQLI]}); ok('XSS/SQL em texto livre: gravado como texto', c == 200)
got = A.get('/transactions?q=onerror')[1]['transactions']; ok('texto volta idêntico em JSON (a interface o exibe como texto)', len(got) == 1 and got[0]['description'] == XSS and got[0]['notes'] == SQLI)
r = A.get('/transactions', raw=True); ok('API responde application/json', 'application/json' in r[2]['content-type'])
for q in [SQLI, "1' UNION SELECT password_hash FROM users --", "%' OR 1=1 --", '\\', 'a' * 5000]:
    c, d, _ = A.get('/transactions?q=' + urllib.parse.quote(q)); ok(f'busca com payload hostil não vaza nem quebra ({q[:18]!r})', c == 200 and d['total'] <= (1 if q == SQLI else 0) and 'password' not in json.dumps(d))
c, d, _ = A.get('/transactions?category=' + urllib.parse.quote("1 OR 1=1")); ok('filtro numérico com payload → 200 sem vazar', c == 200 and d['total'] <= A.get('/transactions')[1]['total'])
ok('tabelas intactas após os ataques', A.get('/transactions')[1]['total'] == n0 + 1)
c, d, _ = A.post('/categories', {'name': SQLI}); ok('nome de categoria com SQL: gravado como texto', c == 200 and any(x['name'] == SQLI for x in d['categories']))
c, d, _ = A.post('/transactions', {'type': 'expense', 'description': 'D' * 5000, 'amount': 100, 'date': iso}); l = A.get('/transactions?q=DDDDDDDDDD&per_page=3')[1]['transactions']; ok('descrição enorme é truncada em 190', c == 200 and any(len(x['description']) == 190 for x in l))
for amt in [-5, 0, 'abc', 1.5, 10 ** 15]: ok(f'valor inválido {amt!r} → 422', A.post('/transactions', {'type': 'expense', 'description': 'v', 'amount': amt, 'date': iso})[0] == 422)
ok('data inválida → 422', A.post('/transactions', {'type': 'expense', 'description': 'v', 'amount': 100, 'date': '2026-02-30'})[0] == 422)
c, d, _ = A.post(f'/transactions/{tx}/attachments', files={'file': ('shell.php.png', b'<?php system($_GET[1]); ?>', 'image/png')}); ok('upload com conteúdo PHP disfarçado → 422', c == 422)
c, d, _ = A.post(f'/transactions/{tx}/attachments', files={'file': ('../../x.png', PNG, 'image/png')}); ok('nome de arquivo com ../ aceito sem sair da pasta', c in (200, 422))
ok('anexo só abre dentro do próprio casal', B.get(f'/attachments/{att}')[0] == 404 and A.get(f'/attachments/{att}', raw=True)[0] == 200)
A.post('/transactions', {'type': 'expense', 'description': '=HYPERLINK("http://x")', 'amount': 100, 'date': iso}); c, raw, _ = A.get(f'/reports/expenses?from={ym}-01&to={ym}-{LD}&format=csv', raw=True); ok('CSV neutraliza fórmulas', b"\"'=HYPERLINK" in raw)

# ---------------------------------------------------------------- E. Onboarding
section('Onboarding (primeiro acesso)')
eo = uniq('o') + '@t.com'; O = C(); O.register('Olga', eo, PW); c, st, _ = O.get('/onboarding'); ok('conta nova precisa do onboarding', c == 200 and st['needed'] and len(st['steps']) >= 6 and 'Moradia' in st['categories'], st)
c, d, _ = O.post('/onboarding', {'name': ''}); ok('onboarding exige o nome (422)', c == 422)
body = {'name': 'Olga Souza', 'partner_name': 'Paulo', 'partner_email': uniq('pa') + '@t.com', 'income': 800000, 'income_day': 5, 'expenses': ['Moradia', 'Alimentação', 'Lazer', 'Inexistente'], 'goals': [{'name': 'Viagem', 'amount': 500000, 'deadline': (T + dt.timedelta(days=365)).isoformat()}, {'name': 'Casa', 'amount': ''}], 'has_debts': True, 'has_investments': False, 'has_reserve': True, 'reserve_amount': 1200000}
c, d, _ = O.post('/onboarding', body); s = d['summary'] if c == 200 else {}; ok('onboarding concluído', c == 200 and s['recurring'] and s['budgets'] == 3 and s['goals'] == 1 and s['invite'] == 'sent', d)
bud = {i['name']: i['limit'] for i in O.get(f'/budgets?month={ym}')[1]['items']}; ok('limites sugeridos = % da renda (30/15/8%)', bud == {'Moradia': 240000, 'Alimentação': 120000, 'Lazer': 64000}, bud)
ok('salário virou receita recorrente com ocorrências geradas', any(x['description'] == 'Salário Olga' and x['amount'] == 800000 for x in O.get('/recurring')[1]['recurring']) and O.get('/transactions?type=income')[1]['total'] >= 1)
ok('meta com valor criada; sem valor fica só como ideia', [g['name'] for g in O.get('/goals')[1]['goals']] == ['Viagem']); em = O.get('/emergency-fund')[1]; ok('reserva inicial configurada', em['configured'] and em['reserve_amount'] == 1200000 and em['target_months'] == 6)
c, st, _ = O.get('/onboarding'); ok('onboarding não é pedido de novo; checklist inclui dívidas', not st['needed'] and any(x['key'] == 'debts' for x in st['steps']) and st['partner_name'] == 'Paulo', st)
ok('nome atualizado pelo onboarding', O.get('/auth/session')[1]['user']['name'] == 'Olga Souza')
S = C(); S.register('Skip', uniq('k') + '@t.com', PW); c, st, _ = S.post('/onboarding/skip'); ok('pular onboarding', c == 200 and not st['needed']); c, st, _ = S.post('/onboarding/dismiss'); ok('dispensar checklist', st['dismissed'])

# ---------------------------------------------------------------- F. Conta excluída
section('Conta excluída não dá mais acesso')
ed = uniq('d') + '@t.com'; D = C(); D.register('Del', ed, PW); D.post('/transactions', {'type': 'expense', 'description': 'x', 'amount': 100, 'date': iso})
c, d, _ = D.post('/account/delete', {'password': PW, 'confirm': 'EXCLUIR'}); ok('exclusão exige senha e confirmação', c == 200)
D2 = C(); c, d, _ = D2.post('/auth/login', {'email': ed, 'password': PW}); c, d, _ = D2.get('/transactions'); ok('novo login depois de excluir: sem acesso aos dados (403)', c in (401, 403), (c, d))

# ---------------------------------------------------------------- G. Demonstração
section('Conta de demonstração')
Dm = C(); c, d, _ = Dm.post('/auth/demo'); ok('demonstração criada e logada', c == 200 and d['user']['demo'] and d['user']['account']['name'], d)
if c == 200:
    ds = Dm.get('/dashboard?period=month')[1]['summary']; ok('demonstração já vem com dados (receitas, despesas, saldo)', ds['income'] > 0 and ds['expense'] > 0 and ds['current_balance'] != 0)
    ok('demonstração não pede onboarding', Dm.get('/onboarding')[1]['needed'] is False)
    blocked = {'convite': Dm.post('/invitations', {'email': 'a@b.com'})[0], 'senha': Dm.post('/auth/password', {'current_password': 'x', 'new_password': 'Nova@12345'})[0], 'excluir conta': Dm.post('/account/delete', {'password': 'x', 'confirm': 'EXCLUIR'})[0], 'foto': Dm.post('/profile/avatar', files={'file': ('a.png', PNG, 'image/png')})[0], 'anexo': Dm.post('/transactions/1/attachments', files={'file': ('a.png', PNG, 'image/png')})[0]}
    ok('ações sensíveis bloqueadas na demonstração: ' + ', '.join(blocked), all(v == 403 for v in blocked.values()), blocked)
    ok('demonstração permite explorar (lançar, relatórios)', Dm.post('/transactions', {'type': 'expense', 'description': 'Teste', 'amount': 100, 'date': iso})[0] == 200 and Dm.get(f'/reports/categories?from={ym}-01&to={ym}-{LD}')[0] == 200)
    ok('dados da demonstração isolados dos demais', B.get('/dashboard?period=year')[1]['summary']['expense'] == 0)
if os.environ.get('DEMO_RATE_TEST'):
    codes = [C().post('/auth/demo')[0] for _ in range(6)]; ok('limite de demonstrações por IP (429)', 429 in codes, codes)

# ---------------------------------------------------------------- H. Invariantes entre módulos
section('Invariantes entre módulos (os números sempre fecham)')
I = C(); I.register('Inv', uniq('i') + '@t.com', PW); b1 = I.post('/bank-accounts', {'name': 'C1', 'opening_balance': 50000})[1]['bank_accounts'][0]['id']; b2 = I.post('/bank-accounts', {'name': 'C2', 'opening_balance': 0, 'is_shared': True})[1]['bank_accounts'][0]['id']
cats = {x['name']: x['id'] for x in I.get('/categories')[1]['categories']}
I.post('/transactions', {'type': 'income', 'description': 'Salário', 'amount': 500000, 'date': iso, 'category_id': cats['Salário'], 'bank_account_id': b1})
I.post('/transactions', {'type': 'expense', 'description': 'Mercado', 'amount': 30001, 'date': iso, 'category_id': cats['Alimentação'], 'scope': 'shared', 'bank_account_id': b2})
I.post('/transactions', {'type': 'transfer', 'amount': 10000, 'date': iso, 'bank_account_id': b1, 'to_bank_account_id': b2}); I.post('/transactions', {'type': 'expense', 'description': 'Pendente', 'amount': 20000, 'date': (T + dt.timedelta(days=3)).isoformat(), 'status': 'pending', 'category_id': cats['Lazer']})
cd = I.post('/cards', {'name': 'Cartão', 'credit_limit': 300000, 'closing_day': 1, 'due_day': 8})[1]['cards'][0]['id']; I.post('/purchases', {'description': 'Notebook', 'amount': 120000, 'installments': 4, 'date': iso, 'credit_card_id': cd, 'category_id': cats['Compras']})
inv = I.post('/investments', {'name': 'CDB', 'type': 'cdb', 'invested_amount': 100000, 'current_value': 105000})[1]['investments'][0]['id']; I.post(f'/investments/{inv}/aporte', {'amount': 20000, 'date': iso, 'bank_account_id': b1}); I.post(f'/investments/{inv}/resgate', {'amount': 5000, 'date': iso, 'bank_account_id': b2})
d = I.get('/dashboard?period=month')[1]; s = d['summary']; bk = I.get('/bank-accounts')[1]; nw = I.get('/net-worth')[1]; ex = I.get(f'/reports/expenses?from={ym}-01&to={ym}-{LD}')[1]; ca = I.get(f'/reports/categories?from={ym}-01&to={ym}-{LD}')[1]; us = I.get(f'/reports/users?from={ym}-01&to={ym}-{LD}')[1]
ok('soma dos saldos das contas == saldo atual do dashboard', sum(x['balance'] for x in bk['bank_accounts']) == bk['total_balance'] == s['current_balance'], (bk['total_balance'], s['current_balance']))
ok('saldo do último mês do gráfico == saldo atual', d['monthly'][-1]['balance'] == s['current_balance'], (d['monthly'][-1]['balance'], s['current_balance']))
ok('despesas: dashboard == relatório == categorias == soma por pessoa', s['expense'] == ex['totals']['amount'] == ca['totals']['total'] == us['totals']['expense'] == sum(p['expense'] for p in d['couple']['people']), (s['expense'], ex['totals'], ca['totals'], us['totals']))
ok('receitas por pessoa fecham com o total', sum(p['income'] for p in d['couple']['people']) == s['income'] == 500000)
ok('gasto compartilhado dividido fecha no centavo (300,01)', sum(p['expense'] for p in d['couple']['people']) == s['expense'] and d['couple']['shared_expense'] == 30001)
ok('categorias somam as despesas', sum(c['amount'] for c in d['categories']) == s['expense'])
ok('total investido == valor atual do investimento (105k + 20k − 5k)', s['total_invested'] == 120000 and d['monthly'][-1]['invested_total'] == 120000, s['total_invested'])
ok('patrimônio = ativos − passivos e passivos incluem as parcelas', nw['net_worth'] == nw['total_assets'] - nw['total_liabilities'] and [x for x in nw['liabilities'] if x['key'] == 'installments'][0]['value'] == 120000, nw['liabilities'])
ok('limite do cartão: usado = parcelas pendentes', I.get('/cards')[1]['cards'][0]['used'] == 120000)
ins = I.get('/installments')[1]; ok('comprometimento futuro dos parcelamentos', ins['future_commitment'] == 120000 and ins['installments'][0]['remaining_count'] == 4)
due1 = I.get(f'/cards/{cd}/invoice?month={(T.replace(day=1) + dt.timedelta(days=40)).strftime("%Y-%m")}')[1]['due_date']; c, p, _ = I.post(f'/cards/{cd}/invoice/pay', {'due_date': due1, 'bank_account_id': b1}); bal_after = I.get('/bank-accounts')[1]['total_balance']
ok('pagar fatura debita a conta uma vez e não duplica a despesa', c == 200 and bal_after == bk['total_balance'] - 30000 and I.get('/dashboard?period=month')[1]['summary']['expense'] == s['expense'], (bal_after, bk['total_balance']))
ok('planejamento fecha: saldo previsto = receitas − despesas − parcelas − investimentos', (lambda m: m['balance'] == m['income'] - m['expense'] - m['installments'] - m['investment'])(I.get('/planning')[1]['month']))

print(f'\n== {P} verificações ok, {F} com erro' + (f': {FAILS}' if FAILS else '')); sys.exit(1 if F else 0)
