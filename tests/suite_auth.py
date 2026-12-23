"""Module tests: staff login (password + one-time code), logout, access control, CSRF, input safety."""
import sys, re, time
from tl import *
from suite_crud import RES, letters, listed

mod = 'Login Module'


LAND = {'mock.admin': '/modules/admin/users/index.php', 'mock.chairman': '/modules/admin/residents/index.php',
        'mock.secretary': '/modules/admin/residents/index.php', 'mock.bhw': '/modules/admin/survey-review/index.php'}


def landing_ok(c, u='mock.secretary'):
    r = c.get(LAND[u])
    return r.status == 200 and 'login' not in r.url


def login_pw(u, pw=None):
    c = Client()
    tok = c.csrf('/modules/admin/login.php')
    r = c.post('/modules/admin/login.php', {'csrf_token': tok, 'username': u, 'password': pw if pw is not None else CREDS[u]}, follow=False)
    return c, r


def otp_login(u, good=True):
    sql('delete from otp_codes')
    c, r = login_pw(u)
    if 'verify-otp' not in r.location:
        return c, r, 'no otp step'
    page = c.get('/modules/admin/verify-otp.php')
    tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
    code = newest_mail_code() if good else '000000'
    r2 = c.post('/modules/admin/verify-otp.php', {'csrf_token': tok, 'action': 'verify', 'code': code}, follow=False)
    return c, r2, ''


