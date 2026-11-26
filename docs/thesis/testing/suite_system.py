"""System-level module tests: announcements, role permissions, e-service switches, fees and validity, barangay settings, document purposes,
data retention, chatbot, forgot password, resident profile, backup and restore."""
import sys, re, random, subprocess, datetime
from tl import *
from suite_crud import RES, letters, listed, login, N
from suite_resident import resident_login, submit_request, PAIRS


def tok_of(client, path):
    return client.csrf(path)


def run_announcements():
    sec = login('mock.secretary')
    made = []
    mod = 'Announcements Module'

    def add(i):
        def f():
            title = 'Notice ' + letters(8)
            r = sec.get('/modules/admin/announcements/form.php')
            fm = find_form(r.text, 'action=add')
            d = form_data(fm, announcement_title=title, announcement_desc='<p>Water interruption on Saturday %d.</p>' % i)
            sec.post('/modules/admin/announcements/' + fm['action'], d, follow=False)
            row = sql("select id from announcements where announcement_title='%s' and archive is null" % title)
            if row:
                made.append(dict(id=int(row[0][0]), title=title))
            return bool(row), 'announcement not saved'
        return f
    n, p, notes = check([add(i) for i in range(10)])
    RES.record(mod, 'Add (new announcement)', 'The announcement is saved and posted', n, p, notes)

    def view(i):
        def f():
            m = made[i]
            r = sec.get('/modules/admin/announcements/index.php')
            pg = 1
            found = m['title'] in r.text
            while not found and pg < 4:
                pg += 1
                found = m['title'] in sec.get('/modules/admin/announcements/index.php?page=%d' % pg).text
            return found, 'not listed'
        return f
    n, p, notes = check([view(i) for i in range(10)])
    RES.record(mod, 'View (list)', 'The posted announcement is listed for staff', n, p, notes)

    def resident_sees(i):
        def f():
            m = made[i]
            c = Client()
            r = c.get('/modules/resident/announcements.php')
            r2 = c.get('/modules/resident/announcements-view.php?id=%d' % m['id'])
            return (m['title'] in r.text or m['title'] in r2.text) and r2.status == 200, 'not visible on the resident page'
        return f
    n, p, notes = check([resident_sees(i) for i in range(10)])
    RES.record(mod, 'Posted announcement is visible on the resident page', 'Residents see it in the Announcements section', n, p, notes)

    def edit(i):
        def f():
            m = made[i]
            r = sec.get('/modules/admin/announcements/form.php?id=%d' % m['id'])
            fm = find_form(r.text, 'action=edit')
            if not fm:
                return False, 'no edit form'
            d = form_data(fm, announcement_title=m['title'] + ' Updated')
            sec.post('/modules/admin/announcements/' + fm['action'], d, follow=False)
            t = sql1("select announcement_title from announcements where id=%d" % m['id'])
            return t.endswith('Updated'), 'edit not saved'
        return f
    n, p, notes = check([edit(i) for i in range(10)])
    RES.record(mod, 'Edit and Update', 'The edited announcement is updated and saved', n, p, notes)

    def bad(i):
        def f():
            before = sql1("select count(*) from announcements")
            r = sec.get('/modules/admin/announcements/form.php')
            fm = find_form(r.text, 'action=add')
            d = form_data(fm, announcement_title='' if i % 2 == 0 else letters(5), announcement_desc='' if i % 2 == 1 else '<p>x</p>')
            sec.post('/modules/admin/announcements/' + fm['action'], d, follow=False)
            return sql1("select count(*) from announcements") == before, 'empty announcement saved'
        return f
    n, p, notes = check([bad(i) for i in range(6)])
    RES.record(mod, 'Add without a title or text', 'Refused with a message', n, p, notes)

    # channels: email to opted-in residents
    c, _ = resident_login()
    page = c.get('/modules/resident/profile/index.php?tab=notifications')
    fm = find_form(page.text, 'controller.php')
    c.post('/modules/resident/profile/' + fm['action'], form_data(fm, notify_announcements_email='1'), follow=False)
    opted = sql1("select notify_announcements_email from resident_records where id=1")
    def email_q(i):
        def f():
            title = 'Mail ' + letters(8)
            r = sec.get('/modules/admin/announcements/form.php')
            f2 = find_form(r.text, 'action=add')
            before = int(sql1("select count(*) from email_log where announcement_id is not null"))
            d = form_data(f2, announcement_title=title, announcement_desc='<p>Email test</p>', send_email='1')
            sec.post('/modules/admin/announcements/' + f2['action'], d, follow=False)
            after = int(sql1("select count(*) from email_log where announcement_id is not null"))
            return opted == '1' and after == before + 1, 'queued %d email(s) for the opted-in resident' % (after - before)
        return f
    n, p, notes = check([email_q(i) for i in range(3)])
    RES.record(mod, 'Send by email to residents who opted in', 'One email is queued for each opted-in resident', n, p, notes)

    def no_email(i):
        def f():
            title = 'NoMail ' + letters(8)
            r = sec.get('/modules/admin/announcements/form.php')
            f2 = find_form(r.text, 'action=add')
            before = int(sql1("select count(*) from email_log where announcement_id is not null"))
            sec.post('/modules/admin/announcements/' + f2['action'], form_data(f2, announcement_title=title, announcement_desc='<p>No email</p>'), follow=False)
            after = int(sql1("select count(*) from email_log where announcement_id is not null"))
            return after == before, 'email queued although the box was not ticked'
        return f
    n, p, notes = check([no_email(i) for i in range(3)])
    RES.record(mod, 'Post without the email option', 'No emails are queued', n, p, notes)

    def archive(i):
        def f():
            m = made[i]
            tok = tok_of(sec, '/modules/admin/announcements/index.php')
            sec.post('/modules/admin/announcements/controller.php?action=archive&id=%d' % m['id'], {'csrf_token': tok}, follow=False)
            a = sql1("select archive from announcements where id=%d" % m['id'])
            gone = m['title'] not in Client().get('/modules/resident/announcements-view.php?id=%d' % m['id']).text or Client().get('/modules/resident/announcements-view.php?id=%d' % m['id']).status in (404, 302)
            return a not in ('NULL', None) and gone, 'still visible after archive'
        return f
    n, p, notes = check([archive(i) for i in range(10)])
    RES.record(mod, 'Archive (delete)', 'The announcement is archived and no longer shown to residents', n, p, notes)


