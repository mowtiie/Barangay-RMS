"""Module tests for the CRUD modules: Resident, Officials, Household, Blotter, System Users."""
import random, string, sys, re
from tl import *

RES = Results(os.path.join(SCR, 'results.json'))
N = 10


def letters(n=7):
    return ''.join(random.choice(string.ascii_lowercase) for _ in range(n)).capitalize()


def login(u):
    c, r = staff_login(u)
    assert r.status == 302 and 'verify-otp' not in r.location, (u, r.status, r.location)
    return c


def listed(text, key):
    # the key appears in a table cell (the search box echoes the term, so a plain substring test is not enough)
    return re.search(r'<td[^>]*>[^<]*' + re.escape(key), text, re.I) is not None


def page_text(r):
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', r.text)))


def crud(label, client, base, table, key_col, add_form_over, edit_over, edit_check, search_param='q',
         add_perm_note='', module_name=None, has_view=True, id_col='id', extra=None, archive_via='action', seed=None):
    """Run Search / View / Add / Edit+Update / Archive N times each, record results.
    seed(n) -> [(id, key)]: for a module with no Add, the test records are inserted directly and the Add test checks the
    add form is gone instead."""
    mod = module_name or label
    made = []   # (id, key)

    if seed:
        made.extend(seed(N))
        def no_add(i):
            def f():
                r = client.get(base + 'form.php')
                gone = r.status in (302, 404) and not find_form(r.text, 'action=add')
                return gone and '+ Add' not in client.get(base + 'index.php').text, 'an add form is still offered'
            return f
        n, p, notes = check([no_add(i) for i in range(N)])
        RES.record(mod, 'No Add (records come from Census Review or Walk-in Registration)', 'No add form or Add button is offered', n, p, notes)

    # ---- Add ----
    def add_run(i):
        def f():
            key = letters(8)
            r = client.get(base + 'form.php')
            form = find_form(r.text, 'action=add')
            d = form_data(form, **add_form_over(key, i))
            res = client.post(base + form['action'], d, follow=False)
            row = sql('select %s from %s where %s=\'%s\' and archive is null' % (id_col, table, key_col, key))
            if row:
                made.append((int(row[0][0]), key))
                return True, ''
            msg = flash(client.get(res.location).text) if res.location else []
            return False, 'not saved: %s' % (msg[:1] or res.status)
        return f
    if not seed:
        n, p, notes = check([add_run(i) for i in range(N)])
        RES.record(mod, 'Add (new record)', 'New record will be added', n, p, notes)

    # ---- Search ----
    def search_run(i):
        def f():
            if not made:
                return False, 'no record to search'
            _, key = made[i % len(made)]
            r = client.get(base + 'index.php?%s=%s' % (search_param, key))
            ok = listed(r.text, key)
            neg = client.get(base + 'index.php?%s=%s' % (search_param, 'zzqqxx' + key))
            ok2 = not listed(neg.text, key)
            return ok and ok2, 'search did not match' if not (ok and ok2) else ''
        return f
    n, p, notes = check([search_run(i) for i in range(N)])
    RES.record(mod, 'Search', 'Show the record that was searched with relevant keywords', n, p, notes)

    # ---- View ----
    def view_run(i):
        def f():
            if not made:
                return False, 'no record'
            rid, key = made[i % len(made)]
            r = client.get(base + 'form.php?id=%d' % rid)
            return (r.status == 200 and key.lower() in r.text.lower()), 'details missing' if key.lower() not in r.text.lower() else ''
        return f
    n, p, notes = check([view_run(i) for i in range(N)])
    RES.record(mod, 'View (details)', 'Show the complete details of each record', n, p, notes)

    # ---- Edit + Update ----
    def edit_run(i):
        def f():
            if not made:
                return False, 'no record'
            rid, key = made[i % len(made)]
            r = client.get(base + 'form.php?id=%d' % rid)
            form = find_form(r.text, 'action=edit')
            if not form:
                return False, 'no edit form'
            d = form_data(form, **edit_over(key, i))
            client.post(base + form['action'], d, follow=False)
            return edit_check(rid, i), 'edit not saved'
        return f
    n, p, notes = check([edit_run(i) for i in range(N)])
    RES.record(mod, 'Edit and Update (save from editing)', 'Edited record is updated and saved', n, p, notes)

    if extra:
        extra(made)

    # ---- Archive ----
    def arch_run(i):
        def f():
            if i >= len(made):
                return False, 'no record'
            rid, key = made[i]
            r = client.get(base + 'index.php')
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', r.text).group(1)
            client.post(base + 'controller.php?action=archive&id=%d' % rid, {'csrf_token': tok}, follow=False)
            a = sql1('select archive from %s where %s=%d' % (table, id_col, rid))
            gone = not listed(client.get(base + 'index.php?%s=%s' % (search_param, key)).text, key)
            return (a not in (None, 'NULL')) and gone, 'not archived'
        return f
    n, p, notes = check([arch_run(i) for i in range(N)])
    RES.record(mod, 'Archive (delete)', 'Record is archived and no longer listed', n, p, notes)
    return made


