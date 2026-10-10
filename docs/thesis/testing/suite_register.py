"""Resident registration (email code, GPS boundary, ID upload), staff verification, resident forgot-password."""
import sys, re, random, base64
from tl import *
from suite_crud import RES, letters, listed, login, N

MOD = 'Registration Module'
VMOD = 'Resident Verification Module'
PNG = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
GOOD = (13.9343, 120.6348)     # inside the barangay boundary (checked below)


def email_confirm(c, email):
    tok = c.csrf('/modules/resident/register.php')
    sql('delete from otp_codes')
    r = c.post('/modules/resident/otp.php', {'csrf_token': tok, 'action': 'register_send', 'email': email})
    if '"ok":true' not in r.text.replace(' ', ''):
        return None, r.text[:120]
    code = newest_mail_code()
    r2 = c.post('/modules/resident/otp.php', {'csrf_token': tok, 'action': 'register_verify', 'email': email, 'code': code})
    return ('"ok":true' in r2.text.replace(' ', '')), r2.text[:120]


def register(c, last, email=None, confirm=True, **over):
    email = email or last.lower() + '@example.com'
    if confirm:
        ok, why = email_confirm(c, email)
        if not ok:
            return None, 'email confirmation failed: %s' % why
    tok = c.csrf('/modules/resident/register.php')
    d = dict(csrf_token=tok, firstname=letters(6), midname='', lastname=last, email=email, contact_no='0917%07d' % random.randint(0, 9999999), username=last.lower(), password='Passw0rd!x1', password_confirm='Passw0rd!x1',
             id_document_type='PhilSys ID', gps_lat=str(GOOD[0]), gps_lng=str(GOOD[1]), gps_accuracy='20', accepted_terms='1', accepted_privacy='1')
    files = {'id_document': ('id.png', PNG, 'image/png')}
    sel = re.search(r'<select[^>]*name="id_document_type"[^>]*>(.*?)</select>', c.get('/modules/resident/register.php').text, flags=re.S)
    if sel:
        opts = [o for o in re.findall(r'<option[^>]*value="([^"]*)"', sel.group(1)) if o]
        d['id_document_type'] = opts[0]
    files_over = over.pop('files', None)
    d.update(over)
    if files_over is not None:
        files = files_over
    res = c.post('/modules/resident/register.php', d, files=files or None, follow=False)
    return res, ''


