"""Build the static, read-only demo published on GitHub Pages.

    python scripts/demo/build-static-demo.py <output-folder>

Needs MySQL running. Works on a copy of the last commit with its own
throwaway database and made-up sample data, never on your .env or database.
PHP and MYSQL env variables override the XAMPP defaults.
"""
import hashlib
import html
import http.cookiejar
import io
import os
import posixpath
import re
import shutil
import socket
import subprocess
import sys
import tarfile
import tempfile
import time
import urllib.parse
import urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PHP = os.environ.get('PHP', r'C:\xampp\php\php.exe')
MYSQL = os.environ.get('MYSQL', r'C:\xampp\mysql\bin\mysql.exe')
DB = 'census_test_demo'
PASSWORD = 'Demo-Build-2026'
REPO = 'https://github.com/mowtiie/Barangay-RMS'
SITE_PATH = '/Barangay-RMS/'
VARIANTS = 30

HOME = 'modules/resident/index.php'
STAFF_LOGIN = 'modules/admin/login.php'
ROLES = [
    ('public', 'Public visitor', 'The website before signing in.', None, HOME),
    ('resident', 'Resident', 'Documents, court reservation, census and household.', 'juan.delacruz', None),
    ('chairman', 'Barangay Chairman', 'Records, reports and barangay settings.', 'demo.chairman', None),
    ('secretary', 'Barangay Secretary', 'Daily records, documents and verification.', 'demo.secretary', None),
    ('bhw', 'Health Worker', 'Census rounds, field work and households.', 'demo.bhw', None),
    ('admin', 'System Administrator', 'Accounts, permissions, backup and audit trail.', 'demo.admin', None),
]
PUBLIC_SEEDS = ['modules/verify-document.php', 'modules/resident/register.php', 'modules/resident/login-page.php']
SKIP = re.compile(r'(logout|controller\.php|backup-download|undo\.php|sw\.js|resident-search|-feed\.php|stream|\.sql)', re.I)
SKIP_PARAMS = {'sort', 'dir', 'q', 'export', 'format', 'login', 'from', 'to'}
ATTR = re.compile(r'(\s(?:href|src|data-href|data-sel-href|data-cities-url))="([^"]*)"')

DEMO_JS = r"""
(function () {
    function note(text) {
        var t = document.getElementById('demo-note');
        if (!t) {
            t = document.createElement('div');
            t.id = 'demo-note';
            t.setAttribute('role', 'status');
            document.body.appendChild(t);
        }
        t.textContent = text || 'Not available in this demo: nothing is saved or sent.';
        t.className = 'on';
        clearTimeout(t.timer);
        t.timer = setTimeout(function () { t.className = ''; }, 3500);
    }
    var realFetch = window.fetch;
    window.fetch = function (url, options) {
        if (String(url).indexOf('assets/') !== -1) { return realFetch.call(window, url, options); }
        if (options && options.method === 'POST') { note(); }
        return new Promise(function () {});
    };
    window.EventSource = undefined;
    if (navigator.serviceWorker) { navigator.serviceWorker.register = function () { return new Promise(function () {}); }; }
    HTMLFormElement.prototype.submit = HTMLFormElement.prototype.requestSubmit = function () { note(); };
    window.addEventListener('submit', function (e) { e.preventDefault(); e.stopImmediatePropagation(); note(); }, true);
    window.addEventListener('click', function (e) {
        var off = e.target.closest && e.target.closest('[data-demo-off]');
        if (off) { e.preventDefault(); e.stopImmediatePropagation(); note('That page is not part of this demo.'); }
    }, true);
})();
"""

DEMO_CSS = """
.demo-bar { display: flex; flex-wrap: wrap; gap: 4px 16px; justify-content: center; padding: 8px 16px;
    background: #fde68a; color: #1f2937; font: 600 13px/1.5 system-ui, sans-serif; text-align: center; }
.demo-bar a { color: #1e3a8a; text-decoration: underline; }
#demo-note { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); z-index: 100000;
    max-width: calc(100vw - 32px); padding: 12px 20px; border-radius: 8px; background: #111827; color: #fff;
    font: 14px/1.4 system-ui, sans-serif; opacity: 0; pointer-events: none; transition: opacity .2s; }
#demo-note.on { opacity: 1; }
@media print { .demo-bar, #demo-note { display: none !important; } }
"""


def run(args, cwd=None, **kw):
    r = subprocess.run(args, cwd=cwd, capture_output=True, **kw)
    if r.returncode != 0:
        sys.exit('failed: %s\n%s' % (' '.join(args), (r.stdout + r.stderr).decode('utf-8', 'replace')[-2000:]))
    return r.stdout