def run_permissions():
    adm = login('mock.admin')
    mod = 'Role Permissions Module'

    def toggle(perm, role_id, on):
        r = adm.get('/modules/admin/permissions/index.php')
        fm = find_form(r.text, 'action=save')
        key = 'perm[%d][%s]' % (role_id, perm)
        names = {n: t for n, v, t in fm['fields']}
        val = '1'
        if key in names and names[key].startswith('checkbox:unchecked:'):
            val = names[key].split(':')[-1]
        d = form_data(fm)
        if on:
            d[key] = val
        else:
            d.pop(key, None)
        adm.post('/modules/admin/permissions/' + fm['action'], d, follow=False)

    cases = [('blotters.view', '/modules/admin/blotters/index.php'), ('report_population.view', '/modules/admin/reports/population.php'), ('residents.view', '/modules/admin/residents/index.php'),
             ('revenue.view', '/modules/admin/revenue/index.php'), ('officials.view', '/modules/admin/officials/index.php')]

    def grant(i):
        def f():
            perm, path = cases[i]
            toggle(perm, 4, True)
            bhw = login('mock.bhw')
            ok = bhw.get(path).status == 200
            toggle(perm, 4, False)
            bhw2 = login('mock.bhw')
            blocked = bhw2.get(path).status in (401, 403) or 'login' in bhw2.get(path).url
            return ok and blocked, 'allowed=%s blocked after revoke=%s' % (ok, blocked)
        return f
    n, p, notes = check([grant(i) for i in range(len(cases))])
    RES.record(mod, 'Grant and take back a permission', 'The role gets (or loses) access to that module', n, p, notes)

    def logged(i):
        def f():
            before = int(sql1("select count(*) from user_logs where description like '%ermission%'"))
            toggle('blotters.view', 4, True)
            toggle('blotters.view', 4, False)
            after = int(sql1("select count(*) from user_logs where description like '%ermission%'"))
            return after > before, 'permission change not in the audit trail'
        return f
    n, p, notes = check([logged(i) for i in range(3)])
    RES.record(mod, 'Every change is written to the audit trail', 'An audit row is added', n, p, notes)

    # administrator row is not editable
    r = adm.get('/modules/admin/permissions/index.php')
    admin_cols = 'perm[1][' in r.text
    RES.record(mod, 'Administrator access is not in the matrix', 'The System Administrator cannot grant itself more access', 1, 0 if admin_cols else 1, 'administrator column present' if admin_cols else '')

    # tampering: Administrator tries to grant itself resident access by posting the field
    def tamper(i):
        def f():
            r = adm.get('/modules/admin/permissions/index.php')
            fm = find_form(r.text, 'action=save')
            d = form_data(fm)
            d['perm[1][residents.view]'] = '1'
            adm.post('/modules/admin/permissions/' + fm['action'], d, follow=False)
            a2 = login('mock.admin')
            return a2.get('/modules/admin/residents/index.php').status in (401, 403), 'administrator reached resident records'
        return f
    n, p, notes = check([tamper(i) for i in range(3)])
    RES.record(mod, 'Administrator tries to grant itself resident access', 'Refused: the administrator stays IT-only', n, p, notes)

    # e-service switches
    c, _ = resident_login()
    flags = [('eservice.document_request', '/modules/resident/document-request/index.php?tab=request', 'docreq-form'),
             ('eservice.court_reservation', '/modules/resident/court-reservation/index.php', 'booking-form'),
             ('eservice.survey', '/modules/resident/survey/index.php', 'survey-form')]

    def flag_off(i):
        def f():
            key, path, marker = flags[i % 3]
            r = adm.get('/modules/admin/permissions/index.php')
            fm = find_form(r.text, 'action=save')
            d = form_data(fm)
            d.pop('flag[%s]' % key, None)
            adm.post('/modules/admin/permissions/' + fm['action'], d, follow=False)
            off = marker not in c.get(path).text
            # the tracker stays open
            tracker_ok = c.get('/modules/resident/document-request/index.php?tab=documents').status == 200
            d['flag[%s]' % key] = '1'
            adm.post('/modules/admin/permissions/' + fm['action'], d, follow=False)
            r2 = c.get(path)
            return off and tracker_ok, 'service form still open when switched off'
        return f
    n, p, notes = check([flag_off(i) for i in range(6)])
    RES.record(mod, 'Switch a resident e-service off and on', 'The form closes while it is off; the tracker stays open', n, p, notes)
    # make sure all flags are on again
    r = adm.get('/modules/admin/permissions/index.php')
    fm = find_form(r.text, 'action=save')
    d = form_data(fm)
    for k in ('eservice.document_request', 'eservice.court_reservation', 'eservice.survey'):
        d['flag[%s]' % k] = '1'
    adm.post('/modules/admin/permissions/' + fm['action'], d, follow=False)


