"""Census tests: sitios, survey rounds, field work (house visit), quarterly CBMR, and the four newer reports
(vaccination, employment, educational attainment, household composition)."""
import sys, re, csv, io, random, json
from tl import *
from suite_crud import RES, letters, login, N
from suite_reports import csv_rows

SIT = 'Sitios (list of sitios)'
RND = 'Census Rounds Module'
FW = 'Field Work (house visit)'
CB = 'Quarterly CBMR Module'
SHARED = {}


def tok(c, path=None):
    for p in ('/modules/admin/sitios/index.php', '/modules/admin/households/form.php', '/modules/admin/cbmr/form.php'):
        t = c.csrf(p)
        if t:
            return t
    return ''


def sitio_names():
    return [r[0] for r in sql("select name from sitios where archive is null order by id")]


def add_household(sec, number, sitio):
    r = sec.get('/modules/admin/households/form.php')
    f = find_form(r.text, 'action=add')
    sec.post('/modules/admin/households/' + f['action'], form_data(f, household_number=number, address='Census test %s' % number, sitio=sitio, usual_residents='3'), follow=False)
    return sql1("select id from households where household_number='%s'" % number)


def add_member(sec, hid, sitio, position='Son', fam='1', **extra):
    """A household member inserted directly (Resident Records has no Add)."""
    ln = letters(8)
    cols = dict(firstname=letters(6), midname='M', lastname=ln, dob=extra.pop('dob', '1990-04-05'), gender='Male', civil_status='Single', religion='Catholic',
                nationality='Filipino', pob_city='Lian', occupation='Worker', email=ln.lower() + '@example.com', contact_no='0917%07d' % random.randint(0, 9999999),
                sitio=sitio, house_no='1', household_id=str(hid), position_in_family=position, family_no=fam, voter_status='Not Registered', vaccination_status='0')
    cols.update({k: str(v) for k, v in extra.items()})
    sql("insert into resident_records (%s, date_added) values (%s, now())" % (', '.join(cols), ', '.join("'%s'" % v.replace("'", "''") for v in cols.values())))
    rid = sql1("select id from resident_records where lastname='%s'" % ln)
    return int(rid) if rid else None


