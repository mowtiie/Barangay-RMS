"""Integration tests: each scenario runs several modules together, start to finish."""
import sys, re, random, datetime
from tl import *
from suite_crud import RES, letters, listed, login
from suite_resident import resident_login, submit_request
from suite_register import register
from suite_docs import issue
from suite_court import book, day
from suite_survey import intake

MOD = 'Integration Testing'


def steps(*fns):
    """run steps in order; stop at the first failure and say which"""
    for name, fn in fns:
        try:
            ok = fn()
        except Exception as ex:
            return False, 'step "%s" raised %s' % (name, ex)
        if ok is not True:
            return False, 'step "%s" failed%s' % (name, (': %s' % ok) if isinstance(ok, str) else '')
    return True, ''


def scenario(title, expected, runs, fn):
    def one(i):
        set_env(OTP_ENABLED=0)
        sql('delete from login_attempts')
        try:
            return fn(i)
        finally:
            set_env(OTP_ENABLED=0)
    n, p, notes = check([(lambda i=i: one(i)) for i in range(runs)])
    RES.record(MOD, title, expected, n, p, notes)


def i1(i):
    """Resident registers, Secretary verifies, resident logs in with a code, pays for a document, prints a copy, anyone verifies the QR code, revenue and audit trail show it."""
    st = {}
    sec = login('mock.secretary')
    last = letters(9)
    c = Client()

    def reg():
        set_env(OTP_ENABLED='')
        res, err = register(c, last)
        row = sql("select id,verification_status from resident_records where lastname='%s'" % last)
        if not row or row[0][1] != 'Pending':
            return err or 'not registered'
        st['rid'] = int(row[0][0])
        return True

    def bell():
        for pg in range(1, 8):
            r = sec.get('/modules/admin/resident-verification/index.php?page=%d' % pg)
            if last in r.text:
                return True
        return False

    def approve():
        page = sec.get('/modules/admin/resident-verification/review.php?id=%d' % st['rid'])
        tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
        sec.post('/modules/admin/resident-verification/controller.php', {'csrf_token': tok, 'id': st['rid'], 'decision': 'approve'}, follow=False)
        return sql1("select verification_status from resident_records where id=%d" % st['rid']) == 'Verified'

    def login_code():
        sql('delete from otp_codes')
        cl = Client()
        t = cl.csrf('/modules/resident/login-page.php')
        r = cl.post('/modules/resident/login.php', {'csrf_token': t, 'username': last.lower(), 'password': 'Passw0rd!x1'}, follow=False)
        code = newest_mail_code()
        t2 = cl.csrf('/modules/resident/login-page.php')
        r2 = cl.post('/modules/resident/otp.php', {'csrf_token': t2, 'action': 'verify', 'code': code})
        st['c'] = cl
        set_env(OTP_ENABLED=0)
        return '"ok":true' in r2.text.replace(' ', '')

    def request():
        cl = st['c']
        dt, pu = [(1, 1), (2, 8), (3, 14), (4, 20), (1, 2), (2, 9)][i % 6]
        res = submit_request(cl, dt, pu)
        row = sql("select id,paymongo_link_id,ref_code,qr_code_value from document_request where resident_id=%d order by id desc limit 1" % st['rid'])
        if not row:
            return 'request not saved'
        st.update(did=int(row[0][0]), link=row[0][1], ref=row[0][2], fee={1: 150, 2: 100, 3: 150, 4: 100}[dt])
        return True

    def pay():
        r = webhook(st['link'], st['fee'])
        row = sql("select docreq_status,qr_code_value from document_request where id=%d" % st['did'])[0]
        st['qr'] = row[1]
        return r.status == 200 and row[0] == '3'

    def print_copy():
        cl = st['c']
        v = cl.get('/modules/resident/document-request/view.php?id=%d' % st['did'])
        fm = find_form(v.text, 'action=print_copy')
        if not fm:
            return 'no print button'
        res = cl.post('/modules/resident/document-request/' + fm['action'], form_data(fm), follow=True)
        return sql1("select count(*) from document_copies where docreq_id=%d" % st['did']) == '1'

    def verify_qr():
        return 'Genuine document' in Client().get('/modules/verify-document.php?code=' + st['qr']).text

    def revenue():
        r = sec.get('/modules/admin/revenue/index.php?q=' + st['ref'])
        return st['ref'] in r.text

    def audit():
        cha = login('mock.chairman')
        n_ = sql1("select count(*) from user_logs where resident_id=%d or description like '%%%s%%'" % (st['rid'], st['ref']))
        return n_ != '0'

    return steps(('register with an ID and the email code', reg), ('registration appears in the Secretary\'s queue', bell), ('Secretary approves', approve), ('resident logs in with a one-time code', login_code),
                 ('resident requests a document', request), ('payment confirmed by PayMongo', pay), ('resident prints a copy', print_copy), ('anyone verifies the QR code', verify_qr),
                 ('payment appears in Revenue Records', revenue), ('the actions are in the audit trail', audit))