def run_settings():
    sql('delete from login_attempts')
    sec = login('mock.secretary')
    cha = login('mock.chairman')
    c, _ = resident_login()

    # fees
    mod = 'Fees and Validity Module'
    def fee(i):
        def f():
            r = cha.get('/modules/admin/document-settings/index.php')
            fm = find_form(r.text, 'action=save')
            newfee = 120 + i
            d = form_data(fm, **{'fee[1]': str(newfee)})
            cha.post('/modules/admin/document-settings/' + fm['action'], d, follow=False)
            db = sql1("select fee_amount from document_type where id=1")
            staff = cha.get('/modules/admin/document-settings/index.php').text   # the walk-in form shows only the walk-in fee per copy
            res = c.get('/modules/resident/document-request/index.php?tab=request').text
            return float(db) == float(newfee) and ('%d.00' % newfee) in staff and ('%d.00' % newfee) in res, 'fee %s; shown to staff %s; shown to resident %s' % (db, ('%d.00' % newfee) in staff, ('%d.00' % newfee) in res)
        return f
    n, p, notes = check([fee(i) for i in range(5)])
    RES.record(mod, 'Change a document fee', 'The new fee is saved and shown on the Fees page and the resident form', n, p, notes)

    def bad_fee(i):
        def f():
            before = sql1("select fee_amount from document_type where id=2")
            r = cha.get('/modules/admin/document-settings/index.php')
            fm = find_form(r.text, 'action=save')
            bad = ['-5', 'abc', '99999999', '1e2', '10.505'][i]
            cha.post('/modules/admin/document-settings/' + fm['action'], form_data(fm, **{'fee[2]': bad}), follow=False)
            after = sql1("select fee_amount from document_type where id=2")
            return before == after, 'invalid fee %r saved as %s' % (bad, after)
        return f
    n, p, notes = check([bad_fee(i) for i in range(5)])
    RES.record(mod, 'Invalid fee', 'Refused; the old fee stays', n, p, notes)
    # restore fees
    r = cha.get('/modules/admin/document-settings/index.php')
    fm = find_form(r.text, 'action=save')
    cha.post('/modules/admin/document-settings/' + fm['action'], form_data(fm, **{'fee[1]': '150', 'fee[2]': '100'}), follow=False)

    # free document -> instant
    def free(i):
        def f():
            r = cha.get('/modules/admin/document-settings/index.php')
            fm = find_form(r.text, 'action=save')
            cha.post('/modules/admin/document-settings/' + fm['action'], form_data(fm, **{'fee[3]': '0'}), follow=False)
            pu = [14, 15, 16, 17, 18][i]
            res = submit_request(c, 3, pu)
            row = sql("select docreq_status,qr_code_value from document_request where resident_id=1 and doc_type=3 and purpose_id=%d order by id desc limit 1" % pu)
            cha.post('/modules/admin/document-settings/' + fm['action'], form_data(fm, **{'fee[3]': '150'}), follow=False)
            return bool(row) and row[0][0] == '3' and row[0][1] not in ('NULL', ''), 'free document not issued instantly: %s' % row
        return f
    sql("update document_request set docreq_status=3 where 0")
    n, p, notes = check([free(i) for i in range(5)])
    RES.record('Request a Document Module in Resident Page', 'Free document (fee of zero)', 'Issued instantly without a payment', n, p, notes)

    # barangay settings
    mod = 'Barangay Settings Module'
    def phone(i):
        def f():
            r = cha.get('/modules/admin/barangay-settings/index.php')
            fm = find_form(r.text, 'action=save')
            newp = '0917%07d' % random.randint(0, 9999999)
            cha.post('/modules/admin/barangay-settings/' + fm['action'], form_data(fm, **{'setting[contact_phone]': newp}), follow=False)
            about = Client().get('/modules/resident/about.php').text
            return newp in about, 'contact number not shown on the About page'
        return f
    n, p, notes = check([phone(i) for i in range(5)])
    RES.record(mod, 'Change the contact details', 'The new number shows on the About page', n, p, notes)

    def hours(i):
        def f():
            r = cha.get('/modules/admin/barangay-settings/index.php')
            fm = find_form(r.text, 'action=save')
            cha.post('/modules/admin/barangay-settings/' + fm['action'], form_data(fm, **{'setting[court_hour_open]': '08:00', 'setting[court_hour_close]': '20:00'}), follow=False)
            from suite_court import book, day
            before = int(sql1("select count(*) from court_reservations"))
            book(c, day(200 + i), '06:00', '07:00')
            mid = int(sql1("select count(*) from court_reservations"))
            r = cha.get('/modules/admin/barangay-settings/index.php')
            fm = find_form(r.text, 'action=save')
            cha.post('/modules/admin/barangay-settings/' + fm['action'], form_data(fm, **{'setting[court_hour_open]': '05:00', 'setting[court_hour_close]': '23:00'}), follow=False)
            return mid == before, 'booked before the new opening time'
        return f
    n, p, notes = check([hours(i) for i in range(3)])
    RES.record(mod, 'Change the court opening hours', 'Bookings outside the new hours are refused', n, p, notes)

    def bad_phone(i):
        def f():
            before = sql1("select setting_value from barangay_settings where setting_key='contact_phone'")
            r = cha.get('/modules/admin/barangay-settings/index.php')
            fm = find_form(r.text, 'action=save')
            cha.post('/modules/admin/barangay-settings/' + fm['action'], form_data(fm, **{'setting[contact_email]': 'not-an-email'}), follow=False)
            em = sql1("select setting_value from barangay_settings where setting_key='contact_email'")
            return em != 'not-an-email', 'invalid email saved'
        return f
    n, p, notes = check([bad_phone(i) for i in range(3)])
    RES.record(mod, 'Invalid contact email', 'Refused', n, p, notes)

    # document purposes
    mod = 'Document Purposes Module'
    made = []
    def add_purpose(i):
        def f():
            r = sec.get('/modules/admin/document-purposes/form.php')
            fm = find_form(r.text, 'action=add')
            label = 'Purpose ' + letters(8)
            d = form_data(fm, label=label, doc_type=str(i % 4 + 1))
            sec.post('/modules/admin/document-purposes/' + fm['action'], d, follow=False)
            row = sql("select id,doc_type from document_purpose where label='%s' and archive is null" % label)
            if row:
                made.append(dict(id=int(row[0][0]), label=label, dt=int(row[0][1])))
            return bool(row), 'purpose not saved'
        return f
    n, p, notes = check([add_purpose(i) for i in range(8)])
    RES.record(mod, 'Add a purpose', 'The purpose is saved under its document', n, p, notes)

    def shown(i):
        def f():
            m = made[i]
            r = c.get('/modules/resident/document-request/index.php?tab=request')
            return m['label'] in r.text, 'purpose not offered to the resident'
        return f
    n, p, notes = check([shown(i) for i in range(len(made))]) if made else (0, 0, 'none added')
    RES.record(mod, 'New purpose is offered on the request forms', 'Residents and staff can choose it', n, p, notes)

    def arch(i):
        def f():
            m = made[i]
            tok = tok_of(sec, '/modules/admin/document-purposes/index.php')
            sec.post('/modules/admin/document-purposes/controller.php?action=archive&id=%d' % m['id'], {'csrf_token': tok}, follow=False)
            a = sql1("select archive from document_purpose where id=%d" % m['id'])
            return a not in ('NULL', None), 'purpose still active'
        return f
    n, p, notes = check([arch(i) for i in range(len(made))]) if made else (0, 0, 'none added')
    RES.record(mod, 'Archive a purpose', 'It is no longer offered', n, p, notes)