if __name__ == '__main__':
    which = sys.argv[1:] or ['residents']
    set_env(OTP_ENABLED=0)
    sec = login('mock.secretary')
    cha = login('mock.chairman')
    adm = login('mock.admin')
    bhw = login('mock.bhw')

    if 'residents' in which:
        def add_over(key, i):
            return dict(firstname=letters(6), lastname=key, midname='M', gender='Female', dob='1985-0%d-15' % (i % 9 + 1), religion='Catholic', nationality='Filipino',
                        pob_city='Lian', occupation='Teacher', email=key.lower() + '@example.com', contact_no='0917%07d' % random.randint(0, 9999999), sitio=SITIOS[0], house_no=str(i + 1))
        def edit_over(key, i):
            return dict(occupation='Farmer%s' % letters(3))
        def edit_check(rid, i):
            return 'Farmer' in (sql1('select occupation from resident_records where id=%d' % rid) or '')
        def seed(n):
            out = []
            for i in range(n):
                key = letters(8)
                sql("insert into resident_records (firstname, lastname, gender, dob, civil_status, religion, nationality, sitio, vaccination_status, voter_status, date_added) "
                    "values ('%s', '%s', 'Female', '1985-0%d-15', 'Single', 'Catholic', 'Filipino', '%s', 0, 'Not Registered', now())" % (letters(6), key, i % 9 + 1, SITIOS[0]))
                out.append((int(sql1("select id from resident_records where lastname='%s'" % key)), key))
            return out
        crud('Resident Records', sec, '/modules/admin/residents/', 'resident_records', 'lastname', add_over, edit_over, edit_check, seed=seed)
    if 'households' in which:
        def a(key, i): return dict(household_number=key, address='House %d Street' % (i + 1), sitio=SITIOS[i % 4], usual_residents=str(i % 6 + 2))
        def e(key, i): return dict(address='Updated Address ' + letters(4))
        def c(rid, i): return 'Updated Address' in (sql1('select address from households where id=%d' % rid) or '')
        def extra(made):
            def f(i):
                def g():
                    rid, key = made[i % len(made)]
                    r = sec.get('/modules/admin/households/view-members.php?id=%d' % rid)
                    return r.status == 200 and key in r.text, 'members page missing'
                return g
            n, p, notes = check([f(i) for i in range(N)])
            RES.record('Household Records', 'View (household members)', 'View the members of a household', n, p, notes)
        crud('Household Records', sec, '/modules/admin/households/', 'households', 'household_number', a, e, c, extra=extra)
        # Health workers can also add and edit households (no archive)
        def bhw_run(i):
            def g():
                key = letters(8)
                r = bhw.get('/modules/admin/households/form.php')
                form = find_form(r.text, 'action=add')
                if not form: return False, 'no add form for BHW'
                bhw.post('/modules/admin/households/' + form['action'], form_data(form, household_number='BH' + key, address='BHW house', sitio=SITIOS[1], usual_residents='3'), follow=False)
                return sql1("select count(*) from households where household_number='BH%s'" % key) == '1', 'BHW add failed'
            return g
        n, p, notes = check([bhw_run(i) for i in range(5)])
        RES.record('Household Records', 'Add by Barangay Health Worker', 'BHW can add a household', n, p, notes)

    if 'blotters' in which:
        def a(key, i): return dict(blotter_owner_firstname=letters(5), blotter_owner_lastname=letters(6), blotter_to_firstname=letters(5), blotter_to_lastname=letters(6),
                                   reason_choice='other', reason_other=key, blotter_desc='Noise complaint %d' % i, date_filed='2026-10-0%d' % (i % 9 + 1))
        def e(key, i): return dict(blotter_desc='Updated description ' + letters(4))
        def c(rid, i): return 'Updated description' in (sql1('select blotter_desc from blotters where id=%d' % rid) or '')
        crud('Blotter Records', sec, '/modules/admin/blotters/', 'blotters', 'blotter_title', a, e, c)

    if 'officials' in which:
        def a(key, i): return dict(firstname=letters(6), lastname=key, midname='M', position_choice='Barangay Kagawad', start_term='2023', end_term='2026', dob='1980-04-1%d' % (i % 9), religion='Catholic', nationality='Filipino',
                                   pob_city='Lian', occupation='Farmer', email=key.lower() + '@example.com', contact_no='0918%07d' % random.randint(0, 9999999), sitio=SITIOS[0], house_no=str(i + 1))
        def e(key, i): return dict(position_choice='Barangay Tanod')   # several Tanods can be active; a single seat (e.g. Treasurer) may already be taken
        def c(rid, i): return sql1('select position from officials_staffs where id=%d' % rid) == 'Barangay Tanod'
        crud('Barangay Employee Records', cha, '/modules/admin/officials/', 'officials_staffs', 'lastname', a, e, c)

    if 'users' in which:
        def a(key, i): return dict(fname=letters(5), lname=letters(6), mname='M', username=key.lower(), email=key.lower() + '@example.com', contact_no='0919%07d' % random.randint(0, 9999999),
                                   password='Passw0rd!%d' % i + 'x' * 4, password_confirm='Passw0rd!%d' % i + 'x' * 4, user_access='2')
        def e(key, i): return dict(lname='Edited' + letters(4))
        def c(rid, i): return 'Edited' in (sql1('select lname from users where id=%d' % rid) or '')
        crud('Staff Accounts', adm, '/modules/admin/users/', 'users', 'username', a, e, c)

    print(json.dumps(RES.data, indent=1)[:3000])
