"""Module tests for Dispute Settlement, Blotter Reasons, the FAQ page and the resident profile (preferences, email change)."""
import sys, re, random
from tl import *
from suite_crud import RES, letters, listed, login, N, crud
from suite_resident import resident_login

PROFILE = '/modules/resident/profile/index.php'
PROFILE_NOTIFY = PROFILE + '?tab=notifications'
PROFILE_SIGNIN = PROFILE + '?tab=signin'
REFUSED = (401, 403)


def refused(r):
    return r.status in REFUSED or 'login' in r.url


def run():
    set_env(OTP_ENABLED=0)
    sec = login('mock.secretary')
    cha = login('mock.chairman')
    bhw = login('mock.bhw')

    # ------------------------------------------------------------------ Dispute Settlement Records
    MOD = 'Dispute Settlement Records'
    base = '/modules/admin/dispute-settlements/'

    def d_add(key, i):
        return dict(complainant_firstname=letters(5), complainant_lastname=letters(6), complainee_firstname=letters(5), complainee_lastname=letters(6),
                    dispute_title=key, dispute_desc='Boundary fence dispute %d' % i, status='Scheduled', date_filed='2026-10-0%d' % (i % 9 + 1))

    def d_edit(key, i):
        return dict(dispute_desc='Updated description ' + letters(4), status='Active')

    def d_check(rid, i):
        return 'Updated description' in (sql1('select dispute_desc from dispute_settlements where id=%d' % rid) or '')

    crud(MOD, sec, base, 'dispute_settlements', 'dispute_title', d_add, d_edit, d_check)

    def d_status(i):
        def f():
            key = letters(8)
            r = sec.get(base + 'form.php')
            fm = find_form(r.text, 'action=add')
            sec.post(base + fm['action'], form_data(fm, **dict(d_add(key, i), status='Settled')), follow=False)
            default = listed(sec.get(base + 'index.php?q=' + key).text, key)
            settled = listed(sec.get(base + 'index.php?q=%s&status=Settled' % key).text, key)
            return (not default) and settled, 'default list shows settled=%s, Settled filter shows=%s' % (default, settled)
        return f
    n, p, notes = check([d_status(i) for i in range(5)])
    RES.record(MOD, 'Status filter (open cases by default)', 'A settled case is listed only when the Settled status is chosen', n, p, notes)

    def d_required(i):
        def f():
            before = sql1('select count(*) from dispute_settlements')
            r = sec.get(base + 'form.php')
            fm = find_form(r.text, 'action=add')
            blank = [dict(d_add(letters(8), i), dispute_title=''), dict(d_add(letters(8), i), dispute_desc=''), dict(d_add(letters(8), i), complainant_firstname=''),
                     dict(d_add(letters(8), i), date_filed='')][i % 4]
            sec.post(base + fm['action'], form_data(fm, **blank), follow=False)
            return sql1('select count(*) from dispute_settlements') == before, 'a case with a missing required field was saved'
        return f
    n, p, notes = check([d_required(i) for i in range(8)])
    RES.record(MOD, 'Required fields', 'A case with a missing title, description, name or date is not saved', n, p, notes)

    def d_access(i):
        def f():
            who, ok_expected = [(cha, True), (sec, True), (bhw, False), (bhw, False)][i % 4]
            r = who.get(base + 'index.php')
            f2 = who.get(base + 'form.php')
            allowed = r.status == 200 and not refused(r) and f2.status == 200 and not refused(f2)
            return allowed == ok_expected, 'allowed=%s expected=%s' % (allowed, ok_expected)
        return f
    n, p, notes = check([d_access(i) for i in range(8)])
    RES.record(MOD, 'Access by role', 'The Chairman and the Secretary open it; the Health Worker is refused', n, p, notes)

    # ------------------------------------------------------------------ Blotter Reasons
    MOD = 'Blotter Reasons Module'
    base = '/modules/admin/blotter-reasons/'

    def r_add(key, i):
        return dict(label=key, sort_order=str(500 + i))

    def r_edit(key, i):
        return dict(sort_order='900')

    def r_check(rid, i):
        return sql1('select sort_order from blotter_reasons where id=%d' % rid) == '900'

    made = crud(MOD, sec, base, 'blotter_reasons', 'label', r_add, r_edit, r_check)

    def new_reason(label):
        r = sec.get(base + 'form.php')
        fm = find_form(r.text, 'action=add')
        sec.post(base + fm['action'], form_data(fm, label=label, sort_order='700'), follow=False)
        return sql1("select id from blotter_reasons where label='%s' and archive is null" % label)

    def archive_reason(rid):
        tok = sec.csrf(base + 'index.php')
        sec.post(base + 'controller.php?action=archive&id=%s' % rid, {'csrf_token': tok}, follow=False)

    def offered(label):
        page = sec.get('/modules/admin/blotters/form.php').text
        return re.search(r'<option[^>]*>\s*' + re.escape(label) + r'\s*</option>', page) is not None

    def r_offer(i):
        def f():
            label = letters(9)
            rid = new_reason(label)
            if not rid:
                return False, 'reason not added'
            before = offered(label)
            archive_reason(rid)
            after = offered(label)
            return before and not after, 'offered after adding=%s, after archiving=%s' % (before, after)
        return f
    n, p, notes = check([r_offer(i) for i in range(5)])
    RES.record(MOD, 'Reason offered when filing a blotter', 'A new reason appears in the blotter form and an archived one does not', n, p, notes)

    def r_keep(i):
        def f():
            label = letters(9)
            rid = new_reason(label)
            if not rid:
                return False, 'reason not added'
            r = sec.get('/modules/admin/blotters/form.php')
            fm = find_form(r.text, 'action=add')
            sec.post('/modules/admin/blotters/' + fm['action'], form_data(
                fm, blotter_owner_firstname=letters(5), blotter_owner_lastname=letters(6), blotter_to_firstname=letters(5), blotter_to_lastname=letters(6),
                reason_choice=rid, blotter_desc='Noise complaint', date_filed='2026-10-05'), follow=False)
            saved = sql1("select blotter_title from blotters where reason_id=%s and archive is null order by id desc limit 1" % rid)
            archive_reason(rid)
            still = sql1("select blotter_title from blotters where reason_id=%s and archive is null order by id desc limit 1" % rid)
            return saved == label and still == label, 'title saved=%r after archiving the reason=%r' % (saved, still)
        return f
    n, p, notes = check([r_keep(i) for i in range(5)])
    RES.record(MOD, 'Filed blotter keeps its reason', 'A blotter keeps the reason it was filed with after the reason is archived', n, p, notes)

    def r_access(i):
        def f():
            who, ok_expected = [(cha, True), (sec, True), (bhw, False), (bhw, False)][i % 4]
            r = who.get(base + 'index.php')
            allowed = r.status == 200 and not refused(r)
            return allowed == ok_expected, 'allowed=%s expected=%s' % (allowed, ok_expected)
        return f
    n, p, notes = check([r_access(i) for i in range(8)])
    RES.record(MOD, 'Access by role', 'The Chairman and the Secretary open it; the Health Worker is refused', n, p, notes)

    # ------------------------------------------------------------------ FAQ page
    MOD = 'FAQ Page'
    faq = '/modules/resident/faq.php'

    def faq_open(i):
        def f():
            r = Client().get(faq)
            items = len(re.findall(r'<details class="faq-item"', r.text))
            return r.status == 200 and 'Frequently Asked Questions' in r.text and items >= 10 and 'faq-filter' in r.text, 'status %s, %d questions' % (r.status, items)
        return f
    n, p, notes = check([faq_open(i) for i in range(5)])
    RES.record(MOD, 'Open the FAQ without logging in', 'The page opens for a visitor with its groups of questions and the search box', n, p, notes)

    def faq_live(i):
        def f():
            phone = '(043) 555-%04d' % random.randint(0, 9999)
            old = sql1("select setting_value from barangay_settings where setting_key='contact_phone'")
            sql("update barangay_settings set setting_value='%s' where setting_key='contact_phone'" % phone)
            try:
                shown = phone in Client().get(faq).text
            finally:
                sql("update barangay_settings set setting_value='%s' where setting_key='contact_phone'" % (old or '').replace("'", "''"))
            return shown, 'the new phone number is not on the FAQ page'
        return f
    n, p, notes = check([faq_live(i) for i in range(5)])
    RES.record(MOD, 'Answers use the live settings', 'A changed setting (the hall phone number) appears in the answers', n, p, notes)

    def faq_links(i):
        def f():
            text = Client().get(faq).text
            links = sorted(set(re.findall(r'href="(/[^"#?]*modules/resident/[^"#?]+\.php)', text)))
            if not links:
                return False, 'no links in the answers'
            bad = []
            for l in links:
                r = Client().get(l)
                if r.status >= 400:
                    bad.append('%s %d' % (l, r.status))
            return not bad, 'broken: ' + ', '.join(bad)
        return f
    n, p, notes = check([faq_links(i) for i in range(3)])
    RES.record(MOD, 'Links in the answers open real pages', 'Every page that an answer links to opens', n, p, notes)

    def faq_ld(i):
        def f():
            text = Client().get(faq).text
            return '"@type":"FAQPage"' in text.replace(' ', '') or '"@type": "FAQPage"' in text, 'no FAQPage data'
        return f
    n, p, notes = check([faq_ld(i) for i in range(3)])
    RES.record(MOD, 'Structured data for search engines', 'The page carries FAQPage data', n, p, notes)

    # ------------------------------------------------------------------ Resident Profile
    MOD = 'Resident Profile Module'
    sql('delete from login_attempts')

    def prof_view(i):
        def f():
            c, _ = resident_login()
            r = c.get(PROFILE)
            prefs = c.get(PROFILE_NOTIFY)
            row = sql("select firstname, lastname, username from resident_records where id=1")[0]
            ok = (r.status == 200 and 'My Details' in r.text and row[2] in r.text and row[0] in r.text and row[1] in r.text
                  and prefs.status == 200 and 'notification preferences' in prefs.text.lower())
            return ok, 'profile does not show the account'
        return f
    n, p, notes = check([prof_view(i) for i in range(5)])
    RES.record(MOD, 'View account info', 'The profile shows the record of the resident and the preferences', n, p, notes)

    combos = [(1, 1, 1, 1), (0, 0, 0, 0), (1, 0, 1, 0), (0, 1, 0, 1), (1, 1, 0, 0)]
    names = ('notify_document_requests', 'notify_court_reservations', 'notify_announcements', 'notify_announcements_email')

    def prof_prefs(i):
        def f():
            c, _ = resident_login()
            page = c.get(PROFILE_NOTIFY)
            fm = [x for x in forms(page.text) if x['action'] == 'controller.php' and any(n == 'notify_document_requests' for n, v, t in x['fields'])][0]
            data = {'csrf_token': dict((n, v) for n, v, t in fm['fields'])['csrf_token']}
            for nm, on in zip(names, combos[i]):
                if on:
                    data[nm] = '1'
            c.post('/modules/resident/profile/controller.php', data, follow=False)
            got = tuple(int(v) for v in sql('select %s from resident_records where id=1' % ', '.join(names))[0])
            return got == combos[i], 'saved %s expected %s' % (got, combos[i])
        return f
    n, p, notes = check([prof_prefs(i) for i in range(5)])
    RES.record(MOD, 'Notification preferences', 'The ticked boxes are saved and the unticked ones are cleared', n, p, notes)
    sql('update resident_records set notify_document_requests=1, notify_court_reservations=1, notify_announcements=0, notify_announcements_email=0 where id=1')

    def mail_count():
        d = os.path.join(TESTAPP, 'uploads', 'mail-preview')
        return len([x for x in os.listdir(d) if not x.startswith('.')]) if os.path.isdir(d) else 0

    def email_form(page, action):
        for x in forms(page.text):
            if x['action'] == 'account.php' and any(n == 'action' and v == action for n, v, t in x['fields']):
                return x
        return None

    def fresh():
        # the resend wait (60 seconds) and the hourly limits are real; each run starts without them
        sql('delete from otp_codes')
        sql('delete from login_attempts')

    def prof_email(i):
        def f():
            fresh()
            c, _ = resident_login()
            orig = sql1('select email from resident_records where id=1')
            new = 'changed%s@example.com' % letters(6).lower()
            try:
                page = c.get(PROFILE_SIGNIN)
                send = email_form(page, 'email_send')
                if not send:
                    return False, 'no change-email form'
                n0 = mail_count()
                c.post('/modules/resident/profile/account.php', form_data(send, current_password='wrong-current', new_email=new), follow=False)
                refused_pw = mail_count() == n0
                c.post('/modules/resident/profile/account.php', form_data(send, current_password=CREDS['mock.resident'], new_email=new), follow=False)
                sent = mail_count() == n0 + 1
                code = newest_mail_code()
                page = c.get(PROFILE_SIGNIN)
                ver = email_form(page, 'email_verify')
                if not ver:
                    return False, 'no code form after sending'
                c.post('/modules/resident/profile/account.php', form_data(ver, code='000000' if code != '000000' else '111111'), follow=False)
                wrong_ok = sql1('select email from resident_records where id=1') == orig
                page = c.get(PROFILE_SIGNIN)
                ver = email_form(page, 'email_verify')
                c.post('/modules/resident/profile/account.php', form_data(ver, code=code), follow=False)
                changed = sql1('select email from resident_records where id=1') == new
                return refused_pw and sent and wrong_ok and changed, 'wrong password refused=%s, code sent=%s, wrong code refused=%s, changed=%s' % (refused_pw, sent, wrong_ok, changed)
            finally:
                sql("update resident_records set email='%s' where id=1" % orig)
        return f
    n, p, notes = check([prof_email(i) for i in range(3)])
    RES.record(MOD, 'Change email (current password and a code)', 'The email changes only after the current password and the code sent to the new address', n, p, notes)

    def prof_throttle(i):
        def f():
            fresh()
            c, _ = resident_login()
            orig = sql1('select email from resident_records where id=1')
            page = c.get(PROFILE_SIGNIN)
            send = email_form(page, 'email_send')
            n0 = mail_count()
            c.post('/modules/resident/profile/account.php', form_data(send, current_password=CREDS['mock.resident'], new_email='wait%s@example.com' % letters(6).lower()), follow=False)
            first = mail_count() == n0 + 1
            page = c.get(PROFILE_SIGNIN)
            send = email_form(page, 'email_send') or send
            r = c.post('/modules/resident/profile/account.php', form_data(send, current_password=CREDS['mock.resident'], new_email='wait%s@example.com' % letters(6).lower()))
            second_blocked = mail_count() == n0 + 1 and 'Please wait' in re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', r.text)))
            return first and second_blocked and sql1('select email from resident_records where id=1') == orig, 'first sent=%s, second refused with a wait=%s' % (first, second_blocked)
        return f
    n, p, notes = check([prof_throttle(i) for i in range(3)])
    RES.record(MOD, 'Wait between codes', 'A second code within a minute is refused and no second email goes out', n, p, notes)

    def prof_cancel(i):
        def f():
            fresh()
            c, _ = resident_login()
            orig = sql1('select email from resident_records where id=1')
            page = c.get(PROFILE_SIGNIN)
            send = email_form(page, 'email_send')
            c.post('/modules/resident/profile/account.php', form_data(send, current_password=CREDS['mock.resident'], new_email='cancel%s@example.com' % letters(6).lower()), follow=False)
            page = c.get(PROFILE_SIGNIN)
            canc = email_form(page, 'email_cancel')
            if not canc:
                return False, 'no cancel button'
            c.post('/modules/resident/profile/account.php', form_data(canc), follow=False)
            page = c.get(PROFILE_SIGNIN)
            back = email_form(page, 'email_verify') is None and email_form(page, 'email_send') is not None
            return back and sql1('select email from resident_records where id=1') == orig, 'cancel did not return to the first step'
        return f
    n, p, notes = check([prof_cancel(i) for i in range(3)])
    RES.record(MOD, 'Cancel an email change', 'Cancelling returns to the first step and keeps the old email', n, p, notes)

    def prof_login_needed(i):
        def f():
            r = Client().get(PROFILE)
            return refused(r) or 'login' in r.url or r.status in (302, 401, 403), 'profile opened without login (status %s)' % r.status
        return f
    n, p, notes = check([prof_login_needed(i) for i in range(3)])
    RES.record(MOD, 'Needs a login', 'A visitor who is not logged in cannot open the profile', n, p, notes)

    # ------------------------------------------------------------------ Undo after archive
    sec = login('mock.secretary')
    base = '/modules/admin/dispute-settlements/'

    def undo_run(i):
        def f():
            key = letters(8)
            r = sec.get(base + 'form.php')
            form = find_form(r.text, 'action=add')
            sec.post(base + form['action'], form_data(form, **d_add(key, i)), follow=False)
            rid = sql1("select id from dispute_settlements where dispute_title='%s'" % key)
            page = sec.get(base + 'index.php')
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
            after = sec.post(base + 'controller.php?action=bulk_archive', {'csrf_token': tok, 'ids[]': [rid]})
            gone = sql1("select archive is not null from dispute_settlements where id=%s" % rid) == '1'
            offer = re.search(r'<form id="undo-offer"[^>]*action="([^"]+)".*?name="csrf_token"\s+value="([0-9a-f]+)".*?name="undo_token"\s+value="([0-9a-f]+)"', after.text, re.S)
            if not (gone and offer):
                return False, 'archived %s, undo offered %s' % (gone, bool(offer))
            data = {'csrf_token': offer.group(2), 'undo_token': offer.group(3)}
            sec.post(offer.group(1).replace('&amp;', '&'), data, follow=False)
            back = sql1("select archive is null from dispute_settlements where id=%s" % rid) == '1'
            again = sec.post(offer.group(1).replace('&amp;', '&'), data, follow=False)
            sql("update dispute_settlements set archive=now() where id=%s" % rid)
            sec.post(offer.group(1).replace('&amp;', '&'), data, follow=False)
            reused = sql1("select archive is null from dispute_settlements where id=%s" % rid) == '1'
            return back and not reused, 'restored %s, second use restored again %s' % (back, reused)
        return f
    n, p, notes = check([undo_run(i) for i in range(3)])
    RES.record('Dispute Settlement Records', 'Undo an archive', 'The archived record comes back; the undo link works only once', n, p, notes)

if __name__ == '__main__':
    run()