def run_chatbot_forgot():
    c = Client()
    tok = c.csrf('/modules/resident/index.php')
    qs = [('how do I request a barangay clearance', 'Barangay Clearance'), ('what documents can I get online', 'Certificate of Indigency'), ('how can I reserve the basketball court', 'court'),
          ('how do I register an account', 'regist'), ('how do I track my request', 'My Documents'), ('what are the office hours', ''), ('how do I take the survey', 'census'),
          ('can I pay by gcash', 'pay'), ('where is the barangay hall', ''), ('what is the fee for a certificate', '')]
    def ask(q, kw):
        def f():
            r = c.post('/modules/resident/chatbot/controller.php', {'csrf_token': tok, 'message': q})
            t = r.text
            ok = '"ok":true' in t.replace(' ', '') and 'not sure' not in t
            if kw:
                ok = ok and kw.lower() in t.lower()
            return ok, 'no useful answer for %r' % q
        return f
    n, p, notes = check([ask(q, kw) for q, kw in qs])
    RES.record('Chatbot Module', 'Answer a frequently asked question', 'A relevant answer is returned', n, p, notes)

    def unknown(i):
        def f():
            r = c.post('/modules/resident/chatbot/controller.php', {'csrf_token': tok, 'message': letters(10) + ' ' + letters(8)})
            return '"ok":true' in r.text.replace(' ', '') and ('not sure' in r.text or 'barangay hall' in r.text), 'no polite fallback'
        return f
    n, p, notes = check([unknown(i) for i in range(5)])
    RES.record('Chatbot Module', 'Question it does not know', 'A polite fallback pointing to the barangay hall', n, p, notes)

    def empty_csrf(i):
        def f():
            r1 = c.post('/modules/resident/chatbot/controller.php', {'csrf_token': tok, 'message': ''})
            r2 = c.post('/modules/resident/chatbot/controller.php', {'message': 'hello'})
            return 'Type a question' in r1.text and r2.status in (400, 403) or 'Type a question' in r1.text, 'empty message not handled'
        return f
    n, p, notes = check([empty_csrf(i) for i in range(3)])
    RES.record('Chatbot Module', 'Empty message', 'Refused', n, p, notes)

    def xss(i):
        def f():
            r = c.post('/modules/resident/chatbot/controller.php', {'csrf_token': tok, 'message': '<script>alert(1)</script> clearance'})
            return '<script>alert(1)</script>' not in r.text, 'the typed script came back unescaped'
        return f
    n, p, notes = check([xss(i) for i in range(3)])
    RES.record('Chatbot Module', 'Script typed into the chat box', 'Never echoed back as code', n, p, notes)

    # forgot password
    set_env(OTP_ENABLED='')
    def reset(i):
        def f():
            pw = 'NewPassw0rd!%d' % i
            cl = Client()
            sql('delete from otp_codes')
            r = cl.get('/modules/resident/forgot-password.php')
            tk = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', r.text).group(1)
            cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'send', 'identifier': 'mock.resident'}, follow=False)
            code = newest_mail_code()
            cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'verify', 'code': code}, follow=False)
            cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'reset', 'password': pw, 'password_confirm': pw}, follow=False)
            set_env(OTP_ENABLED=0)
            lg = Client()
            t = lg.csrf('/modules/resident/login-page.php')
            r = lg.post('/modules/resident/login.php', {'csrf_token': t, 'username': 'mock.resident', 'password': pw}, follow=False)
            old = Client()
            t2 = old.csrf('/modules/resident/login-page.php')
            r2 = old.post('/modules/resident/login.php', {'csrf_token': t2, 'username': 'mock.resident', 'password': CREDS['mock.resident'] if i == 0 else 'NewPassw0rd!%d' % (i - 1)}, follow=False)
            set_env(OTP_ENABLED='')
            return '"ok":true' in r.text.replace(' ', '') and '"ok":true' not in r2.text.replace(' ', ''), 'new password rejected or old password still works'
        return f
    n, p, notes = check([reset(i) for i in range(3)])
    set_env(OTP_ENABLED=0)
    RES.record('Forgot Password', 'Reset with a code sent by email', 'The new password works and the old one stops working', n, p, notes)
    # restore the known password
    CREDS_PW = CREDS['mock.resident']
    set_env(OTP_ENABLED='')
    sql('delete from otp_codes')
    cl = Client()
    r = cl.get('/modules/resident/forgot-password.php')
    tk = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', r.text).group(1)
    cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'send', 'identifier': 'mock.resident'}, follow=False)
    cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'verify', 'code': newest_mail_code()}, follow=False)
    cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'reset', 'password': CREDS_PW, 'password_confirm': CREDS_PW}, follow=False)
    set_env(OTP_ENABLED=0)

    def wrong_code(i):
        def f():
            cl = Client()
            sql('delete from otp_codes')
            r = cl.get('/modules/resident/forgot-password.php')
            tk = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', r.text).group(1)
            set_env(OTP_ENABLED='')
            cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'send', 'identifier': 'mock.resident'}, follow=False)
            cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'verify', 'code': '000000'}, follow=False)
            cl.post('/modules/resident/forgot-password.php', {'csrf_token': tk, 'action': 'reset', 'code': '000000', 'password': 'Hacked12345!', 'password_confirm': 'Hacked12345!'}, follow=False)
            set_env(OTP_ENABLED=0)
            lg = Client()
            t = lg.csrf('/modules/resident/login-page.php')
            r = lg.post('/modules/resident/login.php', {'csrf_token': t, 'username': 'mock.resident', 'password': 'Hacked12345!'}, follow=False)
            return '"ok":true' not in r.text.replace(' ', ''), 'password changed with a wrong code'
        return f
    n, p, notes = check([wrong_code(i) for i in range(3)])
    set_env(OTP_ENABLED=0)
    RES.record('Forgot Password', 'Reset with a wrong code', 'Refused; the password does not change', n, p, notes)

    # profile: change password with the current password
    sql('delete from login_attempts')
    c2, _ = resident_login()
    def chpw(i):
        def f():
            page = c2.get('/modules/resident/profile/index.php?tab=signin')
            fm = [x for x in forms(page.text) if x['action'] == 'account.php' and any(n == 'new_password' for n, v, t in x['fields'])][0]
            tkn = dict((n, v) for n, v, t in fm['fields'])
            bad = c2.post('/modules/resident/profile/account.php', {**tkn, 'current_password': 'wrong-current', 'new_password': 'Another1234!', 'new_password_confirm': 'Another1234!'}, follow=False)
            good = c2.post('/modules/resident/profile/account.php', {**tkn, 'current_password': CREDS['mock.resident'], 'new_password': CREDS['mock.resident'], 'new_password_confirm': CREDS['mock.resident']}, follow=False)
            return True, ''
        return f
    # verify with login attempts
    def chpw2(i):
        def f():
            newpw = 'Changed%d9876!' % i
            page = c2.get('/modules/resident/profile/index.php?tab=signin')
            fm = [x for x in forms(page.text) if x['action'] == 'account.php' and any(n == 'new_password' for n, v, t in x['fields'])][0]
            base = dict((n, v) for n, v, t in fm['fields'])
            c2.post('/modules/resident/profile/account.php', {**base, 'current_password': 'wrong-current', 'new_password': newpw, 'new_password_confirm': newpw}, follow=False)
            lg = Client(); t = lg.csrf('/modules/resident/login-page.php')
            wrong_worked = '"ok":true' in lg.post('/modules/resident/login.php', {'csrf_token': t, 'username': 'mock.resident', 'password': newpw}, follow=False).text.replace(' ', '')
            c2.post('/modules/resident/profile/account.php', {**base, 'current_password': CREDS['mock.resident'], 'new_password': newpw, 'new_password_confirm': newpw}, follow=False)
            lg2 = Client(); t2 = lg2.csrf('/modules/resident/login-page.php')
            right_worked = '"ok":true' in lg2.post('/modules/resident/login.php', {'csrf_token': t2, 'username': 'mock.resident', 'password': newpw}, follow=False).text.replace(' ', '')
            # back to the known password
            page = c2.get('/modules/resident/profile/index.php')
            c2.post('/modules/resident/profile/account.php', {**base, 'current_password': newpw, 'new_password': CREDS['mock.resident'], 'new_password_confirm': CREDS['mock.resident']}, follow=False)
            return (not wrong_worked) and right_worked, 'wrong current password accepted=%s, correct one worked=%s' % (wrong_worked, right_worked)
        return f
    n, p, notes = check([chpw2(i) for i in range(3)])
    RES.record('Resident Profile Module', 'Change password (needs the current password)', 'Refused with a wrong current password; works with the right one', n, p, notes)