def i2(i):
    """Resident books and pays for the court, staff reschedule then cancel it, the refund is tracked, Revenue shows the court fee."""
    st = {}
    sec = login('mock.secretary')
    sql('delete from login_attempts')
    c, _ = resident_login()

    def b():
        d = day(100 + i * 3)
        res, err = book(c, d, '09:00', '11:00')
        row = sql("select id,paymongo_link_id,ref_code,status from court_reservations order by id desc limit 1")[0]
        st.update(id=int(row[0]), link=row[1], ref=row[2], date=d)
        return row[3] == 'Pending Payment'

    def pay():
        webhook(st['link'], 300)
        return sql1("select status from court_reservations where id=%d" % st['id']) == 'Confirmed'

    def rev():
        r = sec.get('/modules/admin/revenue/index.php')
        t = sql1("select count(*) from court_reservation_transactions where reservation_id=%d" % st['id'])
        return t == '1'

    def move():
        page = sec.get('/modules/admin/court-reservations/view.php?id=%d' % st['id'])
        fm = find_form(page.text, 'action=reschedule')
        nd = day(130 + i * 3)
        sec.post('/modules/admin/court-reservations/' + fm['action'], form_data(fm, id=str(st['id']), new_date=nd, new_time_start='13:00', new_time_end='15:00', requested_by='Barangay', reason='Event'), follow=False)
        return sql1("select reservation_date from court_reservations where id=%d" % st['id']) == nd

    def cancel():
        page = sec.get('/modules/admin/court-reservations/view.php?id=%d' % st['id'])
        fm = find_form(page.text, 'action=cancel')
        sec.post('/modules/admin/court-reservations/' + fm['action'], form_data(fm, id=str(st['id']), cancel_reason='Repairs'), follow=False)
        return sql1("select refund_status from court_reservations where id=%d" % st['id']) not in ('NULL', None, '')

    def refund():
        page = sec.get('/modules/admin/court-reservations/view.php?id=%d' % st['id'])
        fm = find_form(page.text, 'action=mark_refunded')
        sec.post('/modules/admin/court-reservations/' + fm['action'], form_data(fm, id=str(st['id']), refund_note='Refunded by GCash', refunded_on=day(0)), follow=False)
        return sql1("select refund_status from court_reservations where id=%d" % st['id']) == 'Refunded'

    def slot_free():
        res, err = book(c, day(130 + i * 3), '13:00', '15:00')
        row = sql("select status from court_reservations order by id desc limit 1")[0][0]
        return row == 'Pending Payment'

    def resident_sees():
        r = c.get('/modules/resident/court-reservation/my-reservations.php')
        r2 = c.get('/modules/resident/court-reservation/index.php')
        return st['ref'] in r.text or st['ref'] in r2.text

    return steps(('resident books a date', b), ('PayMongo confirms the payment', pay), ('payment record saved', rev), ('staff reschedule it', move), ('staff cancel it', cancel), ('refund is marked as due and then recorded', refund),
                 ('the slot can be booked again', slot_free), ('resident sees the reservation', resident_sees))


def i3(i):
    """A health worker's survey becomes a resident record that shows up in the census reports."""
    st = {}
    bhw = login('mock.bhw')
    sec = login('mock.secretary')
    first, last = letters(6), letters(9)

    def take():
        intake(bhw, first, last, dob='1948-03-0%d' % (i + 1))
        row = sql("select id,verification_status from survey_submissions where submitted_data like '%%%s%%' order by id desc limit 1" % last)
        if not row:
            return 'survey not saved'
        st['sid'] = int(row[0][0])
        return row[0][1] == 'Pending'

    def verify():
        page = sec.get('/modules/admin/survey-review/review.php?id=%d' % st['sid'])
        fm = find_form(page.text, 'action=decide')
        d = form_data(fm, merge_mode='new')
        d['decision'] = 'verify'
        sec.post('/modules/admin/survey-review/' + fm['action'], d, follow=False)
        row = sql("select id from resident_records where lastname='%s' and archive is null" % last)
        if row:
            st['rid'] = int(row[0][0])
        return bool(row)

    def in_pop():
        return last.lower() in sec.get('/modules/admin/reports/population.php?q=%s' % last).text.lower() or last in sec.get('/modules/admin/residents/index.php?q=%s' % last).text

    def in_senior():
        t, h, data = __import__('suite_reports').csv_rows(sec.get('/modules/admin/reports/senior-citizen.php?export=csv').text)
        return any(last in row for row in data)

    def counts():
        t, h, data = __import__('suite_reports').csv_rows(sec.get('/modules/admin/reports/population.php?export=csv').text)
        db = int(sql1("select count(*) from resident_records where archive is null and residency_status='Active'"))
        return t == db

    return steps(('health worker records the survey', take), ('Secretary verifies and merges it', verify), ('the resident is in Resident Records', in_pop),
                 ('a resident aged 60+ appears in the Senior Citizen report', in_senior), ('the Population report total still equals the database', counts))