def run():
    # ---------------- password step (one-time codes switched off, as for all other tests) ----------------
    set_env(OTP_ENABLED=0)
    users = ['mock.admin', 'mock.chairman', 'mock.secretary', 'mock.bhw']

    def good(i):
        def f():
            c, r = login_pw(users[i % 4])
            ok = r.status == 302 and 'login' not in r.location
            return ok and landing_ok(c, users[i % 4]), 'valid login rejected'
        return f
    n, p, notes = check([good(i) for i in range(10)])
    RES.record(mod, 'Login (authenticate user accounts)', 'Proceed to the first page the role can open if the credentials are correct', n, p, notes)

    def bad(i):
        def f():
            u = users[i % 4]
            c, r = login_pw(u, 'wrong-password-%d' % i)
            ok = not landing_ok(c, u)
            return ok, 'wrong password accepted'
        return f
    sql("delete from login_attempts")
    n, p, notes = check([bad(i) for i in range(4)])
    RES.record(mod, 'Login with wrong password', 'Wrong credentials: the user cannot proceed', n, p, notes)

    def unknown(i):
        def f():
            c, r = login_pw('nobody%s' % letters(4), 'whatever123')
            return not landing_ok(c, 'mock.secretary'), 'unknown user accepted'
        return f
    n, p, notes = check([unknown(i) for i in range(4)])
    RES.record(mod, 'Login with unknown username', 'Unknown username: the user cannot proceed', n, p, notes)

    # lockout after repeated failures
    sql("delete from login_attempts")
    c = Client()
    for i in range(12):
        c2, r = login_pw('mock.bhw', 'bad%d' % i)
    c3, r3 = login_pw('mock.bhw')
    locked = not landing_ok(c3, 'mock.bhw')
    RES.record(mod, 'Lockout after repeated failures', 'Further attempts are refused for a while', 1, 1 if locked else 0, '' if locked else 'no lockout after 12 failures')
    sql("delete from login_attempts")

    # logout
    def out(i):
        def f():
            c, r = login_pw(users[i % 4])
            page = c.get(LAND[users[i % 4]])
            m = re.search(r'href="([^"]*logout[^"]*)"', page.text)
            if not m:
                f2 = re.search(r'<form[^>]*action="([^"]*logout[^"]*)"', page.text)
                if not f2:
                    return False, 'no logout control found'
                tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
                c.post(html.unescape(f2.group(1)), {'csrf_token': tok})
            else:
                c.get(html.unescape(m.group(1)))
            after = c.get(LAND[users[i % 4]])
            return 'login' in after.url, 'session still active after logout'
        return f
    n, p, notes = check([out(i) for i in range(10)])
    RES.record('Logout Module', 'Logout (terminate user session)', 'Logout the user and redirect to the login page', n, p, notes)

    # ---------------- one-time code step ----------------
    set_env(OTP_ENABLED='')
    sql("delete from otp_codes")
    sql("delete from trusted_devices")
    time.sleep(1)

    def otp_good(i):
        def f():
            sql("update otp_codes set created_at = created_at - interval 2 hour") if False else None
            c, r, note = otp_login('mock.chairman')
            ok = r.status == 302 and 'verify-otp' not in r.location and landing_ok(c)
            time.sleep(0.2)
            return ok, note or 'correct code rejected'
        return f
    # one code per OTP_RESEND_SECONDS and an hourly cap per account: spread over the four staff accounts
    def otp_good_i(i):
        def f():
            u = users[i % 4]
            c, r, note = otp_login(u)
            ok = r.status == 200 and '"ok":true' in r.text.replace(' ', '') and landing_ok(c, u)
            return ok, note or 'correct code rejected'
        return f
    runs = [otp_good_i(i) for i in range(4)]
    n, p, notes = check(runs)
    RES.record(mod, 'One-time code: correct code', 'Correct code completes the login', n, p, notes)

    def otp_bad(i):
        def f():
            u = users[i % 4]
            c, r, note = otp_login(u, good=False)
            return not landing_ok(c, u), note or 'wrong code accepted'
        return f
    n, p, notes = check([otp_bad(i) for i in range(4)])
    RES.record(mod, 'One-time code: wrong code', 'A wrong code does not log the user in', n, p, notes)

    # remembered device: second login on the same client skips the code
    sql('delete from otp_codes')
    c = Client()
    tok = c.csrf('/modules/admin/login.php')
    r = c.post('/modules/admin/login.php', {'csrf_token': tok, 'username': 'mock.secretary', 'password': CREDS['mock.secretary']}, follow=False)
    if 'verify-otp' in r.location:
        page = c.get('/modules/admin/verify-otp.php')
        tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
        c.post('/modules/admin/verify-otp.php', {'csrf_token': tok, 'action': 'verify', 'code': newest_mail_code(), 'remember': '1'}, follow=False)
        c.get('/modules/admin/login.php?logout=1')
        tok = c.csrf('/modules/admin/login.php')
        r = c.post('/modules/admin/login.php', {'csrf_token': tok, 'username': 'mock.secretary', 'password': CREDS['mock.secretary']}, follow=False)
        skipped = 'verify-otp' not in r.location and landing_ok(c, 'mock.secretary')
    else:
        skipped = False
    RES.record(mod, 'Remember this device (30 days)', 'A remembered browser skips the code on the next login', 1, 1 if skipped else 0, '' if skipped else 'code asked again on a remembered device')
    set_env(OTP_ENABLED=0)

    # ---------------- access control ----------------
    clients = {u: login_pw(u)[0] for u in users}
    blocked = [
        ('mock.bhw', '/modules/admin/reports/population.php'), ('mock.bhw', '/modules/admin/residents/index.php'), ('mock.bhw', '/modules/admin/revenue/index.php'),
        ('mock.admin', '/modules/admin/residents/index.php'), ('mock.admin', '/modules/admin/households/index.php'), ('mock.admin', '/modules/admin/blotters/index.php'),
        ('mock.secretary', '/modules/admin/reports/audit-trail.php'), ('mock.secretary', '/modules/admin/users/index.php'), ('mock.secretary', '/modules/admin/officials/index.php'),
        ('mock.chairman', '/modules/admin/users/index.php'), ('mock.chairman', '/modules/admin/utilities/backup-restore.php'), ('mock.chairman', '/modules/admin/permissions/index.php'),
    ]
    def blk(u, path):
        def f():
            r = clients[u].get(path)
            return r.status in (401, 403) or ('login' in r.url), 'status %s' % r.status
        return f
    n, p, notes = check([blk(u, pth) for u, pth in blocked])
    RES.record('Access Control', 'Role cannot open modules outside its access', 'The page is refused (403 or back to login)', n, p, notes)

    allowed = [
        ('mock.secretary', '/modules/admin/residents/index.php'), ('mock.secretary', '/modules/admin/reports/population.php'), ('mock.chairman', '/modules/admin/officials/index.php'),
        ('mock.chairman', '/modules/admin/reports/audit-trail.php'), ('mock.admin', '/modules/admin/users/index.php'), ('mock.admin', '/modules/admin/utilities/backup-restore.php'),
        ('mock.admin', '/modules/admin/reports/audit-trail.php'), ('mock.bhw', '/modules/admin/survey-review/index.php'), ('mock.bhw', '/modules/admin/households/index.php'),
        ('mock.admin', '/modules/admin/permissions/index.php'),
    ]
    def alw(u, path):
        def f():
            r = clients[u].get(path)
            return r.status == 200 and 'login' not in r.url, 'status %s' % r.status
        return f
    n, p, notes = check([alw(u, pth) for u, pth in allowed])
    RES.record('Access Control', 'Role can open its own modules', 'The page opens', n, p, notes)

    # anonymous access
    anon = ['/modules/admin/residents/index.php', '/modules/admin/users/index.php', '/modules/admin/reports/population.php', '/modules/admin/document-requests/index.php',
            '/modules/admin/utilities/backup-restore.php', '/modules/admin/revenue/index.php', '/modules/admin/blotters/index.php', '/modules/admin/permissions/index.php',
            '/modules/admin/announcements/index.php', '/modules/admin/court-reservations/index.php']
    def an(path):
        def f():
            r = Client().get(path)
            return 'login' in r.url or r.status in (401, 403), 'status %s url %s' % (r.status, r.url)
        return f
    n, p, notes = check([an(x) for x in anon])
    RES.record('Access Control', 'Visitor without a login opens a staff page', 'Redirected to the login page', n, p, notes)

    # ---------------- CSRF ----------------
    sec = clients['mock.secretary']
    def csrf_missing(i):
        def f():
            before = sql1("select count(*) from households")
            r = sec.post('/modules/admin/households/controller.php?action=add', {'household_number': 'CSRF' + letters(5), 'address': 'x', 'sitio': 'x'}, follow=False)
            after = sql1("select count(*) from households")
            return r.status == 403 and before == after, 'status %s rows %s->%s' % (r.status, before, after)
        return f
    def csrf_bad(i):
        def f():
            before = sql1("select count(*) from households")
            r = sec.post('/modules/admin/households/controller.php?action=add', {'csrf_token': 'deadbeef' * 8, 'household_number': 'CSRF' + letters(5), 'address': 'x', 'sitio': 'x'}, follow=False)
            after = sql1("select count(*) from households")
            return r.status == 403 and before == after, 'status %s' % r.status
        return f
    n, p, notes = check([csrf_missing(i) for i in range(5)] + [csrf_bad(i) for i in range(5)])
    RES.record('Security Checks', 'Form submitted without a valid CSRF token', 'Rejected (403) and nothing saved', n, p, notes)

    # ---------------- injection / script safety ----------------
    inj = ["' OR '1'='1", "'; DROP TABLE households;--", '" OR 1=1 --', "%' UNION SELECT 1,2,3--", "\\' OR 1=1#"]
    def sqli(payload):
        def f():
            r = sec.get('/modules/admin/residents/index.php?q=' + urllib.parse.quote(payload))
            t = r.text
            ok = r.status == 200 and 'SQLSTATE' not in t and 'Fatal error' not in t and 'syntax error' not in t.lower()
            return ok, 'database error shown (status %s)' % r.status
        return f
    runs = [sqli(x) for x in inj for _ in range(2)]
    n, p, notes = check(runs)
    still = sql1("select count(*) from information_schema.tables where table_schema='census_test' and table_name='households'")
    if still != '1':
        p = 0
        notes += ' households table gone!'
    RES.record('Security Checks', 'SQL injection strings in the search box', 'No database error, no data exposed or changed', n, p, notes)

    def xss(i):
        def f():
            key = letters(6)
            payload = '<script>alert(1)</script>' + key
            r = sec.get('/modules/admin/blotters/form.php')
            form = find_form(r.text, 'action=add')
            d = form_data(form, blotter_owner_firstname=letters(5), blotter_owner_lastname=letters(6), blotter_to_firstname=letters(5), blotter_to_lastname=letters(6),
                          reason_choice='other', reason_other=payload, blotter_desc='xss test', date_filed='2026-10-01')
            sec.post('/modules/admin/blotters/' + form['action'], d, follow=False)
            lst = sec.get('/modules/admin/blotters/index.php?q=' + key)
            raw = '<script>alert(1)</script>' + key
            return (raw not in lst.text), 'script tag printed unescaped'
        return f
    n, p, notes = check([xss(i) for i in range(5)])
    RES.record('Security Checks', 'Script tags typed into a form field', 'Saved text is shown escaped, never run', n, p, notes)
    sql("delete from blotters where blotter_title like '%<script>%'")


if __name__ == '__main__':
    run()