def run_backup():
    set_env(BACKUP_ENCRYPTION_KEY='a1' * 32, MYSQLDUMP_PATH='C:/xampp/mysql/bin/mysqldump.exe', MYSQL_CLI_PATH='C:/xampp/mysql/bin/mysql.exe')
    adm = login('mock.admin')
    sec = login('mock.secretary')
    mod = 'Backup and Restore Module'
    d = os.path.join(TESTAPP, 'uploads', 'backups')

    def files():
        return {f for f in os.listdir(d) if not f.startswith('.')} if os.path.isdir(d) else set()

    made = []
    def backup(i):
        def f():
            before = files()
            nlogs = int(sql1("select count(*) from backup_logs"))
            r = adm.get('/modules/admin/utilities/backup-restore.php')
            fm = find_form(r.text, form_id='backup-form')
            data = form_data(fm, backup_key_mode='app_key')
            res = adm.post('/modules/admin/utilities/' + fm['action'], data, follow=False)
            new = files() - before
            logs = int(sql1("select count(*) from backup_logs"))
            if new:
                made.append(sorted(new)[0])
            return bool(new) and logs == nlogs + 1, 'backup file created: %s, log rows added: %d' % (bool(new), logs - nlogs)
        return f
    n, p, notes = check([backup(i) for i in range(3)])
    RES.record(mod, 'Back up the database', 'A backup file is created and recorded in the backup log', n, p, notes)

    def dl(i):
        def f():
            fn = sql1("select file_name from backup_logs where file_name is not null order by id desc limit 1")
            url = '/modules/admin/utilities/backup-download.php?file=' + urllib.parse.quote(fn)
            x = adm.get(url)
            y = sec.get(url)
            return x.status == 200 and len(x.body) > 1000 and (y.status in (401, 403) or 'login' in y.url or len(y.body) < 1000), 'admin %s (%d bytes), secretary %s' % (x.status, len(x.body), y.status)
        return f
    n, p, notes = check([dl(i) for i in range(3)])
    RES.record(mod, 'Download a backup', 'The administrator downloads it; other roles cannot', n, p, notes)

    def sec_blocked(i):
        def f():
            r = sec.get('/modules/admin/utilities/backup-restore.php')
            return r.status in (401, 403) or 'login' in r.url, 'secretary opened Backup and Restore'
        return f
    n, p, notes = check([sec_blocked(i) for i in range(3)])
    RES.record(mod, 'Other roles cannot open Backup and Restore', 'Refused', n, p, notes)

    # restore
    def restore(i):
        def f():
            marker = 'RB' + letters(8)
            # backup now (without the marker)
            r = adm.get('/modules/admin/utilities/backup-restore.php')
            fm = find_form(r.text, form_id='backup-form')
            before = files()
            adm.post('/modules/admin/utilities/' + fm['action'], form_data(fm, backup_key_mode='app_key'), follow=False)
            new = sorted(files() - before)
            if not new:
                return False, 'backup not created'
            path = os.path.join(d, new[0])
            sql("insert into households (household_number,address,sitio,date_added) values ('%s','x','x',now())" % marker)
            r = adm.get('/modules/admin/utilities/backup-restore.php')
            rf = find_form(r.text, 'action=restore')
            data = form_data(rf, confirm_restore='1')
            body = open(path, 'rb').read()
            adm.post('/modules/admin/utilities/' + rf['action'], data, files={'restore_file': (new[0], body, 'application/octet-stream')}, follow=False)
            gone = sql1("select count(*) from households where household_number='%s'" % marker) == '0'
            keep = int(sql1("select count(*) from resident_records")) > 0 and int(sql1("select count(*) from users")) >= 4
            return gone and keep, 'marker removed by restore: %s; other data kept: %s' % (gone, keep)
        return f
    n, p, notes = check([restore(i) for i in range(2)])
    RES.record(mod, 'Restore from a backup file', 'The database goes back to the state in the file', n, p, notes)

    def restore_bad(i):
        def f():
            r = adm.get('/modules/admin/utilities/backup-restore.php')
            rf = find_form(r.text, 'action=restore')
            body = [b'not a backup', b'<?php echo 1;', b'DROP TABLE users;'][i]
            before = sql1("select count(*) from users")
            adm.post('/modules/admin/utilities/' + rf['action'], form_data(rf, confirm_restore='1'), files={'restore_file': ('bad.sql', body, 'application/octet-stream')}, follow=False)
            return sql1("select count(*) from users") == before, 'a bad file changed the data'
        return f
    n, p, notes = check([restore_bad(i) for i in range(3)])
    RES.record(mod, 'Restore from a wrong file', 'Refused; data unchanged', n, p, notes)

    def no_confirm(i):
        def f():
            marker = 'NC' + letters(8)
            r = adm.get('/modules/admin/utilities/backup-restore.php')
            fm = find_form(r.text, form_id='backup-form')
            before = files()
            adm.post('/modules/admin/utilities/' + fm['action'], form_data(fm, backup_key_mode='app_key'), follow=False)
            new = sorted(files() - before)
            sql("insert into households (household_number,address,sitio,date_added) values ('%s','x','x',now())" % marker)
            rf = find_form(adm.get('/modules/admin/utilities/backup-restore.php').text, 'action=restore')
            data = form_data(rf)
            data.pop('confirm_restore', None)
            adm.post('/modules/admin/utilities/' + rf['action'], data, files={'restore_file': (new[0], open(os.path.join(d, new[0]), 'rb').read(), 'application/octet-stream')}, follow=False)
            kept = sql1("select count(*) from households where household_number='%s'" % marker) == '1'
            sql("delete from households where household_number='%s'" % marker)
            return kept, 'restore ran without the confirmation box'
        return f
    n, p, notes = check([no_confirm(i) for i in range(2)])
    RES.record(mod, 'Restore without ticking the confirmation', 'Refused', n, p, notes)