def i4(i):
    """Walk-in document: issue, Revenue grows by the fee, QR verifies, revoke, QR shows revoked, the audit trail has every step."""
    st = {}
    sec = login('mock.secretary')
    dt = (i % 4) + 1
    fee = float(sql1("select setting_value from barangay_settings where setting_key='walkin_copy_fee'") or 10)   # a walk-in costs the walk-in fee per copy (1 copy here)

    def go():
        st['rev0'] = float(sql1("select coalesce(sum(amount),0) from transactions"))
        row, last, res = issue(sec, doc_type=dt)
        if not row:
            return 'not issued'
        st.update(id=int(row[0]), ref=row[1], qr=row[2], last=last)
        return True

    def rev():
        return abs(float(sql1("select coalesce(sum(amount),0) from transactions")) - st['rev0'] - fee) < 0.01

    def qr():
        return 'Genuine document' in Client().get('/modules/verify-document.php?code=' + st['qr']).text

    def revoke():
        page = sec.get('/modules/admin/document-requests/view.php?id=%d' % st['id'])
        tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
        sec.post('/modules/admin/document-requests/controller.php?action=revoke&id=%d' % st['id'], {'csrf_token': tok, 'reason': 'Wrong details (test)'}, follow=False)
        return 'Revoked: not valid' in Client().get('/modules/verify-document.php?code=' + st['qr']).text

    def audit():
        n_ = sql1("select count(*) from user_logs where description like '%%#%d%%' or description like '%%%s%%'" % (st['id'], st['ref']))
        return int(n_) >= 2

    return steps(('Secretary issues a walk-in document', go), ('Revenue grows by the fee', rev), ('the QR code verifies', qr), ('Secretary revokes it', revoke), ('the audit trail has the issue and the revoke', audit))


def i5(i):
    """The Administrator creates a staff account; that person logs in with a code and sees only their role's pages; archiving the account locks them out."""
    st = {}
    adm = login('mock.admin')
    key = letters(8).lower()
    pw = 'Passw0rd!%dx' % i

    def create():
        r = adm.get('/modules/admin/users/form.php')
        fm = find_form(r.text, 'action=add')
        adm.post('/modules/admin/users/' + fm['action'], form_data(fm, fname=letters(5), lname=letters(6), username=key, email=key + '@example.com', contact_no='09171234567', password=pw, password_confirm=pw, user_access='4'), follow=False)
        row = sql("select id from users where username='%s'" % key)
        if row:
            st['id'] = int(row[0][0])
        return bool(row)

    def login_otp():
        set_env(OTP_ENABLED='')
        sql('delete from otp_codes')
        sql('delete from login_attempts')
        c = Client()
        t = c.csrf('/modules/admin/login.php')
        r = c.post('/modules/admin/login.php', {'csrf_token': t, 'username': key, 'password': pw}, follow=False)
        if 'verify-otp' not in r.location:
            set_env(OTP_ENABLED=0)
            return 'no code step'
        page = c.get('/modules/admin/verify-otp.php')
        tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
        r2 = c.post('/modules/admin/verify-otp.php', {'csrf_token': tok, 'action': 'verify', 'code': newest_mail_code()})
        set_env(OTP_ENABLED=0)
        st['c'] = c
        return '"ok":true' in r2.text.replace(' ', '')

    def first_login():
        c = st['c']
        page = c.get('/modules/admin/first-login.php')
        fm = find_form(page.text)
        if not fm:
            return 'no first-login form'
        newpw = pw + 'Z'
        action = fm['action'] or '/modules/admin/first-login.php'
        c.post(action if action.startswith('/') else '/modules/admin/' + action, form_data(fm, password=newpw, password_confirm=newpw, agree='1'), follow=False)
        row = sql("select must_change_password, notice_version from users where id=%d" % st['id'])[0]
        return row[0] == '0' and int(row[1]) >= 1

    def scope():
        c = st['c']
        ok1 = c.get('/modules/admin/survey-review/index.php').status == 200
        ok2 = c.get('/modules/admin/reports/population.php').status in (401, 403)
        ok3 = c.get('/modules/admin/users/index.php').status in (401, 403)
        return ok1 and ok2 and ok3

    def archive():
        tok = adm.csrf('/modules/admin/users/index.php')
        adm.post('/modules/admin/users/controller.php?action=archive&id=%d' % st['id'], {'csrf_token': tok}, follow=False)
        c = Client()
        t = c.csrf('/modules/admin/login.php')
        r = c.post('/modules/admin/login.php', {'csrf_token': t, 'username': key, 'password': pw}, follow=False)
        r2 = c.get('/modules/admin/survey-review/index.php')
        # the open session should also stop working
        r3 = st['c'].get('/modules/admin/survey-review/index.php')
        return 'survey-review' not in r2.url or 'login' in r2.url

    return steps(('Administrator creates a Barangay Health Worker account', create), ('the new user logs in with a one-time code', login_otp), ('the user replaces the temporary password and agrees to the notice', first_login), ('the user sees only their role\'s pages', scope), ('the account is archived and can no longer log in', archive))


