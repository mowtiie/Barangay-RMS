"""Resident Records extras: validation, weeding (deceased / moved out), list sorting and paging, bulk archive; Officials and Users validation."""
import sys, re, random
from tl import *
from suite_crud import RES, letters, listed, login, N

MOD = 'Resident Records Module'


def add_resident(sec, **over):
    """A valid resident inserted directly (Resident Records has no Add; residents come from Census Review or Walk-in)."""
    last = over.pop('lastname', None) or letters(8)
    base = dict(firstname=letters(6), lastname=last, email=last.lower() + '@example.com', contact_no='0917%07d' % random.randint(0, 9999999))
    base.update(over)
    sql("insert into resident_records (firstname, midname, lastname, dob, gender, civil_status, religion, nationality, pob_city, occupation, email, contact_no, sitio, house_no, vaccination_status, voter_status, date_added) "
        "values ('%s', 'M', '%s', '1990-05-15', 'Female', 'Single', 'Catholic', 'Filipino', 'Lian', 'Teacher', '%s', '%s', '%s', '1', 0, 'Not Registered', now())"
        % (base['firstname'], base['lastname'], base['email'], base['contact_no'], SITIOS[0]))
    row = sql("select id from resident_records where lastname='%s' and archive is null" % base['lastname'])
    return (int(row[0][0]) if row else None), base


def edit_resident(sec, rid, **over):
    sec.get('/modules/admin/residents/form.php?id=%d' % rid)   # drains a refused edit's values, which the form shows again once
    r = sec.get('/modules/admin/residents/form.php?id=%d' % rid)
    fm = find_form(r.text, 'action=edit')
    sec.post('/modules/admin/residents/' + fm['action'], form_data(fm, **over), follow=False)
    return sql("select lastname,email,contact_no,firstname,dob from resident_records where id=%d" % rid)[0]


