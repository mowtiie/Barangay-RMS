"""Tiny black-box test library for the Barangay RMS (stdlib only).
Talks to the isolated test copy (census_test database) on http://127.0.0.1:8099."""
import http.cookiejar, urllib.request, urllib.parse, urllib.error, re, html, json, os, time, subprocess, uuid, mimetypes
from html.parser import HTMLParser

BASE = 'http://127.0.0.1:8099'
SCR = os.path.dirname(os.path.abspath(__file__))
TESTAPP = os.path.join(SCR, 'testapp')
MYSQL = 'C:/xampp/mysql/bin/mysql.exe'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


class Resp:
    def __init__(self, status, body, url, headers):
        self.status, self.body, self.url, self.headers = status, body, url, headers

    @property
    def text(self):
        return self.body.decode('utf-8', 'replace')

    @property
    def location(self):
        loc = self.headers.get('Location', '')
        return urllib.parse.urljoin(self.url, loc) if loc else ''   # some pages redirect to a relative address


class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)

    def _do(self, method, path, data=None, files=None, headers=None, follow=True):
        url = path if path.startswith('http') else BASE + path
        for _ in range(8):
            body, hdr = None, dict(headers or {})
            if isinstance(data, (bytes, str)):
                body = data.encode() if isinstance(data, str) else data
            elif data is not None or files:
                if files:
                    boundary = uuid.uuid4().hex
                    parts = []
                    for k, v in (data or {}).items():
                        vals = v if isinstance(v, (list, tuple)) else [v]
                        for vv in vals:
                            parts.append(('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (boundary, k, vv)).encode())
                    for k, (fn, content, ctype) in files.items():
                        parts.append(('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\nContent-Type: %s\r\n\r\n' % (boundary, k, fn, ctype)).encode() + content + b'\r\n')
                    parts.append(('--%s--\r\n' % boundary).encode())
                    body = b''.join(parts)
                    hdr['Content-Type'] = 'multipart/form-data; boundary=' + boundary
                else:
                    body = urllib.parse.urlencode(data, doseq=True).encode()
                    hdr['Content-Type'] = 'application/x-www-form-urlencoded'
            req = urllib.request.Request(url, data=body, headers=hdr, method=method)
            try:
                r = self.op.open(req, timeout=60)
                return Resp(r.status, r.read(), url, r.headers)
            except urllib.error.HTTPError as e:
                if e.code in (301, 302, 303, 307, 308) and follow:
                    loc = e.headers.get('Location', '')
                    url = urllib.parse.urljoin(url, loc)
                    method, data, files = 'GET', None, None
                    continue
                return Resp(e.code, e.read(), url, e.headers)
        raise RuntimeError('too many redirects')

    def get(self, path, **k):
        return self._do('GET', path, **k)

    def post(self, path, data=None, **k):
        return self._do('POST', path, data=data or {}, **k)

    def csrf(self, path='/modules/admin/login.php'):
        r = self.get(path)
        m = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', r.text) or re.search(r'value="([0-9a-f]{32,})"\s+name="csrf_token"', r.text)
        return m.group(1) if m else ''


class FormParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.forms, self.cur, self.sel, self.ta = [], None, None, None

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'form':
            self.cur = {'action': a.get('action', ''), 'method': (a.get('method') or 'get').lower(), 'fields': [], 'id': a.get('id', '')}
            self.forms.append(self.cur)
        elif self.cur is None:
            return
        elif tag == 'input':
            t = (a.get('type') or 'text').lower()
            n = a.get('name')
            if not n or t in ('submit', 'button', 'image', 'reset', 'file'):
                if n and t == 'file':
                    self.cur['fields'].append((n, None, 'file'))
                return
            if t in ('checkbox', 'radio'):
                if 'checked' in a:
                    self.cur['fields'].append((n, a.get('value', 'on'), t))
                else:
                    self.cur['fields'].append((n, None, t + ':unchecked:' + a.get('value', 'on')))
            else:
                self.cur['fields'].append((n, a.get('value', ''), t))
        elif tag == 'select':
            self.sel = {'name': a.get('name'), 'opts': [], 'chosen': None}
        elif tag == 'option' and self.sel is not None:
            v = a.get('value')
            self.sel['opts'].append(v)
            if 'selected' in a:
                self.sel['chosen'] = v
        elif tag == 'textarea':
            self.ta = [a.get('name'), '']

    def handle_data(self, d):
        if self.ta is not None:
            self.ta[1] += d

    def handle_endtag(self, tag):
        if tag == 'select' and self.sel is not None and self.cur is not None:
            s = self.sel
            val = s['chosen']
            if val is None:
                nonempty = [o for o in s['opts'] if o not in (None, '')]
                val = nonempty[0] if nonempty else ''
            if s['name']:
                self.cur['fields'].append((s['name'], val, 'select'))
            self.sel = None
        elif tag == 'textarea' and self.ta is not None and self.cur is not None:
            if self.ta[0]:
                self.cur['fields'].append((self.ta[0], html.unescape(self.ta[1]).lstrip('\n'), 'textarea'))
            self.ta = None
        elif tag == 'form':
            self.cur = None


def forms(text):
    p = FormParser()
    p.feed(text)
    return p.forms


def find_form(text, action_contains=None, form_id=None, index=0):
    fs = forms(text)
    if form_id:
        fs = [f for f in fs if f['id'] == form_id]
    if action_contains:
        fs = [f for f in fs if action_contains in f['action']]
    return fs[index] if len(fs) > index else None


def form_data(form, **over):
    """defaults from the page + overrides (name=value); name__=None removes a field"""
    d = {}
    for n, v, t in form['fields']:
        if t.startswith(('checkbox:unchecked', 'radio:unchecked')) or t == 'file' or v is None:
            continue
        d[n] = v
    for k, v in over.items():
        if v is None:
            d.pop(k, None)
        else:
            d[k] = v
    return d


# ---- database helpers (test database only) ---------------------------------
def sql(q, db='census_test'):
    r = subprocess.run([MYSQL, '-uroot', '-N', '-B', db, '-e', q], capture_output=True, text=True, encoding='utf-8')
    if r.returncode != 0:
        raise RuntimeError(r.stderr)
    return [l.split('\t') for l in r.stdout.splitlines()]


def sql1(q):
    rows = sql(q)
    return rows[0][0] if rows and rows[0] else None


# ---- login helpers -----------------------------------------------------------
CREDS = dict(l.split() for l in open(os.path.join(SCR, 'test_creds.txt')).read().splitlines() if l.strip())


def set_env(**kv):
    p = os.path.join(TESTAPP, '.env')
    lines = open(p).read().splitlines()
    out, seen = [], set()
    for l in lines:
        k = l.split('=', 1)[0]
        if k in kv:
            out.append('%s=%s' % (k, kv[k]))
            seen.add(k)
        else:
            out.append(l)
    for k, v in kv.items():
        if k not in seen:
            out.append('%s=%s' % (k, v))
    open(p, 'w').write('\n'.join(out) + '\n')


def staff_login(username, otp=False):
    c = Client()
    tok = c.csrf('/modules/admin/login.php')
    r = c.post('/modules/admin/login.php', {'csrf_token': tok, 'username': username, 'password': CREDS[username]}, follow=False)
    return c, r


def newest_mail_code():
    d = os.path.join(TESTAPP, 'uploads', 'mail-preview')
    files = sorted([os.path.join(d, f) for f in os.listdir(d) if not f.startswith('.')], key=os.path.getmtime)
    if not files:
        return None
    t = open(files[-1], encoding='utf-8', errors='replace').read()
    m = re.search(r'\b(\d{6})\b', re.sub(r'<[^>]+>', ' ', t))
    return m.group(1) if m else None


class Results:
    def __init__(self, path):
        self.path = path
        self.data = json.load(open(path)) if os.path.exists(path) else {}

    def record(self, module, functionality, expected, runs, passed, notes=''):
        src = functionality
        functionality, expected = short(functionality, expected)   # short names for the tables (functionality_names.py)
        rows = self.data.setdefault(module, [])
        clash = [r for r in rows if r['f'] == functionality and r.get('src', r['f']) != src]
        if clash:
            raise ValueError('%s: "%s" and "%s" both become "%s"' % (module, clash[0].get('src', clash[0]['f']), src, functionality))
        rows[:] = [r for r in rows if r['f'] != functionality]
        rows.append(dict(f=functionality, e=expected, n=runs, p=passed, x=runs - passed, notes=notes, src=src))
        json.dump(self.data, open(self.path, 'w'), indent=1)


def check(runs):
    """run a list of zero-arg callables returning (ok, note); returns (n, passed, notes)"""
    passed, notes = 0, []
    for fn in runs:
        try:
            ok, note = fn()
        except Exception as ex:
            ok, note = False, 'exception: %s' % ex
        if ok:
            passed += 1
        else:
            notes.append(note)
    return len(runs), passed, '; '.join(sorted(set(notes)))[:300]


def flash(text):
    """visible alert/flash messages on a page"""
    out = []
    for m in re.finditer(r'<div[^>]*class="[^"]*(?:alert|flash|message|error|success)[^"]*"[^>]*>(.*?)</div>', text, flags=re.S):
        t = re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', m.group(1)))).strip()
        if t:
            out.append(t)
    return out


SITIOS = ['Sitio Aplaya', 'Sitio Centro', 'Sitio Looban', 'Sitio Riverside']   # the seeded sitio list; forms accept only listed sitios
import hmac, hashlib
from functionality_names import short


def webhook(link_id, amount_pesos, secret='whsk_testsecret', event='checkout_session.payment.paid', sign=True, ts=None, method='gcash'):
    centavos = int(round(amount_pesos * 100))
    paid = {'data': {'attributes': {'amount': centavos, 'status': 'paid', 'source': {'type': method}}}}
    if event.startswith('checkout_session'):   # a checkout session carries the amount on its paid payment, not on itself
        resource = {'id': link_id, 'type': 'checkout_session', 'attributes': {'status': 'active', 'payments': [paid]}}
    else:
        resource = {'id': link_id, 'type': 'link', 'attributes': {'amount': centavos, 'status': 'paid', 'payments': [paid]}}
    payload = json.dumps({'data': {'attributes': {'type': event, 'data': resource}}})
    ts = ts or int(time.time())
    sig = hmac.new(secret.encode(), ('%d.%s' % (ts, payload)).encode(), hashlib.sha256).hexdigest()
    h = {'Content-Type': 'application/json'}
    if sign:
        h['Paymongo-Signature'] = 't=%d,te=%s,li=' % (ts, sig)
    return Client().post('/modules/webhooks/paymongo-webhook.php', data=payload, headers=h, follow=False)