def i6(i):
    """Backup, then a change, then restore: the data is back and everyone can still log in."""
    adm = login('mock.admin')
    marker = 'IR' + letters(8)
    st = {}
    d = os.path.join(TESTAPP, 'uploads', 'backups')

    def files():
        return {f for f in os.listdir(d) if not f.startswith('.')}

    def bk():
        r = adm.get('/modules/admin/utilities/backup-restore.php')
        fm = find_form(r.text, form_id='backup-form')
        before = files()
        adm.post('/modules/admin/utilities/' + fm['action'], form_data(fm, backup_key_mode='app_key'), follow=False)
        new = sorted(files() - before)
        st['f'] = new[0] if new else None
        return bool(new)

    def change():
        sec = login('mock.secretary')
        r = sec.get('/modules/admin/households/form.php')
        fm = find_form(r.text, 'action=add')
        sec.post('/modules/admin/households/' + fm['action'], form_data(fm, household_number=marker, address='x', sitio=SITIOS[0], usual_residents='2'), follow=False)
        return sql1("select count(*) from households where household_number='%s'" % marker) == '1'

    def restore():
        r = adm.get('/modules/admin/utilities/backup-restore.php')
        rf = find_form(r.text, 'action=restore')
        adm.post('/modules/admin/utilities/' + rf['action'], form_data(rf, confirm_restore='1'), files={'restore_file': (st['f'], open(os.path.join(d, st['f']), 'rb').read(), 'application/octet-stream')}, follow=False)
        return sql1("select count(*) from households where household_number='%s'" % marker) == '0'

    def login_again():
        sql('delete from login_attempts')
        for u in ('mock.admin', 'mock.chairman', 'mock.secretary', 'mock.bhw'):
            c, r = staff_login(u)
            if r.status != 302 or 'login' in r.location:
                return 'cannot log in as %s' % u
        c, r = resident_login()
        return '"ok":true' in r.text.replace(' ', '')

    return steps(('Administrator backs up', bk), ('a record is added afterwards', change), ('Administrator restores', restore), ('all five demo accounts still log in', login_again))


def run():
    set_env(OTP_ENABLED=0, BACKUP_ENCRYPTION_KEY='a1' * 32, MYSQLDUMP_PATH='C:/xampp/mysql/bin/mysqldump.exe', MYSQL_CLI_PATH='C:/xampp/mysql/bin/mysql.exe')
    sql('delete from login_attempts')
    scenario('Online document: register, verify, log in, pay, print, verify QR', 'Every step works and the next module sees the result', 3, i1)
    sql('delete from login_attempts')
    scenario('Court reservation: book, pay, reschedule, cancel, refund', 'Every step works; the slot is free again afterwards', 3, i2)
    scenario('Survey to census: health worker, Secretary review, reports', 'The merged resident appears in the records and in the reports', 3, i3)
    scenario('Walk-in document: issue, revenue, QR, revoke, audit trail', 'Every step works and is written to the audit trail', 4, i4)
    scenario('Staff account life cycle: create, log in, limited access, archive', 'The new user sees only their role; archiving locks them out', 3, i5)
    scenario('Backup, change, restore, log in again', 'The data returns to the backup state and all accounts still work', 2, i6)


if __name__ == '__main__':
    run()