def sql(statement):
    run([MYSQL, '-uroot', '-e', statement])


def make_copy(app, port):
    tar = run(['git', 'archive', 'HEAD'], cwd=ROOT)
    tarfile.open(fileobj=io.BytesIO(tar)).extractall(app, filter='data')
    env = {
        'DB_HOST': 'localhost', 'DB_NAME': DB, 'DB_USER': 'root', 'DB_PASS': '', 'BASE_URL': '',
        'APP_BASE_URL': 'http://127.0.0.1:%d' % port, 'OTP_ENABLED': '0',
        'DATA_RETENTION_ENABLED': '0', 'SMS_ENABLED': '0', 'MAIL_HOST': '',
        # Placeholders so payment screens render; nothing is ever sent.
        'PAYMONGO_SECRET_KEY': 'sk_test_placeholder', 'PAYMONGO_PUBLIC_KEY': 'pk_test_placeholder',
        'PAYMONGO_WEBHOOK_SECRET': 'whsk_placeholder',
    }
    with open(os.path.join(app, '.env'), 'w') as f:
        f.write(''.join('%s=%s\n' % kv for kv in env.items()))


def seed(app):
    run([PHP, 'scripts/seed/defense-seed.php', '--yes'], cwd=app)
    code = ("require 'config/db.php'; require 'includes/auth-helpers.php'; $h = hash_password('%s');"
            "$pdo->prepare('UPDATE users SET password = ?')->execute([$h]);"
            "$pdo->prepare('UPDATE resident_records SET password = ? WHERE username = ?')->execute([$h, 'juan.delacruz']);") % PASSWORD
    run([PHP, '-r', code], cwd=app)
    # After seeding, which refuses a public address: QR codes should carry the demo's.
    with open(os.path.join(app, '.env'), 'a') as f:
        f.write('APP_BASE_URL=https://mowtiie.github.io%s\n' % SITE_PATH.rstrip('/'))
    # The sample documents point at the blank first signature and repeat the barangay in the address.
    sql("USE %s; UPDATE document_request SET signatory_id = (SELECT MAX(id) FROM document_signatories),"
        " address = REPLACE(address, ', Balibago, Lian, Batangas', '')" % DB)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Session:
    def __init__(self, base):
        self.base = base
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect)

    def request(self, path, data=None):
        url = self.base + '/' + urllib.parse.quote(path, safe='/?=&%#:,+-_.~')
        body = urllib.parse.urlencode(data).encode() if data else None
        try:
            r = self.opener.open(urllib.request.Request(url, body), timeout=30)
        except urllib.error.HTTPError as e:
            r = e
        return r.status, r.headers, r.read()

    def login(self, user):
        staff = user.startswith('demo.')
        form = STAFF_LOGIN if staff else 'modules/resident/login-page.php'
        post = STAFF_LOGIN if staff else 'modules/resident/login.php'
        _, _, page = self.request(form)
        token = re.search(rb'name="csrf_token" value="([^"]+)"', page).group(1).decode()
        status, headers, body = self.request(post, {'csrf_token': token, 'username': user, 'password': PASSWORD})
        target = headers.get('Location') or ''
        if not target:
            found = re.search(rb'"redirect"\s*:\s*"([^"]+)"', body)
            target = found.group(1).decode().replace('\\/', '/') if found else ''
        if not target:
            sys.exit('could not sign in as %s (%s)' % (user, status))
        return posixpath.normpath(urllib.parse.urljoin('/' + post, target)).lstrip('/')


def normalize(current, link):
    """App link on page `current` as 'path?query', or None for anything else."""
    link = html.unescape(link).strip()
    if not link or link.startswith(('#', 'data:', 'mailto:', 'tel:', 'javascript:')) or '://' in link or link.startswith('//'):
        return None
    u = urllib.parse.urlsplit(urllib.parse.urljoin('http://x/' + current.split('?')[0], link.split('#')[0]))
    path = u.path.lstrip('/')
    if path == '' or path.endswith('/'):
        path += 'index.php'
    params = [(k, v) for k, v in urllib.parse.parse_qsl(u.query) if k != 'v' and v != '']
    return path + ('?' + urllib.parse.urlencode(params) if params else '')


def page_file(role, key):
    path, _, query = key.partition('?')
    stem = path[:-4]
    if query:
        stem += '__' + re.sub(r'[^A-Za-z0-9]+', '-', query).strip('-')[:60]
    return '%s/%s.html' % (role, stem)