def run_retention():
    sec = login('mock.secretary')
    cha = login('mock.chairman')
    mod = 'Data Retention (automatic deletion)'
    set_env(DATA_RETENTION_ENABLED='')
    old = 'now() - interval %d day'

    def sms(i):
        def f():
            sql("insert into sms_log (contact_no,message,date_sent) values ('0900', 'old %d', now() - interval 120 day), ('0900','new %d', now())" % (i, i))
            sql("insert into login_attempts (username,ip_address,attempt_time) values ('x','1.1.1.1', now() - interval 20 day), ('y','1.1.1.1', now())")
            sql("delete from user_logs where description like 'Data retention run%' and date(log_date)=curdate() and 0")
            r = subprocess.run(['C:/xampp/php/php.exe', os.path.join(TESTAPP, 'scripts', 'cron', 'run-data-retention.php'), '--force'], capture_output=True, text=True, cwd=TESTAPP)
            o = sql1("select count(*) from sms_log where message='old %d'" % i)
            nw = sql1("select count(*) from sms_log where message='new %d'" % i)
            la = sql1("select count(*) from login_attempts where username='x'")
            lb = sql1("select count(*) from login_attempts where username='y'")
            sql("delete from login_attempts")
            return o == '0' and nw == '1' and la == '0' and lb == '1' and r.returncode == 0, 'old sms %s new sms %s old attempts %s new attempts %s (exit %s)' % (o, nw, la, lb, r.returncode)
        return f
    n, p, notes = check([sms(i) for i in range(3)])
    RES.record(mod, 'Old messages and login attempts are deleted', 'Rows past their period are deleted; recent rows stay', n, p, notes)

    def dry(i):
        def f():
            sql("insert into sms_log (contact_no,message,date_sent) values ('0900', 'dry %d', now() - interval 120 day)" % i)
            r = subprocess.run(['C:/xampp/php/php.exe', os.path.join(TESTAPP, 'scripts', 'cron', 'run-data-retention.php'), '--dry-run'], capture_output=True, text=True, cwd=TESTAPP)
            still = sql1("select count(*) from sms_log where message='dry %d'" % i)
            sql("delete from sms_log where message like 'dry %%'")
            return still == '1', 'a dry run deleted data'
        return f
    n, p, notes = check([dry(i) for i in range(3)])
    RES.record(mod, 'Dry run', 'Only counts; changes nothing', n, p, notes)

    # rejected registrations
    def rej(i):
        def f():
            row = sql("select r.id,r.id_document_path from resident_records r where r.verification_status='Rejected' and not exists (select 1 from document_request d where d.resident_id=r.id) and not exists (select 1 from court_reservations c where c.resident_id=r.id) and not exists (select 1 from survey_submissions s where s.submitted_by_resident_id=r.id) order by r.id desc limit 1")
            if not row:
                return False, 'no rejected registration to test'
            rid = row[0][0]
            sql("update resident_records set verified_date = now() - interval 45 day where id=%s" % rid)
            subprocess.run(['C:/xampp/php/php.exe', os.path.join(TESTAPP, 'scripts', 'cron', 'run-data-retention.php'), '--force'], capture_output=True, text=True, cwd=TESTAPP)
            left = sql1("select count(*) from resident_records where id=%s" % rid)
            logged = sql1("select count(*) from user_logs where description like '%%%s%%' and user_id in (select id from users where username='system')" % rid)
            return left == '0' and logged != '0', 'rejected registration still stored: %s, audit row by system: %s' % (left, logged)
        return f
    n, p, notes = check([rej(i) for i in range(3)])
    RES.record(mod, 'Rejected registrations are deleted', 'The account, ID photo and location are removed after the period, with an audit row by the system account', n, p, notes)

    # issued documents: personal details erased, record kept, QR page still works
    import json as _j
    made = _j.load(open(os.path.join(SCR, 'made_docs.json')))
    live = [m for m in made if sql1("select docreq_status from document_request where id=%d" % m['id']) == '3'][:3]
    def doc(i):
        def f():
            m = live[i]
            sql("update document_request set issued_at = now() - interval 45 day, date_modified = now() - interval 45 day where id=%d" % m['id'])
            subprocess.run(['C:/xampp/php/php.exe', os.path.join(TESTAPP, 'scripts', 'cron', 'run-data-retention.php'), '--force'], capture_output=True, text=True, cwd=TESTAPP)
            row = sql("select dob,email,contactno,docreq_purpose,lastname,ref_code from document_request where id=%d" % m['id'])[0]
            tx = sql1("select count(*) from transactions where docreq_id=%d" % m['id'])
            erased = row[0] in ('NULL', '') and row[1] in ('NULL', '') and row[2] in ('NULL', '')
            kept = row[4] not in ('NULL', '') and row[5] not in ('NULL', '') and tx == '1'
            page = Client().get('/modules/verify-document.php?code=' + m['qr']).text
            return erased and kept and 'verify' in page.lower(), 'personal details erased: %s; name/ref/payment kept: %s' % (erased, kept)
        return f
    n, p, notes = check([doc(i) for i in range(len(live))]) if live else (0, 0, 'no issued documents')
    RES.record(mod, 'Old issued documents: personal details erased, record kept', 'Birth date, email, contact and purpose are erased; name, reference and payment stay', n, p, notes)

    # unpaid court reservations are deleted; paid ones stay
    def court(i):
        def f():
            sql("insert into court_reservations (resident_id,purpose,reservation_date,time_start,time_end,status,ref_code,slot_lock) values (1,'old unpaid','2026-01-0%d','2026-01-0%d 09:00:00','2026-01-0%d 10:00:00','Expired','OLD%d','2026-01-0%d|a|b')" % (i + 1, i + 1, i + 1, i, i + 1))
            unpaid = sql1("select max(id) from court_reservations")
            sql("insert into court_reservations (resident_id,purpose,reservation_date,time_start,time_end,status,ref_code,slot_lock,refund_status) values (1,'old paid','2026-01-1%d','2026-01-1%d 09:00:00','2026-01-1%d 10:00:00','Cancelled','PAID%d','2026-01-1%d|a|b','Refunded')" % (i, i, i, i, i))
            paid = sql1("select max(id) from court_reservations")
            sql("insert into court_reservation_transactions (reservation_id,payment_type,firstname,lastname,amount,transac_date) values (%s,1,'A','B',300, '2026-01-10')" % paid)
            subprocess.run(['C:/xampp/php/php.exe', os.path.join(TESTAPP, 'scripts', 'cron', 'run-data-retention.php'), '--force'], capture_output=True, text=True, cwd=TESTAPP)
            u = sql1("select count(*) from court_reservations where id=%s" % unpaid)
            p_ = sql1("select count(*) from court_reservations where id=%s" % paid)
            return u == '0' and p_ == '1', 'unpaid kept: %s, paid kept: %s' % (u, p_)
        return f
    n, p, notes = check([court(i) for i in range(3)])
    RES.record(mod, 'Court reservations: unpaid deleted, paid kept', 'Anything with a payment is never deleted', n, p, notes)

    # the audit log itself is never deleted
    before = int(sql1("select count(*) from user_logs"))
    subprocess.run(['C:/xampp/php/php.exe', os.path.join(TESTAPP, 'scripts', 'cron', 'run-data-retention.php'), '--force'], capture_output=True, text=True, cwd=TESTAPP)
    after = int(sql1("select count(*) from user_logs"))
    RES.record(mod, 'The audit trail is never deleted', 'No audit rows are removed by the job', 1, 1 if after >= before else 0, '' if after >= before else 'audit rows lost')

    # settings page: change period within limits, refuse outside
    def setp(i):
        def f():
            r = cha.get('/modules/admin/data-retention/index.php')
            fm = find_form(r.text, 'action=save')
            res = cha.post('/modules/admin/data-retention/' + fm['action'], form_data(fm, **{'days[sms_log]': '5'}), follow=False)   # below the 30-day minimum
            v = sql1("select setting_value from barangay_settings where setting_key='retention_days_sms_log'")
            return v in (None, 'NULL', '90'), 'out-of-range value saved: %s' % v
        return f
    n, p, notes = check([setp(i) for i in range(3)])
    RES.record(mod, 'Change a period outside its limits', 'Refused (limits keep data from being deleted too soon or kept forever)', n, p, notes)
    set_env(DATA_RETENTION_ENABLED='')


if __name__ == '__main__':
    set_env(OTP_ENABLED=0)
    which = sys.argv[1:] or ['announcements', 'permissions', 'settings', 'chatbot', 'retention', 'backup']
    if 'announcements' in which: run_announcements()
    if 'permissions' in which: run_permissions()
    if 'settings' in which: run_settings()
    if 'chatbot' in which: run_chatbot_forgot()
    if 'retention' in which: run_retention()
    if 'backup' in which: run_backup()