def run():
    set_env(OTP_ENABLED='')       # one-time codes on: the registration email check needs them
    made = []

    def ok_run(i):
        def f():
            last = letters(9)
            c = Client()
            res, err = register(c, last)
            if res is None:
                return False, err
            row = sql("select id,verification_status,email_verified_at,id_document_path,gps_in_boundary from resident_records where lastname='%s'" % last)
            if not row:
                msg = flash(c.get(res.location).text)[:1] if res.location else res.text[:100]
                return False, 'not registered: %s' % msg
            rid, st, ev, path, inb = row[0]
            made.append(dict(id=int(rid), last=last, user=last.lower()))
            return st == 'Pending' and ev != 'NULL' and path not in ('NULL', ''), 'status %s email verified %s id %s' % (st, ev, path)
        return f
    n, p, notes = check([ok_run(i) for i in range(10)])
    RES.record(MOD, 'Register an account (email code, ID, location)', 'Account is created as Pending verification with the ID photo and location kept for review', n, p, notes)

    def bad_run(name, **over):
        def f():
            last = letters(9)
            c = Client()
            before = int(sql1("select count(*) from resident_records"))
            res, err = register(c, last, **over)
            after = int(sql1("select count(*) from resident_records"))
            return after == before, '%s was accepted' % name
        return f
    cases = [
        ('no location', dict(gps_lat='', gps_lng='')),
        ('location too inaccurate (900 m)', dict(gps_accuracy='900')),
        ('short password', dict(password='abc', password_confirm='abc')),
        ('password mismatch', dict(password_confirm='Different1!')),
        ('invalid contact number', dict(contact_no='12345')),
        ('digit in the name', dict(firstname='Ab1c')),
        ('terms not accepted', dict(accepted_terms='')),
        ('privacy policy not accepted', dict(accepted_privacy='')),
        ('PHP file disguised as a picture', dict(files={'id_document': ('id.jpg', b'<?php echo "x"; ?>', 'image/jpeg')})),
        ('text file as the ID', dict(files={'id_document': ('id.txt', b'hello', 'text/plain')})),
        ('no ID file', dict(files={})),
        ('oversized file', dict(files={'id_document': ('big.png', PNG + b'0' * (12 * 1024 * 1024), 'image/png')})),
    ]
    n, p, notes = check([bad_run(nm, **ov) for nm, ov in cases for _ in range(2)])
    RES.record(MOD, 'Registration with invalid details', 'Refused with a message: bad location, password, contact, name, consent or ID file', n, p, notes)

    # location flag
    def loc_flag(i):
        def f():
            last = letters(9)
            outside = i % 2 == 1
            c = Client()
            over = dict(gps_lat='14.5995', gps_lng='120.9842') if outside else {}
            res, err = register(c, last, **over)
            row = sql("select id,gps_in_boundary from resident_records where lastname='%s'" % last)
            if not row:
                return False, 'registration not saved'
            flag = row[0][1]
            made.append(dict(id=int(row[0][0]), last=last, user=last.lower()))
            return flag == ('0' if outside else '1'), 'location flag %s for %s' % (flag, 'outside' if outside else 'inside')
        return f
    n, p, notes = check([loc_flag(i) for i in range(6)])
    RES.record(MOD, 'Location checked against the barangay boundary', 'Inside the boundary is marked inside; outside is marked outside and shown to the Secretary for review', n, p, notes)

    # email not confirmed
    def no_confirm(i):
        def f():
            last = letters(9)
            c = Client()
            before = int(sql1("select count(*) from resident_records"))
            register(c, last, confirm=False)
            after = int(sql1("select count(*) from resident_records"))
            return after == before, 'registered without confirming the email'
        return f
    n, p, notes = check([no_confirm(i) for i in range(4)])
    RES.record(MOD, 'Register without confirming the email', 'Refused: the email must be confirmed with a code first', n, p, notes)

    # wrong email code
    def wrong_code(i):
        def f():
            c = Client()
            tok = c.csrf('/modules/resident/register.php')
            sql('delete from otp_codes')
            email = letters(8).lower() + '@example.com'
            c.post('/modules/resident/otp.php', {'csrf_token': tok, 'action': 'register_send', 'email': email})
            r = c.post('/modules/resident/otp.php', {'csrf_token': tok, 'action': 'register_verify', 'email': email, 'code': '000000'})
            return '"ok":false' in r.text.replace(' ', ''), 'a wrong code was accepted'
        return f
    n, p, notes = check([wrong_code(i) for i in range(4)])
    RES.record(MOD, 'Wrong email code', 'The code is refused', n, p, notes)

    # duplicate username / email
    def dup_user(i):
        def f():
            m = made[i]
            c = Client()
            before = int(sql1("select count(*) from resident_records"))
            register(c, letters(9), username=m['user'])
            after = int(sql1("select count(*) from resident_records"))
            return after == before, 'duplicate username accepted'
        return f
    n, p, notes = check([dup_user(i) for i in range(3)])
    RES.record(MOD, 'Username already taken', 'Refused', n, p, notes)

    def dup_email(i):
        def f():
            m = made[i]
            c = Client()
            before = int(sql1("select count(*) from resident_records"))
            register(c, letters(9), email=m['last'].lower() + '@example.com')
            after = int(sql1("select count(*) from resident_records"))
            return after == before, 'duplicate email accepted'
        return f
    n, p, notes = check([dup_email(i) for i in range(3)])
    RES.record(MOD, 'Email already used', 'Refused', n, p, notes)

    # pending resident cannot use e-services
    set_env(OTP_ENABLED=0)
    def pending_login(i):
        def f():
            m = made[i]
            c = Client()
            tok = c.csrf('/modules/resident/login-page.php')
            r = c.post('/modules/resident/login.php', {'csrf_token': tok, 'username': m['user'], 'password': 'Passw0rd!x1'}, follow=False)
            page = c.get('/modules/resident/document-request/index.php?tab=request')
            return 'docreq-form' not in page.text, 'a pending resident could open the request form'
        return f
    n, p, notes = check([pending_login(i) for i in range(5)])
    RES.record(MOD, 'Pending (unverified) resident opens e-services', 'The e-services stay closed until the Secretary verifies the account', n, p, notes)

    # ------------- staff verification
    sec = login('mock.secretary')
    def review_view(i):
        def f():
            m = made[i]
            r = sec.get('/modules/admin/resident-verification/review.php?id=%d' % m['id'])
            return r.status == 200 and m['last'] in r.text, 'review page missing the registration'
        return f
    n, p, notes = check([review_view(i) for i in range(10)])
    RES.record(VMOD, 'View a registration (ID photo and map)', 'The review page shows the details, ID and location', n, p, notes)

    def queue(i):
        def f():
            found = False
            for pg in range(1, 8):
                r = sec.get('/modules/admin/resident-verification/index.php?page=%d' % pg)
                if r.status == 200 and made[i]['last'] in r.text:
                    found = True
                    break
            return found, 'registration not in the queue'
        return f
    n, p, notes = check([queue(i) for i in range(10)])
    RES.record(VMOD, 'Pending queue', 'Every new registration is listed', n, p, notes)

    def id_photo(i):
        def f():
            m = made[i]
            r = sec.get('/modules/admin/resident-verification/review.php?id=%d' % m['id'])
            src = re.search(r'src="([^"]*serve-id[^"]*)"', r.text)
            if not src:
                return False, 'no ID image on the page'
            u = '/modules/admin/resident-verification/' + html.unescape(src.group(1)).lstrip('/')
            img = sec.get(u)
            anon = Client().get(u)
            return img.status == 200 and 'image' in img.headers.get('Content-Type', '') and 'image' not in anon.headers.get('Content-Type', ''), 'staff status %s, visitor got %s' % (img.status, anon.headers.get('Content-Type', ''))
        return f
    n, p, notes = check([id_photo(i) for i in range(5)])
    RES.record(VMOD, 'ID photo is private', 'Staff can see it; a visitor without a login cannot', n, p, notes)
    direct = Client().get('/uploads/id-verification/')
    RES.record(VMOD, 'ID folder cannot be browsed directly', 'The upload folder is not served to visitors', 1, 1 if direct.status in (403, 404) else 0, '' if direct.status in (403, 404) else 'status %s (the test server ignores .htaccess; check on Apache)' % direct.status)

    def approve(i):
        def f():
            m = made[i]
            page = sec.get('/modules/admin/resident-verification/review.php?id=%d' % m['id'])
            fm = find_form(page.text, 'controller.php')
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
            sec.post('/modules/admin/resident-verification/controller.php', {'csrf_token': tok, 'id': m['id'], 'decision': 'approve'}, follow=False)
            st = sql1("select verification_status from resident_records where id=%d" % m['id'])
            c = Client()
            tk = c.csrf('/modules/resident/login-page.php')
            c.post('/modules/resident/login.php', {'csrf_token': tk, 'username': m['user'], 'password': 'Passw0rd!x1'}, follow=False)
            page2 = c.get('/modules/resident/document-request/index.php?tab=request')
            return st == 'Verified' and 'docreq-form' in page2.text, 'status %s, e-services open: %s' % (st, 'docreq-form' in page2.text)
        return f
    n, p, notes = check([approve(i) for i in range(5)])
    RES.record(VMOD, 'Approve a registration', 'The resident becomes Verified and can use the e-services', n, p, notes)

    def reject(i):
        def f():
            m = made[5 + i]
            page = sec.get('/modules/admin/resident-verification/review.php?id=%d' % m['id'])
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
            sec.post('/modules/admin/resident-verification/controller.php', {'csrf_token': tok, 'id': m['id'], 'decision': 'reject', 'rejection_reason': 'The ID photo is not readable'}, follow=False)
            st = sql1("select verification_status from resident_records where id=%d" % m['id'])
            return st == 'Rejected', 'status %s' % st
        return f
    n, p, notes = check([reject(i) for i in range(3)])
    RES.record(VMOD, 'Reject with a reason', 'The registration is Rejected', n, p, notes)

    def reject_no(i):
        def f():
            m = made[8 + i]
            page = sec.get('/modules/admin/resident-verification/review.php?id=%d' % m['id'])
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
            sec.post('/modules/admin/resident-verification/controller.php', {'csrf_token': tok, 'id': m['id'], 'decision': 'reject', 'rejection_reason': ''}, follow=False)
            st = sql1("select verification_status from resident_records where id=%d" % m['id'])
            return st == 'Pending', 'rejected without a reason'
        return f
    n, p, notes = check([reject_no(i) for i in range(2)])
    RES.record(VMOD, 'Reject without a reason', 'Refused: a reason is required', n, p, notes)

    # one-time code at resident login
    set_env(OTP_ENABLED='')
    def res_otp_ok(i):
        def f():
            m = made[i]
            sql('delete from otp_codes')
            c = Client()
            tk = c.csrf('/modules/resident/login-page.php')
            r = c.post('/modules/resident/login.php', {'csrf_token': tk, 'username': m['user'], 'password': 'Passw0rd!x1'}, follow=False)
            if 'otp' not in r.text.lower():
                return False, 'no code step: %s' % r.text[:80]
            code = newest_mail_code()
            tk2 = c.csrf('/modules/resident/login-page.php')
            r2 = c.post('/modules/resident/otp.php', {'csrf_token': tk2, 'action': 'verify', 'code': code})
            page = c.get('/modules/resident/document-request/index.php?tab=request')
            return '"ok":true' in r2.text.replace(' ', '') and 'docreq-form' in page.text, 'correct code failed: %s' % r2.text[:80]
        return f
    n, p, notes = check([res_otp_ok(i) for i in range(4)])
    RES.record('Resident Login', 'One-time code: correct code', 'The resident is logged in after the code', n, p, notes)

    def res_otp_bad(i):
        def f():
            m = made[i]
            sql('delete from otp_codes')
            c = Client()
            tk = c.csrf('/modules/resident/login-page.php')
            c.post('/modules/resident/login.php', {'csrf_token': tk, 'username': m['user'], 'password': 'Passw0rd!x1'}, follow=False)
            tk2 = c.csrf('/modules/resident/login-page.php')
            r2 = c.post('/modules/resident/otp.php', {'csrf_token': tk2, 'action': 'verify', 'code': '000000'})
            page = c.get('/modules/resident/document-request/index.php?tab=request')
            return 'docreq-form' not in page.text and '"ok":false' in r2.text.replace(' ', ''), 'a wrong code was accepted'
        return f
    n, p, notes = check([res_otp_bad(i) for i in range(4)])
    RES.record('Resident Login', 'One-time code: wrong code', 'The resident is not logged in', n, p, notes)
    set_env(OTP_ENABLED=0)


if __name__ == '__main__':
    run()
