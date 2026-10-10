"""Resident portal tests: login, online document request with (fake) PayMongo, payment webhook, My Documents, print copies, cancel."""
import sys, re, random
from tl import *
from suite_crud import RES, letters, listed, login, N

MOD = 'Request a Document Module in Resident Page'
FEES = {1: 150, 2: 100, 3: 150, 4: 100}
PAIRS = [(1, 1), (1, 2), (2, 8), (2, 9), (3, 14), (3, 15), (4, 20), (4, 21), (1, 3), (2, 10)]


def resident_login(user='mock.resident', pw=None):
    c = Client()
    tok = c.csrf('/modules/resident/login-page.php')
    r = c.post('/modules/resident/login.php', {'csrf_token': tok, 'username': user, 'password': pw or CREDS.get(user, '')}, follow=False)
    return c, r


def submit_request(c, dt, purpose):
    r = c.get('/modules/resident/document-request/index.php?tab=request')
    f = find_form(r.text, form_id='docreq-form')
    d = form_data(f, doc_type=str(dt), purpose_choice=str(purpose), emergency_name='Test Person', emergency_contact='09181234567')
    return c.post('/modules/resident/document-request/' + f['action'], d, follow=False)


def run():
    set_env(OTP_ENABLED=0)
    # fees back to the defaults used in the test database
    adm_sec = login('mock.secretary')
    sql('update document_request set archive=now() where resident_id=1 and archive is null')   # the seeded issued documents would block the duplicate control

    # ------------------------------------------------ resident login / logout
    def rl(i):
        def f():
            c, r = resident_login()
            ok = r.status == 200 and '"ok":true' in r.text.replace(' ', '')
            page = c.get('/modules/resident/document-request/index.php?tab=request')
            return ok and 'login' not in page.url and 'docreq-form' in page.text, 'valid resident login failed'
        return f
    n, p, notes = check([rl(i) for i in range(10)])
    RES.record('Resident Login', 'Login (authenticate resident account)', 'The resident reaches the portal when the credentials are correct', n, p, notes)

    def rbad(i):
        def f():
            c, r = resident_login(pw='wrong%d' % i)
            page = c.get('/modules/resident/document-request/index.php?tab=request')
            return 'docreq-form' not in page.text, 'wrong password accepted'
        return f
    sql("delete from login_attempts")
    n, p, notes = check([rbad(i) for i in range(4)])
    RES.record('Resident Login', 'Login with wrong password', 'The resident cannot proceed', n, p, notes)
    sql("delete from login_attempts")

    def rout(i):
        def f():
            c, r = resident_login()
            page = c.get('/modules/resident/index.php')
            m = re.search(r'href="([^"]*logout[^"]*)"', page.text)
            if not m:
                return False, 'no logout link'
            c.get(html.unescape(m.group(1)))
            after = c.get('/modules/resident/document-request/index.php?tab=request')
            return 'docreq-form' not in after.text, 'session still active'
        return f
    n, p, notes = check([rout(i) for i in range(5)])
    RES.record('Resident Login', 'Logout', 'The session ends and the resident is sent to the login page', n, p, notes)

    # ------------------------------------------------ online document request (paid through the stand-in PayMongo)
    c, _ = resident_login()
    reqs = []

    def submit_run(i):
        def f():
            dt, pu = PAIRS[i]
            before = int(sql1("select count(*) from document_request where resident_id=1"))
            res = submit_request(c, dt, pu)
            row = sql("select id,docreq_status,paymongo_link_id,ref_code from document_request where resident_id=1 order by id desc limit 1")
            after = int(sql1("select count(*) from document_request where resident_id=1"))
            if after != before + 1:
                msg = flash(c.get(res.location).text)[:1] if res.location else res.status
                return False, 'request not saved: %s' % msg
            rid, st, link, ref = row[0]
            reqs.append(dict(id=int(rid), link=link, dt=dt, pu=pu, ref=ref))
            pay_page = c.get(res.location).text if res.location else ''
            return st == '4' and link not in (None, 'NULL') and ('checkout/' + link) in pay_page, 'status %s, link %s, pay button on the page: %s' % (st, link, ('checkout/' + str(link)) in pay_page)
        return f
    n, p, notes = check([submit_run(i) for i in range(10)])
    RES.record(MOD, 'Submit request', 'The request is saved as Awaiting Payment and the resident is sent to the payment page', n, p, notes)

    # bad webhooks first
    def bad_sig(i):
        def f():
            rq = reqs[i]
            r = webhook(rq['link'], FEES[rq['dt']], secret='wrong-secret')
            st = sql1("select docreq_status from document_request where id=%d" % rq['id'])
            return r.status in (400, 401, 403) and st == '4', 'status %s -> request status %s' % (r.status, st)
        return f
    def no_sig(i):
        def f():
            rq = reqs[i]
            r = webhook(rq['link'], FEES[rq['dt']], sign=False)
            st = sql1("select docreq_status from document_request where id=%d" % rq['id'])
            return r.status in (400, 401, 403) and st == '4', 'status %s -> request status %s' % (r.status, st)
        return f
    def old_ts(i):
        def f():
            rq = reqs[i]
            r = webhook(rq['link'], FEES[rq['dt']], ts=int(time.time()) - 4000)
            st = sql1("select docreq_status from document_request where id=%d" % rq['id'])
            return r.status in (400, 401, 403) and st == '4', 'status %s -> request status %s' % (r.status, st)
        return f
    n, p, notes = check([bad_sig(0), bad_sig(1), no_sig(2), no_sig(3), old_ts(4), old_ts(5)]) if len(reqs) >= 6 else (0, 0, 'no requests')
    RES.record('Payment Webhook', 'Webhook with a wrong, missing or old signature', 'Rejected; the request stays Awaiting Payment', n, p, notes)

    # unknown link
    r = webhook('link_doesnotexist', 100)
    RES.record('Payment Webhook', 'Webhook for an unknown payment link', 'Acknowledged without changing any record', 1, 1 if r.status in (200, 202, 204, 404) else 0, '' if r.status in (200, 202, 204, 404) else 'status %s' % r.status)

    # paid
    def pay_run(i):
        def f():
            rq = reqs[i]
            r = webhook(rq['link'], FEES[rq['dt']])
            row = sql("select docreq_status,qr_code_value,copies_allowed,validity_months_at_release from document_request where id=%d" % rq['id'])[0]
            tx = sql1("select count(*) from transactions where docreq_id=%d and amount=%s" % (rq['id'], FEES[rq['dt']]))
            ok = r.status == 200 and row[0] == '3' and row[1] not in ('NULL', '') and tx == '1'
            return ok, 'webhook %s status %s qr %s transactions %s' % (r.status, row[0], row[1], tx)
        return f
    n, p, notes = check([pay_run(i) for i in range(10)])
    RES.record('Payment Webhook', 'Payment confirmed (link.payment.paid)', 'The document is issued instantly, with a QR code, copy limit and a payment record', n, p, notes)

    # webhook delivered twice
    def twice(i):
        def f():
            rq = reqs[i]
            webhook(rq['link'], FEES[rq['dt']])
            tx = sql1("select count(*) from transactions where docreq_id=%d" % rq['id'])
            return tx == '1', '%s payment records for one payment' % tx
        return f
    n, p, notes = check([twice(i) for i in range(5)])
    RES.record('Payment Webhook', 'Same payment confirmed twice', 'Only one payment record is kept', n, p, notes)

    # payment acknowledgement email queued
    def ack(i):
        def f():
            rq = reqs[i]
            q = sql1("select count(*) from email_log where transaction_id in (select id from transactions where docreq_id=%d)" % rq['id'])
            return q != '0', 'no acknowledgement email queued'
        return f
    n, p, notes = check([ack(i) for i in range(5)])
    RES.record('Payment Webhook', 'Payment acknowledgement email', 'An email is queued for the receipt', n, p, notes)

    # revenue picks the online payment up
    def rev(i):
        def f():
            rq = reqs[i]
            sec = adm_sec
            r = sec.get('/modules/admin/revenue/index.php?q=' + rq['ref'])
            return rq['ref'] in r.text, 'online payment missing from Revenue Records'
        return f
    n, p, notes = check([rev(i) for i in range(5)])
    RES.record('Revenue Records Module', 'Online payment appears in Revenue Records', 'The transaction is listed after the payment', n, p, notes)

    # ---- Track request / My Documents
    def track(i):
        def f():
            rq = reqs[i]
            r = c.get('/modules/resident/document-request/index.php?tab=documents')
            v = c.get('/modules/resident/document-request/view.php?id=%d' % rq['id'])
            return rq['ref'] in r.text and v.status == 200 and ('copies left' in v.text or 'copy' in v.text.lower()), 'document not listed under My Documents'
        return f
    n, p, notes = check([track(i) for i in range(10)])
    RES.record('Request Tracker Module in Resident Page', 'Track request (status) and view document', 'The issued document is listed and can be opened', n, p, notes)

    # ---- Print copies (limit)
    limit = int(sql1("select copies_allowed from document_request where id=%d" % reqs[0]['id']) or 3)
    def print_copy(rq, k):
        def f():
            v = c.get('/modules/resident/document-request/view.php?id=%d' % rq['id'])
            fm = find_form(v.text, 'action=print_copy')
            if not fm:
                return False, 'no print button on copy %d' % (k + 1)
            res = c.post('/modules/resident/document-request/' + fm['action'], form_data(fm), follow=True)
            cnt = sql1("select count(*) from document_copies where docreq_id=%d" % rq['id'])
            return int(cnt) == k + 1 and res.status == 200, 'copies recorded %s' % cnt
        return f
    runs = [print_copy(reqs[i // limit], i % limit) for i in range(limit * 3)]
    n, p, notes = check(runs)
    RES.record('Request Tracker Module in Resident Page', 'Print a copy (numbered, counted)', 'Each print is recorded as a numbered copy with its own QR code', n, p, notes)

    def over_limit(i):
        def f():
            rq = reqs[i]
            v = c.get('/modules/resident/document-request/view.php?id=%d' % rq['id'])
            fm = find_form(v.text, 'action=print_copy')
            if fm:
                c.post('/modules/resident/document-request/' + fm['action'], form_data(fm), follow=True)
            cnt = sql1("select count(*) from document_copies where docreq_id=%d" % rq['id'])
            return int(cnt) == limit, 'copies recorded %s (limit %s)' % (cnt, limit)
        return f
    n, p, notes = check([over_limit(i) for i in range(3)])
    RES.record('Request Tracker Module in Resident Page', 'Print beyond the copy limit', 'Refused once the limit is used', n, p, notes)

    # staff grants an extra copy
    def grant(i):
        def f():
            rq = reqs[i]
            before = int(sql1("select copies_granted from document_request where id=%d" % rq['id']))
            page = adm_sec.get('/modules/admin/document-requests/view.php?id=%d' % rq['id'])
            fm = find_form(page.text, 'action=grant_copy')
            if not fm:
                return False, 'no grant form'
            adm_sec.post('/modules/admin/document-requests/' + fm['action'], form_data(fm, reason='Lost copy'), follow=False)
            after = int(sql1("select copies_granted from document_request where id=%d" % rq['id']))
            v = c.get('/modules/resident/document-request/view.php?id=%d' % rq['id'])
            fm2 = find_form(v.text, 'action=print_copy')
            if fm2:
                c.post('/modules/resident/document-request/' + fm2['action'], form_data(fm2), follow=True)
            cnt = int(sql1("select count(*) from document_copies where docreq_id=%d" % rq['id']))
            return after == before + 1 and cnt == limit + 1, 'granted %s->%s, copies %s' % (before, after, cnt)
        return f
    n, p, notes = check([grant(i) for i in range(3)])
    RES.record(MOD, 'Staff grants an extra copy', 'The resident can print one more copy', n, p, notes)

    # duplicate blocked
    def dup(i):
        def f():
            dt, pu = PAIRS[3 + i]
            before = int(sql1("select count(*) from document_request where resident_id=1"))
            submit_request(c, dt, pu)
            after = int(sql1("select count(*) from document_request where resident_id=1"))
            return after == before, 'duplicate request accepted'
        return f
    n, p, notes = check([dup(i) for i in range(5)])
    RES.record(MOD, 'Same document and purpose while still valid', 'Refused (duplicate control)', n, p, notes)

    # cancel an unpaid request
    def cancel(i):
        def f():
            dt, pu = [(1, 4), (2, 11), (3, 16), (1, 5), (2, 12)][i]
            res = submit_request(c, dt, pu)
            rid = sql1("select id from document_request where resident_id=1 order by id desc limit 1")
            idx = sql1("select docreq_status from document_request where id=%s" % rid)
            if idx != '4':
                return False, 'no unpaid request to cancel'
            page = c.get('/modules/resident/document-request/view.php?id=%s' % rid)
            fm = find_form(page.text, 'action=cancel')
            if not fm:
                return False, 'no cancel button'
            c.post('/modules/resident/document-request/' + fm['action'], form_data(fm), follow=False)
            left = sql1("select count(*) from document_request where id=%s and archive is null" % rid)
            st = sql1("select docreq_status from document_request where id=%s" % rid)
            return left == '0' or st != '4', 'unpaid request still awaiting payment'
        return f
    n, p, notes = check([cancel(i) for i in range(5)])
    RES.record(MOD, 'Cancel an unpaid request', 'The unpaid request is cancelled', n, p, notes)

    # request before email/verification? invalid input
    def invalid(i):
        def f():
            before = int(sql1("select count(*) from document_request where resident_id=1"))
            r = c.get('/modules/resident/document-request/index.php?tab=request')
            fm = find_form(r.text, form_id='docreq-form')
            over = [dict(doc_type=''), dict(purpose_choice=''), dict(doc_type='9'), dict(purpose_choice='999'), dict(doc_type='1', purpose_choice='8')][i]
            d = form_data(fm, **{**dict(doc_type='1', purpose_choice='6', emergency_name='Test Person', emergency_contact='09181234567'), **over})
            c.post('/modules/resident/document-request/' + fm['action'], d, follow=False)
            after = int(sql1("select count(*) from document_request where resident_id=1"))
            return after == before, 'invalid request saved'
        return f
    n, p, notes = check([invalid(i) for i in range(5)])
    RES.record(MOD, 'Submit with missing or wrong details', 'Refused with a message; nothing saved', n, p, notes)

    # payment gateway unavailable
    import subprocess
    # (the stand-in PayMongo server is stopped for this check by pointing the app at a closed port)
    p_ = os.path.join(TESTAPP, 'includes', 'paymongo-helper.php')
    src = open(p_, encoding='utf-8').read()
    open(p_, 'w', encoding='utf-8').write(src.replace('127.0.0.1:8098', '127.0.0.1:8097'))
    def gw(i):
        def f():
            dt, pu = [(1, 6), (2, 13), (3, 17), (3, 18), (1, 7)][i]
            before = int(sql1("select count(*) from document_request where resident_id=1"))
            res = submit_request(c, dt, pu)
            after = int(sql1("select count(*) from document_request where resident_id=1"))
            msg = ' '.join(flash(c.get(res.location).text)) if res.location else ''
            return after == before and 'nothing was saved' in msg, 'request saved or no clear message'
        return f
    n, p, notes = check([gw(i) for i in range(5)])
    open(p_, 'w', encoding='utf-8').write(src)
    RES.record(MOD, 'Payment gateway unavailable', 'The resident is told, and no request is saved without payment', n, p, notes)

    json.dump(reqs, open(os.path.join(SCR, 'made_reqs.json'), 'w'))


if __name__ == '__main__':
    run()