def run():
    set_env(OTP_ENABLED=0)
    sec = login('mock.secretary')
    adm = login('mock.admin')

    # ---------------- validation (edit; there is no Add) ----------------
    cases = [
        ('digit in first name', dict(firstname='Ab1cd')), ('digit in last name', dict(lastname='Smith9')), ('symbol in last name', dict(lastname='Smith@')),
        ('invalid email', dict(email='not-an-email')), ('invalid contact number', dict(contact_no='12345')), ('letters in contact number', dict(contact_no='abcdefghijk')),
        ('birth date in the future', dict(dob='2090-01-01')), ('no first name', dict(firstname='')), ('no last name', dict(lastname='')),
    ]
    def bad(name, over):
        def f():
            rid, base = add_resident(sec)
            row = edit_resident(sec, rid, **over)
            same = row[0] == base['lastname'] and row[1] == base['email'] and row[2] == base['contact_no'] and row[3] == base['firstname'] and row[4] == '1990-05-15'
            good = edit_resident(sec, rid, firstname='Valid' + letters(4))[3].startswith('Valid')   # a valid edit of the same record still saves
            return same and good, '%s was accepted: %s' % (name, row) if not same else 'a valid edit was refused too'
        return f
    n, p, notes = check([bad(nm, ov) for nm, ov in cases for _ in range(2)])
    RES.record(MOD, 'Edit with invalid details', 'Refused; the old values stay', n, p, notes)

    # duplicate email
    def dup_email(i):
        def f():
            _, first = add_resident(sec)
            rid, base = add_resident(sec)
            row = edit_resident(sec, rid, email=first['email'])
            good = edit_resident(sec, rid, email='ok' + base['email'])[1] == 'ok' + base['email']
            return row[1] == base['email'] and good, 'duplicate email accepted' if row[1] != base['email'] else 'a valid email change was refused too'
        return f
    n, p, notes = check([dup_email(i) for i in range(4)])
    RES.record(MOD, 'Edit to an email already used', 'Refused', n, p, notes)

    # ---------------- weeding ----------------
    made = []
    def dead(i):
        def f():
            rid, base = add_resident(sec)
            made.append((rid, base['lastname']))
            page = sec.get('/modules/admin/residents/status.php?id=%d' % rid)
            fm = find_form(page.text, 'set_status')
            sec.post('/modules/admin/residents/' + fm['action'], form_data(fm, new_status='Deceased', date_of_death='2026-09-%02d' % (i + 1), place_of_death='Lian', cause_of_death='Illness'), follow=False)
            st = sql1("select residency_status from resident_records where id=%d" % rid)
            lst = sec.get('/modules/admin/residents/index.php?q=%s' % base['lastname'])
            lst_d = sec.get('/modules/admin/residents/index.php?q=%s&status=Deceased' % base['lastname'])
            return st == 'Deceased' and not listed(lst.text, base['lastname']) and listed(lst_d.text, base['lastname']), 'status %s, shown in default list: %s' % (st, listed(lst.text, base['lastname']))
        return f
    n, p, notes = check([dead(i) for i in range(5)])
    RES.record(MOD, 'Mark a resident as deceased', 'Status becomes Deceased; the record stays but leaves the active list', n, p, notes)

    def dead_no_date(i):
        def f():
            rid, base = add_resident(sec)
            page = sec.get('/modules/admin/residents/status.php?id=%d' % rid)
            fm = find_form(page.text, 'set_status')
            sec.post('/modules/admin/residents/' + fm['action'], form_data(fm, new_status='Deceased', date_of_death=''), follow=False)
            return sql1("select residency_status from resident_records where id=%d" % rid) == 'Active', 'marked deceased without a date'
        return f
    n, p, notes = check([dead_no_date(i) for i in range(3)])
    RES.record(MOD, 'Mark as deceased without a date of death', 'Refused', n, p, notes)

    def moved(i):
        def f():
            rid, base = add_resident(sec)
            page = sec.get('/modules/admin/residents/status.php?id=%d' % rid)
            fm = find_form(page.text, 'set_status')
            sec.post('/modules/admin/residents/' + fm['action'], form_data(fm, new_status='Moved Out', moved_out_date='2026-09-10', moved_out_to='Nasugbu'), follow=False)
            st = sql1("select residency_status from resident_records where id=%d" % rid)
            # restore
            page = sec.get('/modules/admin/residents/status.php?id=%d' % rid)
            fm = find_form(page.text, 'set_status')
            sec.post('/modules/admin/residents/' + fm['action'], form_data(fm, new_status='Active'), follow=False)
            back = sql1("select residency_status from resident_records where id=%d" % rid)
            return st == 'Moved Out' and back == 'Active', 'moved-out status %s, restored status %s' % (st, back)
        return f
    n, p, notes = check([moved(i) for i in range(4)])
    RES.record(MOD, 'Mark as moved out, then restore to active', 'Status changes both ways', n, p, notes)

    # weeded residents cannot log in to the portal (use the demo resident's account)
    def weeded_login(i):
        def f():
            sql("update resident_records set residency_status='Deceased', date_of_death='2026-09-01' where id=1")
            c = Client()
            t = c.csrf('/modules/resident/login-page.php')
            sql('delete from login_attempts')
            r = c.post('/modules/resident/login.php', {'csrf_token': t, 'username': 'mock.resident', 'password': CREDS['mock.resident']}, follow=False)
            sql("update resident_records set residency_status='Active', date_of_death=null where id=1")
            return '"ok":true' not in r.text.replace(' ', ''), 'a deceased resident could log in'
        return f
    n, p, notes = check([weeded_login(i) for i in range(3)])
    RES.record(MOD, 'A deceased resident logs in to the portal', 'Refused', n, p, notes)

    # ---------------- sorting, paging, bulk archive ----------------
    for _ in range(25):
        add_resident(sec)
    def sort_run(i):
        def f():
            d = ['asc', 'desc'][i % 2]
            r = sec.get('/modules/admin/residents/index.php?sort=lastname&dir=%s' % d)
            names = re.findall(r'<td[^>]*>\s*([A-Za-z\-\' ]+?)\s*</td>', r.text)
            # last-name column values: take the cells that match known last names in the page order
            db = [x[0] for x in sql("select lastname from resident_records where archive is null and residency_status='Active' order by lastname %s limit 10" % d)]
            heads = [re.sub(r'<[^>]+>|\s+', ' ', h).strip() for h in re.findall(r'<th[^>]*>(.*?)</th>', r.text, flags=re.S)]
            li = next(k for k, h in enumerate(heads) if h.startswith('Last Name'))
            shown = []
            for row in re.findall(r'<tr[^>]*>(.*?)</tr>', r.text, flags=re.S):
                tds = re.findall(r'<td[^>]*>(.*?)</td>', row, flags=re.S)
                if len(tds) > li:
                    shown.append(re.sub(r'<[^>]+>|\s+', ' ', html.unescape(tds[li])).strip())
            ok = shown[:10] == db
            return ok, 'rows not in %s order by last name' % d
        return f
    n, p, notes = check([sort_run(i) for i in range(6)])
    RES.record(MOD, 'Sort by a column (ascending and descending)', 'The list is in the chosen order', n, p, notes)

    def page_run(i):
        def f():
            a = sec.get('/modules/admin/residents/index.php?page=1')
            b = sec.get('/modules/admin/residents/index.php?page=2')
            rows = lambda t: set(re.findall(r'<td[^>]*>\s*(\d+)\s*</td>', t))
            ra, rb = rows(a.text), rows(b.text)
            return bool(rb) and not (ra & rb), 'page 2 empty or repeats page 1'
        return f
    n, p, notes = check([page_run(i) for i in range(3)])
    RES.record(MOD, 'Paging', 'Page 2 shows different records than page 1', n, p, notes)

    def bulk(i):
        def f():
            ids = [add_resident(sec)[0] for _ in range(3)]
            page = sec.get('/modules/admin/residents/index.php')
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
            sec.post('/modules/admin/residents/controller.php?action=bulk_archive', {'csrf_token': tok, 'ids[]': [str(x) for x in ids]}, follow=False)
            left = sql1("select count(*) from resident_records where id in (%s) and archive is null" % ','.join(map(str, ids)))
            return left == '0', '%s of 3 still active' % left
        return f
    n, p, notes = check([bulk(i) for i in range(3)])
    RES.record(MOD, 'Archive several records at once', 'All selected records are archived', n, p, notes)

    # unauthorised changes
    bhw = login('mock.bhw')
    def direct_add(client, tok_page):
        def f():
            tok = client.csrf(tok_page)
            before = int(sql1("select count(*) from resident_records"))
            r = client.post('/modules/admin/residents/controller.php?action=add', {'csrf_token': tok, 'firstname': 'Hack', 'lastname': letters(7), 'dob': '1990-01-01'}, follow=False)
            return int(sql1("select count(*) from resident_records")) == before and r.status in (302, 400, 403), 'a resident record was added directly'
        return f
    n, p, notes = check([direct_add(bhw, '/modules/admin/survey-review/bhw-intake.php') for i in range(3)])
    RES.record(MOD, 'Health worker posts directly to add a resident', 'Refused (no permission)', n, p, notes)
    n, p, notes = check([direct_add(sec, '/modules/admin/residents/index.php') for i in range(3)])
    RES.record(MOD, 'Secretary posts directly to add a resident', 'Refused (Resident Records has no Add; residents come from Census Review or Walk-in Registration)', n, p, notes)

    def adm_arch(i):
        def f():
            tok = adm.csrf('/modules/admin/users/index.php')
            rid = sql1("select id from resident_records where archive is null order by id desc limit 1")
            r = adm.post('/modules/admin/residents/controller.php?action=archive&id=%s' % rid, {'csrf_token': tok}, follow=False)
            return sql1("select archive from resident_records where id=%s" % rid) in ('NULL', None), 'the administrator archived a resident record'
        return f
    n, p, notes = check([adm_arch(i) for i in range(3)])
    RES.record(MOD, 'Administrator posts directly to archive a resident', 'Refused (IT-only role)', n, p, notes)

    # ---------------- officials / users validation ----------------
    cha = login('mock.chairman')
    def off_bad(i):
        def f():
            r = cha.get('/modules/admin/officials/form.php')
            fm = find_form(r.text, 'action=add')
            before = int(sql1("select count(*) from officials_staffs"))
            bad = [dict(firstname='A1'), dict(lastname='Smith9'), dict(position=''), dict(start_term='1800'), dict(email='nope'), dict(contact_no='12')][i % 6]
            d = dict(firstname=letters(5), lastname=letters(7), position='Kagawad', start_term='2023', end_term='2026', dob='1980-01-01', pob_city='Lian', email=letters(6).lower() + '@example.com', contact_no='09171234567')
            d.update(bad)
            cha.post('/modules/admin/officials/' + fm['action'], form_data(fm, **d), follow=False)
            return int(sql1("select count(*) from officials_staffs")) == before, 'invalid official saved: %s' % list(bad)
        return f
    n, p, notes = check([off_bad(i) for i in range(6)])
    RES.record('Barangay Employee Records Module', 'Add with invalid details', 'Refused with a message; nothing saved', n, p, notes)

    def usr_bad(i):
        def f():
            r = adm.get('/modules/admin/users/form.php')
            fm = find_form(r.text, 'action=add')
            before = int(sql1("select count(*) from users"))
            key = letters(7).lower()
            d = dict(fname=letters(5), lname=letters(6), username=key, email=key + '@example.com', contact_no='09171234567', password='Passw0rd!xx', password_confirm='Passw0rd!xx', user_access='2')
            bad = [dict(password='short', password_confirm='short'), dict(password_confirm='Different123!'), dict(username='mock.admin'), dict(email='mock.admin@example.invalid'), dict(fname='A1'), dict(username='ab'), dict(email='nope'), dict(contact_no='12')][i % 8]
            d.update(bad)
            adm.post('/modules/admin/users/' + fm['action'], form_data(fm, **d), follow=False)
            return int(sql1("select count(*) from users")) == before, 'invalid user saved: %s' % list(bad)
        return f
    n, p, notes = check([usr_bad(i) for i in range(8)])
    RES.record('Staff Accounts Module', 'Add with invalid details', 'Refused: short or mismatched password, duplicate username or email, bad name, contact or email', n, p, notes)

    def pw_hash(i):
        def f():
            h = sql1("select password from users where username='mock.admin'")
            return h.startswith('$2y$') or h.startswith('$argon2'), 'password is not stored as a hash'
        return f
    n, p, notes = check([pw_hash(i) for i in range(1)])
    RES.record('Staff Accounts Module', 'Passwords are stored as hashes', 'No plain-text passwords in the database', n, p, notes)

    def self_archive(i):
        def f():
            uid = sql1("select id from users where username='mock.admin'")
            tok = adm.csrf('/modules/admin/users/index.php')
            adm.post('/modules/admin/users/controller.php?action=archive&id=%s' % uid, {'csrf_token': tok}, follow=False)
            a = sql1("select archive from users where id=%s" % uid)
            if a not in ('NULL', None):
                sql("update users set archive=null where id=%s" % uid)
            return a in ('NULL', None), 'administrator archived their own account'
        return f
    n, p, notes = check([self_archive(i) for i in range(2)])
    RES.record('Staff Accounts Module', 'Archive your own account', 'Refused (nobody locks themselves out)', n, p, notes)


if __name__ == '__main__':
    run()
