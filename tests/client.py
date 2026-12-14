"""Cliente HTTP mínimo (só biblioteca padrão) para os testes de regressão."""
import json, http.cookiejar, urllib.request, urllib.error, uuid, os, re
BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:8080/api')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
MAIL_LOG = os.environ.get('MAIL_LOG', os.path.join(ROOT, 'storage', 'logs', 'mail.log'))
class C:
    def __init__(self): self.jar = http.cookiejar.CookieJar(); self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar)); self.csrf = None
    def token(self): self.csrf = json.load(self.op.open(BASE + '/auth/session'))['csrf']; return self.csrf
    def req(self, m, path, body=None, raw=False, files=None, csrf=True, headers=None, rawbody=None):
        h = dict(headers or {}); data = None
        if m != 'GET' and csrf: h['X-CSRF-Token'] = self.token()
        if files:
            b = uuid.uuid4().hex; parts = b''
            for name, (fn, content, mime) in files.items(): parts += f'--{b}\r\nContent-Disposition: form-data; name="{name}"; filename="{fn}"\r\nContent-Type: {mime}\r\n\r\n'.encode() + content + b'\r\n'
            data = parts + f'--{b}--\r\n'.encode(); h['Content-Type'] = f'multipart/form-data; boundary={b}'
        elif rawbody is not None: data = rawbody; h['Content-Type'] = 'application/json'
        elif body is not None: data = json.dumps(body).encode(); h['Content-Type'] = 'application/json'
        r = urllib.request.Request(BASE + path, data=data, method=m, headers=h)
        try: resp = self.op.open(r); code = resp.status
        except urllib.error.HTTPError as e: resp = e; code = e.code
        payload = resp.read(); hdr = {k.lower(): v for k, v in resp.headers.items()}
        if raw: return code, payload, hdr
        try: return code, json.loads(payload), hdr
        except Exception: return code, payload, hdr
    def get(self, p, **k): return self.req('GET', p, **k)
    def post(self, p, b=None, **k): return self.req('POST', p, b if b is not None else {}, **k)
    def put(self, p, b=None, **k): return self.req('PUT', p, b if b is not None else {}, **k)
    def delete(self, p, **k): return self.req('DELETE', p, **k)
    def login(self, e, p): c, d, _ = self.post('/auth/login', {'email': e, 'password': p}); assert c == 200, d; return d
    def register(self, name, e, p, account=None): c, d, _ = self.post('/auth/register', {'name': name, 'email': e, 'password': p, 'account_name': account or f'Casal {name}'}); assert c == 200, d; return d
def uniq(p='u'): return f'{p}{uuid.uuid4().hex[:10]}'
def mail_tokens(kind):
    try: return re.findall(kind + r'=([a-f0-9]+)', open(MAIL_LOG).read())
    except OSError: return []