def crawl(role, session, seeds, out, assets):
    pages, resources, variants = {}, {}, {}
    queue = []

    def want(key):
        path, _, query = key.partition('?')
        if key in pages or SKIP.search(path) or 'logout=' in query or SKIP_PARAMS & set(urllib.parse.parse_qs(query)):
            return
        if variants.get(path, 0) >= VARIANTS:
            return
        variants[path] = variants.get(path, 0) + 1
        pages[key] = None
        queue.append(key)

    for s in seeds:
        want(s)
    while queue:
        key = queue.pop(0)
        status, headers, body = session.request(key)
        if status in (301, 302, 303):
            target = normalize(key, headers.get('Location', ''))
            if target and target != key:
                want(target)
                pages[key] = ('redirect', target)
            continue
        if status != 200 or 'text/html' not in headers.get('Content-Type', '') or 'attachment' in headers.get('Content-Disposition', ''):
            continue
        text = body.decode('utf-8', 'replace')
        pages[key] = ('html', text)
        markup = re.sub(r'<script\b.*?</script>', '', text, flags=re.S)
        for attr, link in ATTR.findall(markup):
            target = normalize(key, link)
            if not target or '{id}' in html.unescape(link):
                continue
            path = target.split('?')[0]
            if path.endswith('.php') and (attr.strip() != 'src'):
                want(target)
            elif target not in resources:
                resources[target] = fetch_resource(role, session, target, out, assets)
    return pages, resources


def fetch_resource(role, session, key, out, assets):
    status, headers, body = session.request(key)
    if status != 200:
        return None
    path, _, query = key.partition('?')
    if path.endswith('.php') or query:
        kind = headers.get('Content-Type', '').split(';')[0]
        ext = {'image/png': '.png', 'image/jpeg': '.jpg', 'image/webp': '.webp', 'image/svg+xml': '.svg'}.get(kind)
        if not ext:
            return None
        name = '%s/files/%s%s' % (role, hashlib.sha1(body).hexdigest()[:16], ext)
    elif path.startswith('assets/'):
        return path
    else:
        name = path
    if name not in assets:
        assets.add(name)
        dest = os.path.join(out, name)
        os.makedirs(os.path.dirname(dest), exist_ok=True)
        with open(dest, 'wb') as f:
            f.write(body)
    return name


def banner(depth):
    up = '../' * depth
    return ('<div class="demo-bar"><span>Read-only demo with made-up data. A student project, not the official '
            'barangay website.</span><a href="%sindex.html">Switch role</a><a href="%s">Source code</a></div>') % (up, REPO)


def head_extras(depth):
    up = '../' * depth
    return ('<head><meta name="robots" content="noindex, nofollow">'
            '<script src="%sdemo.js"></script><link rel="stylesheet" href="%sdemo.css">') % (up, up)


def write_pages(role, pages, resources, out):
    for key, value in pages.items():
        if not value or value[0] != 'html':
            continue
        dest = page_file(role, key)
        folder = posixpath.dirname(dest)
        depth = dest.count('/')

        def rel(name):
            return posixpath.relpath(name, folder)

        def rewrite(m):
            attr, link = m.group(1), html.unescape(m.group(2))
            if attr.strip() == 'data-sel-href' and '{id}' in link:
                target = normalize(key, link.replace('{id}', '__ID__'))
                return '%s="%s"' % (attr, rel(page_file(role, target)).replace('ID', '{id}').replace('__{id}__', '{id}'))
            target = normalize(key, link)
            if target is None:
                return m.group(0)
            anchor = '#' + link.split('#')[1] if '#' in link else ''
            path = target.split('?')[0]
            if 'logout' in target:
                return '%s="%s"' % (attr, rel('index.html'))
            seen = pages.get(target)
            if seen and seen[0] == 'redirect':
                target, seen = seen[1], pages.get(seen[1])
            if seen:
                return '%s="%s%s"' % (attr, rel(page_file(role, target)), anchor)
            if resources.get(target):
                return '%s="%s"' % (attr, rel(resources[target]))
            if path.startswith('assets/'):
                return '%s="%s"' % (attr, rel(path))
            return '%s="#" data-demo-off' % attr if attr.strip() in ('href', 'data-href') else m.group(0)

        text = value[1]
        parts = re.split(r'(<script\b[^>]*>.*?</script>)', text, flags=re.S)
        for i, part in enumerate(parts):
            if i % 2:
                opening, sep, rest = part.partition('>')
                parts[i] = ATTR.sub(rewrite, opening) + sep + rest
            else:
                parts[i] = ATTR.sub(rewrite, part)
        text = ''.join(parts)
        text = re.sub(r"""url\((['"]?)/(assets/[^'")]*)""", lambda m: 'url(%s%s' % (m.group(1), rel(m.group(2))), text)
        text = text.replace('support@balibago-rms.online', 'support@example.com')
        text = re.sub(r'(name="csrf_token" value=")[^"]*', r'\1demo', text)
        text = re.sub(r'(<meta name="csrf-token" content=")[^"]*', r'\1demo', text)
        text = re.sub(r'\sdata-autorefresh(-[a-z]+)?="[^"]*"', '', text)
        text = re.sub(r'window\.print\(\)', 'void 0', text)
        text = text.replace('<head>', head_extras(depth), 1)
        text = re.sub(r'(<body\b[^>]*>)', lambda m: m.group(1) + banner(depth), text, count=1)
        full = os.path.join(out, dest)
        os.makedirs(os.path.dirname(full), exist_ok=True)
        with open(full, 'w', encoding='utf-8') as f:
            f.write(text)