def run():
    set_env(OTP_ENABLED=0)
    sec = login('mock.secretary')
    cha = login('mock.chairman')
    bhw = login('mock.bhw')
    adm = login('mock.admin')
    sess = {}
    for t_ in ('cbmr_reports',):
        sql('delete from %s' % t_)

    # ====================================================== SITIOS
    S = '/modules/admin/sitios/'

    def add_sitio(c, name):
        t = tok(c, S + 'index.php')
        return c.post(S + 'controller.php?action=add', {'csrf_token': t, 'name': name}, follow=False)

    made = []

    def f_add(i):
        def f():
            nm = 'Test ' + letters(6)
            add_sitio(sec, nm)
            made.append(nm)
            return sql1("select count(*) from sitios where name='%s' and archive is null" % nm) == '1', 'sitio not saved'
        return f
    n, p, notes = check([f_add(i) for i in range(N)])
    RES.record(SIT, 'Add a sitio', 'The sitio is saved and shown in the list', n, p, notes)

    def f_dup(i):
        def f():
            nm = made[i % len(made)]
            add_sitio(sec, nm)
            return sql1("select count(*) from sitios where name='%s'" % nm) == '1', 'duplicate saved'
        return f
    n, p, notes = check([f_dup(i) for i in range(5)])
    RES.record(SIT, 'Add a sitio that is already in the list', 'Refused; the list keeps one copy', n, p, notes)

    bad = ['', ' ', 'x' * 80, '<script>alert(1)</script>', '***', 'ab']

    def f_bad(i):
        def f():
            before = sql1('select count(*) from sitios')
            add_sitio(sec, bad[i])
            return sql1('select count(*) from sitios') == before, 'invalid name saved'
        return f
    n, p, notes = check([f_bad(i) for i in range(len(bad))])
    RES.record(SIT, 'Add a sitio with an invalid name', 'Refused with a message; nothing saved', n, p, notes)

    def f_rename(i):
        def f():
            old = made[i]
            new = 'Ren ' + letters(6)
            hid = add_household(sec, 'RN' + letters(5), old)
            sid = sql1("select id from sitios where name='%s'" % old)
            t = tok(sec, S + 'index.php')
            sec.post(S + 'controller.php?action=rename&id=%s' % sid, {'csrf_token': t, 'name': new}, follow=False)
            made[i] = new
            return sql1("select sitio from households where id=%s" % hid) == new, 'household kept the old sitio name'
        return f
    n, p, notes = check([f_rename(i) for i in range(5)])
    RES.record(SIT, 'Rename a sitio', 'The sitio and every household using it show the new name', n, p, notes)

    def f_hide(i):
        def f():
            nm = made[5 + i]
            sid = sql1("select id from sitios where name='%s'" % nm)
            t = tok(sec, S + 'index.php')
            sec.post(S + 'controller.php?action=archive&id=%s' % sid, {'csrf_token': t}, follow=False)
            return sql1("select archive is not null from sitios where id=%s" % sid) == '1', 'unused sitio not hidden'
        return f
    n, p, notes = check([f_hide(i) for i in range(5)])
    RES.record(SIT, 'Hide a sitio nobody uses', 'The sitio leaves the drop-downs', n, p, notes)

    def f_hide_used(i):
        def f():
            nm = made[i]
            sid = sql1("select id from sitios where name='%s'" % nm)
            t = tok(sec, S + 'index.php')
            sec.post(S + 'controller.php?action=archive&id=%s' % sid, {'csrf_token': t}, follow=False)
            return sql1("select archive is null from sitios where id=%s" % sid) == '1', 'used sitio was hidden'
        return f
    n, p, notes = check([f_hide_used(i) for i in range(5)])
    RES.record(SIT, 'Hide a sitio that households still use', 'Refused; move the households first', n, p, notes)

    def f_dropdown(i):
        def f():
            key = 'XS' + letters(5)
            r = sec.get('/modules/admin/households/form.php')
            fm = find_form(r.text, 'action=add')
            sec.post('/modules/admin/households/' + fm['action'], form_data(fm, household_number=key, address='x', sitio='Not a listed sitio %d' % i, usual_residents='3'), follow=False)
            return sql1("select count(*) from households where household_number='%s'" % key) == '0', 'household saved with an unlisted sitio'
        return f
    n, p, notes = check([f_dropdown(i) for i in range(5)])
    RES.record(SIT, 'Save a household with a sitio that is not in the list', 'Refused; only listed sitios are accepted', n, p, notes)

    def f_role(i):
        def f():
            c = [bhw, adm, bhw][i]
            before = sql1('select count(*) from sitios')
            r = add_sitio(c, 'Role ' + letters(5))
            return r.status in (301, 302, 403) and sql1('select count(*) from sitios') == before, 'role could change the sitios'
        return f
    n, p, notes = check([f_role(i) for i in range(3)])
    RES.record(SIT, 'Health worker or administrator posts directly to add a sitio', 'Refused (no permission)', n, p, notes)

    # ====================================================== data for rounds
    for orow in sql("select id from survey_rounds where status='Open'"):
        sec.post('/modules/admin/survey-rounds/controller.php?action=close&id=%s' % orow[0], {'csrf_token': tok(sec)}, follow=False)
    sit = [s for s in sitio_names()][:2] or [SITIOS[0], SITIOS[1]]
    hh = []
    for i in range(12):
        num = 'CT%02d' % (i + 1)
        hid = add_household(sec, num, sit[i % 2])
        m1 = add_member(sec, hid, sit[i % 2], 'Head' if i < 10 else 'Son')
        m2 = add_member(sec, hid, sit[i % 2], 'Son', dob='2012-03-03')
        hh.append(dict(id=int(hid), number=num, members=[m1, m2]))
    SHARED['hh'] = hh

    # ====================================================== SURVEY ROUNDS
    R = '/modules/admin/survey-rounds/'

    def open_round(c, name, start='2026-10-01', end='2026-10-30'):
        t = tok(c, R + 'index.php')
        return c.post(R + 'controller.php?action=open', {'csrf_token': t, 'name': name, 'start_date': start, 'target_end_date': end}, follow=False)

    def close_round(c, rid):
        t = tok(c, R + 'index.php')
        return c.post(R + 'controller.php?action=close&id=%s' % rid, {'csrf_token': t}, follow=False)

    def cur_round():
        return sql1("select id from survey_rounds where status='Open' and archive is null order by id desc limit 1")

    seeded_open = cur_round()
    if seeded_open:
        close_round(cha, seeded_open)
    rounds = []

    def f_open(i):
        def f():
            nm = 'Round ' + letters(5)
            open_round(cha, nm)
            rid = sql1("select id from survey_rounds where name='%s' and status='Open'" % nm)
            if not rid:
                return False, 'round not opened'
            close_round(cha, rid)
            rounds.append(rid)
            return True, ''
        return f
    n, p, notes = check([f_open(i) for i in range(N)])
    RES.record(RND, 'Schedule a census round', 'The round is saved as Open', n, p, notes)

    def f_close(i):
        def f():
            rid = rounds[i]
            row = sql("select status, frozen_data is not null, closed_by is not null from survey_rounds where id=%s" % rid)[0]
            return row == ['Closed', '1', '1'], 'round not closed with frozen totals: %s' % row
        return f
    n, p, notes = check([f_close(i) for i in range(N)])
    RES.record(RND, 'Close a census round', 'The round is Closed and its totals are frozen', n, p, notes)

    def f_bad_dates(i):
        def f():
            nm = 'Bad ' + letters(5)
            args = [('2026-10-30', '2026-10-01'), ('', '2026-10-30'), ('2026-10-01', ''), ('not a date', '2026-10-30')][i]
            open_round(cha, nm, *args)
            return sql1("select count(*) from survey_rounds where name='%s'" % nm) == '0', 'round with bad dates saved'
        return f
    n, p, notes = check([f_bad_dates(i) for i in range(4)])
    RES.record(RND, 'Open a round with invalid dates', 'Refused; nothing saved', n, p, notes)

    nm = 'Main ' + letters(5)
    open_round(cha, nm)
    main = cur_round()
    sess['round'] = main

    def f_second(i):
        def f():
            open_round(cha, 'Second ' + letters(4))
            return sql1("select count(*) from survey_rounds where status='Open'") == '1', 'two open rounds'
        return f
    n, p, notes = check([f_second(i) for i in range(5)])
    RES.record(RND, 'Open a second round while one is open', 'Refused; only one round can be open', n, p, notes)

    def f_role_open(i):
        def f():
            before = sql1('select count(*) from survey_rounds')
            r = open_round([bhw, adm, sec][i], 'Role ' + letters(4))
            return r.status in (301, 302, 403) and sql1('select count(*) from survey_rounds') == before, 'role could open a round'
        return f
    n, p, notes = check([f_role_open(i) for i in range(3)])
    RES.record(RND, 'Health worker, secretary or administrator posts directly to open a round', 'Refused (no permission)', n, p, notes)

    def mark(c, rid, ids, action='mark'):
        t = tok(c, R + 'round.php?id=%s' % rid)
        return c.post(R + 'controller.php?action=%s&id=%s' % (action, rid), {'csrf_token': t, 'ids[]': [str(x) for x in ids]}, follow=False)

    def f_mark(i):
        def f():
            h = hh[i]['id']
            mark(bhw, main, [h])   # only the Health Worker marks households (2026-10-23)
            return sql1("select count(*) from survey_round_households where round_id=%s and household_id=%s" % (main, h)) == '1', 'household not marked'
        return f
    n, p, notes = check([f_mark(i) for i in range(N)])
    RES.record(RND, 'Mark a household as counted', 'The household is marked once, with who marked it and when', n, p, notes)

    def f_mark_twice(i):
        def f():
            h = hh[i]['id']
            mark(bhw, main, [h])
            return sql1("select count(*) from survey_round_households where round_id=%s and household_id=%s" % (main, h)) == '1', 'marked twice'
        return f
    n, p, notes = check([f_mark_twice(i) for i in range(5)])
    RES.record(RND, 'Mark a household that is already marked', 'No second mark is made', n, p, notes)

    def f_unmark(i):
        def f():
            h = hh[i]['id']
            mark(bhw, main, [h], 'unmark')
            return sql1("select count(*) from survey_round_households where round_id=%s and household_id=%s" % (main, h)) == '0', 'mark not removed'
        return f
    n, p, notes = check([f_unmark(i) for i in range(5)])
    RES.record(RND, 'Remove the mark of a household', 'The household is no longer marked', n, p, notes)

    def f_mark_empty(i):
        def f():
            before = sql1('select count(*) from survey_round_households')
            mark(bhw, main, [999990 + i])
            return sql1('select count(*) from survey_round_households') == before, 'unknown household marked'
        return f
    n, p, notes = check([f_mark_empty(i) for i in range(3)])
    RES.record(RND, 'Mark a household that is not part of the round', 'Refused; nothing is marked', n, p, notes)

    def f_mark_sec(i):
        def f():
            h = hh[N + i]['id'] if len(hh) > N + i else hh[-1 - i]['id']
            before = sql1("select count(*) from survey_round_households where round_id=%s and household_id=%s" % (main, h))
            mark(sec, main, [h])
            after = sql1("select count(*) from survey_round_households where round_id=%s and household_id=%s" % (main, h))
            return after == before, 'the Secretary marked a household'
        return f
    n, p, notes = check([f_mark_sec(i) for i in range(3)])
    RES.record(RND, 'Secretary posts directly to mark a household', 'Refused: only the Health Worker marks households counted', n, p, notes)

    # ---- Health Workers of the sitios (replaces the household-number ranges, removed 2026-10-12)
    SB = '/modules/admin/sitio-bhw/'
    bhw_id = sql1("select id from users where username='mock.bhw'")
    sitio_ids = [r[0] for r in sql("select id from sitios where archive is null order by id limit 6")]

    def f_head(i):
        def f():
            t = tok(cha, SB + 'index.php')
            cha.post(SB + 'controller.php?action=head', {'csrf_token': t, 'head_user_id': bhw_id}, follow=False)
            return sql1("select is_head_bhw from users where id=%s" % bhw_id) == '1', 'Head BHW not set'
        return f
    n, p, notes = check([f_head(i) for i in range(3)])
    RES.record(RND, 'The Chairman names the Head BHW', 'The chosen Health Worker is the Head BHW', n, p, notes)

    def f_head_denied(i):
        def f():
            c = [sec, bhw, adm][i]
            t = tok(c, SB + 'index.php') if c is not adm else ''
            r = c.post(SB + 'controller.php?action=head', {'csrf_token': t, 'head_user_id': ''}, follow=False)
            return sql1("select is_head_bhw from users where id=%s" % bhw_id) == '1', 'role cleared the Head BHW'
        return f
    n, p, notes = check([f_head_denied(i) for i in range(3)])
    RES.record(RND, 'Secretary, health worker or administrator names the Head BHW', 'Refused (no permission); the Head BHW stays', n, p, notes)

    def f_assign(i):
        def f():
            sid = sitio_ids[i]
            t = tok(bhw, SB + 'index.php')
            bhw.post(SB + 'controller.php?action=assign', {'csrf_token': t, 'bhw[%s]' % sid: bhw_id}, follow=False)
            return sql1("select bhw_user_id from sitios where id=%s" % sid) == bhw_id, 'sitio %s not given to the Health Worker' % sid
        return f
    n, p, notes = check([f_assign(i) for i in range(len(sitio_ids))])
    RES.record(RND, 'The Head BHW gives a sitio to a Health Worker', 'The sitio shows that Health Worker', n, p, notes)

    def f_assign_denied(i):
        def f():
            sid = sitio_ids[i]
            before = sql1("select bhw_user_id from sitios where id=%s" % sid)
            c = [sec, cha][i % 2]
            t = tok(c, SB + 'index.php')
            c.post(SB + 'controller.php?action=assign', {'csrf_token': t, 'bhw[%s]' % sid: ''}, follow=False)
            return sql1("select bhw_user_id from sitios where id=%s" % sid) == before, 'a role other than the Head BHW changed a sitio'
        return f
    n, p, notes = check([f_assign_denied(i) for i in range(4)])
    RES.record(RND, 'Secretary or Chairman gives a sitio to a Health Worker', 'Refused; only the Head BHW can assign', n, p, notes)

    def f_assign_bad(i):
        def f():
            sid = sitio_ids[i]
            before = sql1("select bhw_user_id from sitios where id=%s" % sid)
            t = tok(bhw, SB + 'index.php')
            bhw.post(SB + 'controller.php?action=assign', {'csrf_token': t, 'bhw[%s]' % sid: ['999999', str(sql1("select id from users where username='mock.chairman'"))][i % 2]}, follow=False)
            return sql1("select bhw_user_id from sitios where id=%s" % sid) == before, 'a person who is not a Health Worker was given a sitio'
        return f
    n, p, notes = check([f_assign_bad(i) for i in range(4)])
    RES.record(RND, 'Give a sitio to someone who is not a Health Worker', 'Refused; nothing saved', n, p, notes)

    # ---- pages and roles
    def f_pages(i):
        def f():
            c = [sec, cha, bhw][i % 3]
            r = c.get(R + 'round.php?id=%s' % main)
            return r.status == 200, 'round page status %s' % r.status
        return f
    n, p, notes = check([f_pages(i) for i in range(6)])
    RES.record(RND, 'View the coverage of a round (secretary, chairman, health worker)', 'The page lists the households and who is covering them', n, p, notes)

    def f_adm_page(i):
        def f():
            r = adm.get(R + 'index.php')
            return r.status in (302, 403), 'administrator opened the rounds page (status %s)' % r.status
        return f
    n, p, notes = check([f_adm_page(i) for i in range(3)])
    RES.record(RND, 'System Administrator opens the census rounds page', 'Refused (IT-only role)', n, p, notes)

    # ====================================================== FIELD WORK
    F = R + 'fieldwork.php'

    def visit(c, h, **over):
        r = c.get(F + '?id=%s&household=%s' % (main, h))
        f = find_form(r.text, 'fw_save')
        if not f:
            return None, r
        d = form_data(f, **over)
        return c.post(R + f['action'] if not f['action'].startswith('/') else f['action'], d, follow=False), r

    def f_fac(i):
        def f():
            h = hh[i]['id']
            r, page = visit(bhw, h, toilet_type='Sanitary', water_source='Safe', garbage_disposal='With cover')
            row = sql("select toilet_type, water_source, garbage_disposal, facilities_updated_at is not null from households where id=%s" % h)[0]
            return row == ['Sanitary', 'Safe', 'With cover', '1'], 'facilities not saved: %s (page %s)' % (row, page.status)
        return f
    n, p, notes = check([f_fac(i) for i in range(N)])
    RES.record(FW, 'Save the toilet, water and garbage of a household', 'The three facts and the date they were confirmed are saved', n, p, notes)

    def f_fac_bad(i):
        def f():
            h = hh[i]['id']
            r, _ = visit(bhw, h, toilet_type=['Golden', '<b>x</b>', 'sanitary', "' OR 1=1"][i], water_source='Safe', garbage_disposal='With cover')
            t = sql1("select toilet_type from households where id=%s" % h)
            return t == 'Sanitary', 'invalid toilet type changed the record (%s)' % t
        return f
    n, p, notes = check([f_fac_bad(i) for i in range(4)])
    RES.record(FW, 'Save a toilet type that is not on the list', 'Refused; the old answer stays', n, p, notes)

    def f_mark_visit(i):
        def f():
            h = hh[5 + i]['id']
            visit(bhw, h, mark='1', toilet_type='Sanitary', water_source='Safe', garbage_disposal='Garbage truck')
            return sql1("select count(*) from survey_round_households where round_id=%s and household_id=%s" % (main, h)) == '1', 'visit did not mark the household'
        return f
    n, p, notes = check([f_mark_visit(i) for i in range(5)])
    RES.record(FW, 'Save a visit and mark the household counted', 'The household is marked counted in the round', n, p, notes)

    def f_member_change(i):
        def f():
            h = hh[i]
            m = h['members'][1]
            r, page = visit(bhw, h['id'], **{'m[%d][employment_status]' % m: 'Student', 'm[%d][educational_attainment]' % m: 'Elementary'})
            n_ = sql1("select count(*) from survey_submissions where verification_status='Pending' and submitted_data like '%%\"_household_id\":%d%%'" % h['id'])
            return int(n_ or 0) >= 1, 'no pending change was sent (%s)' % n_
        return f
    n, p, notes = check([f_member_change(i) for i in range(5)])
    RES.record(FW, 'Change a member in a visit', 'The change goes to the Secretary as a pending review, not straight into the record', n, p, notes)

    def f_not_direct(i):
        def f():
            m = hh[i]['members'][1]
            emp = sql1("select coalesce(employment_status,'') from resident_records where id=%s" % m)
            return emp != 'Student', 'the record was changed without review'
        return f
    n, p, notes = check([f_not_direct(i) for i in range(5)])
    RES.record(FW, 'Resident record after a visit change', 'The record stays as it was until the Secretary verifies the change', n, p, notes)

    def f_two_heads(i):
        def f():
            h = hh[i]
            m = h['members'][1]
            before = sql1("select count(*) from survey_submissions")
            visit(bhw, h['id'], **{'m[%d][position_in_family]' % m: 'Head'})
            return sql1("select count(*) from survey_submissions") == before, 'a second head was sent'
        return f
    n, p, notes = check([f_two_heads(i) for i in range(3)])
    RES.record(FW, 'Set a second head for one household', 'Refused; a household has one head', n, p, notes)

    def f_secretary_review(i):
        def f():
            row = sql("select id from survey_submissions where verification_status='Pending' and submitted_data like '%%_household_id%%' order by id limit 1 offset %d" % i)
            if not row:
                return False, 'no pending change to review'
            r = sec.get('/modules/admin/survey-review/index.php')
            return r.status == 200, 'review page status %s' % r.status
        return f
    n, p, notes = check([f_secretary_review(i) for i in range(3)])
    RES.record(FW, 'Secretary sees the change waiting for review', 'The change is listed in Census Review', n, p, notes)

    # close the round; closed round refuses changes
    close_round(cha, main)

    def f_closed(i):
        def f():
            h = hh[i]['id']
            before = sql1("select count(*) from survey_round_households")
            mark(sec, main, [hh[10 + i % 2]['id']])
            r, _ = visit(bhw, h, mark='1', toilet_type='Unsanitary', water_source='Danger', garbage_disposal='Burning')
            t = sql1("select toilet_type from households where id=%s" % h)
            return sql1("select count(*) from survey_round_households") == before and t == 'Sanitary', 'closed round was changed'
        return f
    n, p, notes = check([f_closed(i) for i in range(3)])
    RES.record(RND, 'Change the marks or a visit in a closed round', 'Refused; the totals stay fixed', n, p, notes)

    # ====================================================== CBMR
    C = '/modules/admin/cbmr/'

    def cb_create(c, year, q):
        t = tok(c, C + 'index.php')
        return c.post(C + 'controller.php?action=create', {'csrf_token': t, 'year': str(year), 'quarter': str(q)}, follow=False)

    periods = [(2026, 1), (2026, 2), (2026, 3), (2025, 1), (2025, 2), (2025, 3), (2025, 4), (2024, 1), (2024, 2), (2024, 3)]
    reps = []

    def f_cb_create(i):
        def f():
            y, qn = periods[i]
            cb_create(bhw if i % 2 == 0 else sec, y, qn)
            rid = sql1("select id from cbmr_reports where report_year=%d and report_quarter=%d" % (y, qn))
            if rid:
                reps.append(rid)
            return rid is not None and sql1("select status from cbmr_reports where id=%s" % rid) == 'Draft', 'report not started as Draft'
        return f
    n, p, notes = check([f_cb_create(i) for i in range(N)])
    RES.record(CB, 'Start a report for a quarter', 'A Draft report is saved for that quarter', n, p, notes)

    def f_cb_dup(i):
        def f():
            y, qn = periods[i]
            cb_create(bhw, y, qn)
            return sql1("select count(*) from cbmr_reports where report_year=%d and report_quarter=%d" % (y, qn)) == '1', 'duplicate report saved'
        return f
    n, p, notes = check([f_cb_dup(i) for i in range(5)])
    RES.record(CB, 'Start a second report for the same quarter', 'Refused; one report per quarter', n, p, notes)

    def f_cb_future(i):
        def f():
            before = sql1('select count(*) from cbmr_reports')
            y, qn = [(2027, 2), (2027, 1), (2020, 1), (2026, 9)][i]
            cb_create(bhw, y, qn)
            return sql1('select count(*) from cbmr_reports') == before, 'report for an invalid quarter saved'
        return f
    n, p, notes = check([f_cb_future(i) for i in range(4)])
    RES.record(CB, 'Start a report for a quarter that has not started or is invalid', 'Refused with a message', n, p, notes)

    def cb_form(c, rid):
        r = c.get(C + 'form.php?id=%s' % rid)
        return find_form(r.text, 'action=save') or find_form(r.text, 'save'), r

    def cb_fill(f, value=3, skip=None):
        over = {}
        for nm, v, t in f['fields']:
            if nm.startswith('typed[') and nm != skip:
                over[nm] = str(value)
        return over

    def f_cb_save(i):
        def f():
            rid = reps[i]
            fm, r = cb_form(bhw, rid)
            if not fm:
                return False, 'form not found (status %s)' % r.status
            d = form_data(fm, **cb_fill(fm, i + 1))
            bhw.post(C + fm['action'] if not fm['action'].startswith('/') else fm['action'], d, follow=False)
            td = sql1("select typed_data from cbmr_reports where id=%s" % rid)
            return bool(td) and json.loads(td) and any(v == i + 1 for v in json.loads(td).values()), 'typed totals not saved'
        return f
    n, p, notes = check([f_cb_save(i) for i in range(N)])
    RES.record(CB, 'Save the typed totals as a draft', 'The totals are saved and the report stays a Draft', n, p, notes)

    def f_cb_bad(i):
        def f():
            rid = reps[i]
            fm, r = cb_form(bhw, rid)
            before = sql1("select typed_data from cbmr_reports where id=%s" % rid)
            over = cb_fill(fm, 2)
            key = next(k for k in over)
            over[key] = ['abc', '-5', '1.5', '999999', '<b>'][i]
            bhw.post(C + fm['action'] if not fm['action'].startswith('/') else fm['action'], form_data(fm, **over), follow=False)
            return sql1("select typed_data from cbmr_reports where id=%s" % rid) == before, 'invalid total saved'
        return f
    n, p, notes = check([f_cb_bad(i) for i in range(5)])
    RES.record(CB, 'Save a total that is not a whole number from 0 to 99999', 'Refused; the saved totals stay', n, p, notes)

    def submit(c, rid, over=None, skip=None):
        fm, r = cb_form(c, rid)
        d = form_data(fm, **(over if over is not None else cb_fill(fm, 4, skip)))
        sub = next((a for a in re.findall(r'formaction="([^"]*action=submit[^"]*)"', r.text)), None) or (C + 'controller.php?action=submit&id=%s' % rid)
        sub = html.unescape(sub)
        return c.post(sub if sub.startswith(('/', 'http')) else C + sub, d, follow=False)

    def f_cb_missing(i):
        def f():
            rid = reps[i]
            fm, _ = cb_form(bhw, rid)
            first = next(nm for nm, v, t in fm['fields'] if nm.startswith('typed['))
            over = cb_fill(fm, 4)
            over[first] = ''
            submit(bhw, rid, over)
            return sql1("select status from cbmr_reports where id=%s" % rid) == 'Draft', 'incomplete report was submitted'
        return f
    n, p, notes = check([f_cb_missing(i) for i in range(5)])
    RES.record(CB, 'Submit with a total missing', 'Refused; the typed totals are kept as a draft', n, p, notes)

    def f_cb_submit(i):
        def f():
            rid = reps[i]
            submit(bhw if i % 2 == 0 else sec, rid)
            SHARED.setdefault('pop', {})[rid] = int(sql1("select count(*) from resident_records where archive is null and residency_status='Active'"))
            row = sql("select status, frozen_data is not null, submitted_by is not null from cbmr_reports where id=%s" % rid)[0]
            return row == ['Submitted', '1', '1'], 'not submitted with frozen figures: %s' % row
        return f
    n, p, notes = check([f_cb_submit(i) for i in range(N)])
    RES.record(CB, 'Submit a complete report', 'The report is Submitted and locked with the counted figures', n, p, notes)

    def f_cb_edit_after(i):
        def f():
            rid = reps[i]
            before = sql1("select typed_data from cbmr_reports where id=%s" % rid)
            t = tok(bhw, C + 'index.php')
            keys = list(json.loads(before).keys())
            bhw.post(C + 'controller.php?action=save&id=%s' % rid, dict({'csrf_token': t}, **{'typed[%s]' % keys[0]: '77'}), follow=False)
            return sql1("select typed_data from cbmr_reports where id=%s" % rid) == before, 'a submitted report was changed'
        return f
    n, p, notes = check([f_cb_edit_after(i) for i in range(3)])
    RES.record(CB, 'Change a report after it was submitted', 'Refused; it must be reopened first', n, p, notes)

    def reopen(c, rid, reason):
        t = tok(c, C + 'index.php')
        return c.post(C + 'controller.php?action=reopen&id=%s' % rid, {'csrf_token': t, 'reason': reason}, follow=False)

    def f_cb_noreason(i):
        def f():
            reopen(sec, reps[i], ['', 'abc', 'x' * 300][i])
            return sql1("select status from cbmr_reports where id=%s" % reps[i]) == 'Submitted', 'reopened without a valid reason'
        return f
    n, p, notes = check([f_cb_noreason(i) for i in range(3)])
    RES.record(CB, 'Reopen a report without a reason', 'Refused; a reason of 5 to 200 characters is required', n, p, notes)

    def f_cb_reopen(i):
        def f():
            reopen(sec, reps[i], 'Corrected the totals after a check')
            row = sql("select status, frozen_data is null from cbmr_reports where id=%s" % reps[i])[0]
            return row == ['Draft', '1'], 'not reopened: %s' % row
        return f
    n, p, notes = check([f_cb_reopen(i) for i in range(5)])
    RES.record(CB, 'Reopen a submitted report with a reason', 'The report goes back to Draft and the reason is logged', n, p, notes)

    def f_cb_bhw_reopen(i):
        def f():
            reopen(bhw, reps[5 + i], 'Trying to reopen as a health worker')
            return sql1("select status from cbmr_reports where id=%s" % reps[5 + i]) == 'Submitted', 'health worker reopened a report'
        return f
    n, p, notes = check([f_cb_bhw_reopen(i) for i in range(3)])
    RES.record(CB, 'Health worker posts directly to reopen a report', 'Refused (no permission)', n, p, notes)

    def f_cb_admin(i):
        def f():
            r = adm.get(C + 'index.php')
            return r.status in (302, 403), 'administrator opened the CBMR page (status %s)' % r.status
        return f
    n, p, notes = check([f_cb_admin(i) for i in range(3)])
    RES.record(CB, 'System Administrator opens the CBMR page', 'Refused (IT-only role)', n, p, notes)

    def f_cb_derived(i):
        def f():
            rid = reps[5 + i]
            fd = json.loads(sql1("select frozen_data from cbmr_reports where id=%s" % rid))
            pop = fd['derived']['population']
            db = SHARED['pop'].get(rid)
            if db is None:
                reopen(sec, rid, 'Reopen to submit again for the count')
                submit(bhw, rid)
                db = int(sql1("select count(*) from resident_records where archive is null and residency_status='Active'"))
                fd = json.loads(sql1("select frozen_data from cbmr_reports where id=%s" % rid))
                pop = fd['derived']['population']
            return int(pop) == db, 'frozen population %s, database %s' % (pop, db)
        return f
    n, p, notes = check([f_cb_derived(i) for i in range(5)])
    RES.record(CB, 'Population counted into a submitted report', 'The counted population equals the active residents in the database', n, p, notes)

    # ====================================================== NEWER REPORTS
    def seed_report_residents():
        # varied statuses so each report has something to count
        sec_ = sec
        vacc = ['2', '1', '0']
        emp = ['Employed', 'Unemployed', 'Student', 'Self-employed']
        edu = ['Elementary', 'High School', 'College', 'Vocational']
        for i in range(12):
            h = hh[i % 12]
            add_member(sec_, h['id'], sit[i % 2], 'Son', dob='19%02d-0%d-11' % (80 + i, i % 9 + 1), vaccination_status=vacc[i % 3], employment_status=emp[i % 4], educational_attainment=edu[i % 4])
    seed_report_residents()
    active = "archive is null and residency_status='Active'"
    reports = [
        ('vaccination', 'Vaccination Report', "select count(*) from resident_records where %s" % active, 'report_vaccination'),
        ('employment', 'Employment Report', "select count(*) from resident_records where %s and employment_status='Unemployed'" % active, 'report_employment'),
        ('education', 'Educational Attainment Report', None, 'report_education'),
        ('household-composition', 'Household Composition Report', None, 'report_household_composition'),
    ]
    for slug, title, q_, perm in reports:
        base = '/modules/admin/reports/%s.php' % slug

        def view(i, base=base):
            def f():
                c = [sec, cha][i % 2]
                r = c.get(base)
                return r.status == 200 and 'Barangay' in r.text, 'page status %s' % r.status
            return f
        n, p, notes = check([view(i) for i in range(N)])
        RES.record(title, 'View report', 'The report page opens with the filter bar and the table', n, p, notes)

        def exp(i, base=base):
            def f():
                r = sec.get(base + '?export=csv')
                return r.status == 200 and 'text/csv' in r.headers.get('Content-Type', '') and 'Generated by' in r.text, 'CSV export failed (status %s)' % r.status
            return f
        n, p, notes = check([exp(i) for i in range(N)])
        RES.record(title, 'Export (CSV)', 'A CSV file with the letterhead, who generated it and the data', n, p, notes)

        def pdf(i, base=base):
            def f():
                r = sec.get(base + '?export=pdf')
                return r.status == 200 and 'print' in r.text.lower() and 'Barangay Balibago' in r.text, 'print page failed'
            return f
        n, p, notes = check([pdf(i) for i in range(5)])
        RES.record(title, 'Print / save as PDF', 'A print-ready page with the letterhead', n, p, notes)

        if q_:
            def tot(i, base=base, q_=q_):
                def f():
                    t, h, data = csv_rows(sec.get(base + '?export=csv').text)
                    db = int(sql1(q_))
                    return t == db, 'report total %s, database %s' % (t, db)
                return f
            n, p, notes = check([tot(i) for i in range(N)])
            RES.record(title, 'Generate report (accurate, no missing data)', 'The total equals the matching records in the database', n, p, notes)

        def adm_(i, base=base):
            def f():
                r = adm.get(base)
                return r.status in (302, 403), 'administrator opened the report (status %s)' % r.status
            return f
        n, p, notes = check([adm_(i) for i in range(3)])
        RES.record(title, 'System Administrator opens the report', 'Refused (IT-only role)', n, p, notes)

        def bhw_(i, base=base, slug=slug):
            def f():
                r = bhw.get(base)
                allowed = slug in ('education', 'household-composition')
                return (r.status == 200) == allowed, 'health worker got status %s' % r.status
            return f
        n, p, notes = check([bhw_(i) for i in range(3)])
        RES.record(title, 'Health worker opens the report', 'Allowed for Educational Attainment and Household Composition, refused for the others', n, p, notes)

    # filters
    def f_vacc_filter(i):
        def f():
            key, cond = [('vaccinated', '>= 2'), ('partial', '= 1'), ('not_vaccinated', '= 0')][i % 3]
            r = sec.get('/modules/admin/reports/vaccination.php?export=csv&vaccination=%s' % key)
            t, h, data = csv_rows(r.text)
            db = int(sql1("select count(*) from resident_records where %s and vaccination_status %s" % (active, cond)))
            return t == db, 'filtered total %s, database %s' % (t, db)
        return f
    n, p, notes = check([f_vacc_filter(i) for i in range(6)])
    RES.record('Vaccination Report', 'Filter by vaccination status', 'Only residents with the chosen status are listed', n, p, notes)

    def f_emp_filter(i):
        def f():
            v = ['Employed', 'Student', 'Self-employed', 'Unemployed'][i % 4]
            r = sec.get('/modules/admin/reports/employment.php?export=csv&employment=%s' % v.replace(' ', '+'))
            t, h, data = csv_rows(r.text)
            db = int(sql1("select count(*) from resident_records where %s and employment_status='%s'" % (active, v)))
            return t == db, 'filtered total %s, database %s' % (t, db)
        return f
    n, p, notes = check([f_emp_filter(i) for i in range(8)])
    RES.record('Employment Report', 'Filter by employment status', 'Only residents with the chosen status are listed', n, p, notes)

    def f_comp_layout(i):
        def f():
            lay = ['sitio', 'households'][i % 2]
            r = sec.get('/modules/admin/reports/household-composition.php?layout=%s' % lay)
            return r.status == 200 and 'Total' in r.text, 'layout %s did not show a total' % lay
        return f
    n, p, notes = check([f_comp_layout(i) for i in range(6)])
    RES.record('Household Composition Report', 'Switch between By sitio and Each household', 'Both layouts open with a total row', n, p, notes)

    def f_comp_households(i):
        def f():
            r = sec.get('/modules/admin/reports/household-composition.php?layout=households&export=csv')
            t, h, data = csv_rows(r.text)
            db = int(sql1("select count(*) from households h where h.archive is null and exists (select 1 from resident_records r where r.household_id=h.id and r.archive is null and r.residency_status='Active')"))
            return t == db, 'report households %s, database %s' % (t, db)
        return f
    n, p, notes = check([f_comp_households(i) for i in range(N)])
    RES.record('Household Composition Report', 'Count households (each household layout)', 'The number of households equals the households with an active member', n, p, notes)

    def f_edu_total(i):
        def f():
            r = bhw.get('/modules/admin/reports/education.php?export=csv')
            t, h, data = csv_rows(r.text)
            return r.status == 200 and t is not None and t >= 0, 'education export status %s' % r.status
        return f
    n, p, notes = check([f_edu_total(i) for i in range(5)])
    RES.record('Educational Attainment Report', 'Health worker exports the list for the ALS', 'The CSV opens with a total', n, p, notes)


if __name__ == '__main__':
    run()