def simple_page(title, body, base=''):
    return ('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow">'
            '<meta name="viewport" content="width=device-width, initial-scale=1"><title>%s</title><style>'
            'body{margin:0;background:#f3f4f6;color:#1f2937;font:16px/1.6 system-ui,sans-serif}'
            'main{max-width:760px;margin:0 auto;padding:48px 20px}h1{line-height:1.25;color:#1e3a8a}'
            'ul{list-style:none;padding:0;display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(230px,1fr))}'
            'li a{display:block;height:100%%;box-sizing:border-box;padding:16px 20px;background:#fff;border:1px solid #d1d5db;'
            'border-radius:12px;color:inherit;text-decoration:none}li a:hover,li a:focus{border-color:#1e3a8a}'
            'li strong{display:block;color:#1e3a8a}small{color:#4b5563}a{color:#1e3a8a}'
            '</style></head><body><main>%s</main></body></html>') % (title, body)


def write_shell(landings, out):
    cards = ''.join('<li><a href="%s"><strong>%s</strong>%s</a></li>' % (landings[r], label, text)
                    for r, label, text, _, _ in ROLES)
    body = ('<h1>Barangay Balibago, Lian<br>Census Records and E-Services Portal</h1>'
            '<p>A read-only demo of a BSIT capstone project. Choose who to explore as.</p><ul>%s</ul>'
            '<p>All names and records are made up. Nothing is saved or sent: signing in, saving, searching and '
            'payment are switched off. This is not the official barangay website.</p>'
            '<p><a href="%s">Source code and setup</a></p><p><small>Home page photo: '
            '<a href="https://commons.wikimedia.org/wiki/File:Cebu_City_Hall_Cebu_Philippines.jpg">Wikimedia Commons</a>'
            ' (CC BY-SA 4.0), a placeholder, not the barangay.</small></p>') % (cards, REPO)
    files = {
        'index.html': simple_page('Demo: Barangay Balibago, Lian', body),
        '404.html': simple_page('Not in the demo', '<h1>That page is not part of the demo</h1>'
                                '<p><a href="%sindex.html">Back to the start</a></p>' % SITE_PATH),
        'demo.js': DEMO_JS, 'demo.css': DEMO_CSS, '.nojekyll': '',
        'robots.txt': 'User-agent: *\nDisallow: /\n',
    }
    for name, content in files.items():
        with open(os.path.join(out, name), 'w', encoding='utf-8') as f:
            f.write(content)


def main():
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    out = os.path.abspath(sys.argv[1])
    if os.path.exists(out) and os.listdir(out):
        sys.exit('The output folder must be new or empty.')
    os.makedirs(out, exist_ok=True)
    work = tempfile.mkdtemp(prefix='rms-demo-')
    app = os.path.join(work, 'app')
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        port = s.getsockname()[1]
    base = 'http://127.0.0.1:%d' % port
    server = None
    try:
        make_copy(app, port)
        seed(app)
        shutil.copytree(os.path.join(app, 'assets'), os.path.join(out, 'assets'), ignore=shutil.ignore_patterns('.htaccess'))
        server = subprocess.Popen([PHP, '-S', '127.0.0.1:%d' % port, '-t', app],
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        time.sleep(1)
        landings, assets = {}, set()
        for role, _, _, user, start in ROLES:
            session = Session(base)
            if user:
                start = session.login(user)
            seeds = [start] + (PUBLIC_SEEDS if role == 'public' else [])
            pages, resources = crawl(role, session, seeds, out, assets)
            write_pages(role, pages, resources, out)
            while pages[start][0] == 'redirect':
                start = pages[start][1]
            landings[role] = page_file(role, start)
            print('%-10s %d pages' % (role, sum(1 for v in pages.values() if v and v[0] == 'html')))
        write_shell(landings, out)
    finally:
        if server:
            server.terminate()
            server.wait()
        sql('DROP DATABASE IF EXISTS %s' % DB)
        shutil.rmtree(work, ignore_errors=True)


if __name__ == '__main__':
    main()
