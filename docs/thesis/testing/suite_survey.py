"""Survey tests: BHW-assisted intake, online submission by a resident, duplicate check, Secretary/BHW review (verify and merge / reject)."""
import sys, re, random
from tl import *
from suite_crud import RES, letters, listed, login, N
from suite_resident import resident_login

MOD = 'Census Module'
RMOD = 'Census Review Module'


def intake(bhw, first, last, dob='1991-07-07', **extra):
    r = bhw.get('/modules/admin/survey-review/bhw-intake.php')
    f = find_form(r.text, 'action=intake')
    if not f:
        return None
    d = form_data(f, firstname=first, lastname=last, midname='M', dob=dob, religion='Catholic', nationality='Filipino', pob_city='Lian', occupation='Farmer',
                  contact_no='0917%07d' % random.randint(0, 9999999), sitio=SITIOS[0], house_no='7', **{'position_in_family': 'Son', **extra})
    return bhw.post('/modules/admin/survey-review/' + f['action'], d, follow=False)


def sub_of(last):
    row = sql("select id,verification_status,0,submitted_via from survey_submissions where submitted_data like '%%%s%%' order by id desc limit 1" % last)
    return row[0] if row else None


def dup_of(last):
    row = sql("select id,status,match_resident_id from survey_duplicates where submitted_data like '%%%s%%' order by id desc limit 1" % last)
    return row[0] if row else None


def run():
    set_env(OTP_ENABLED=0)
    bhw = login('mock.bhw')
    sec = login('mock.secretary')
    made = []

    # ------------- BHW intake
    def intake_run(i):
        def f():
            first, last = letters(6), letters(8)
            res = intake(bhw, first, last)
            s = sub_of(last)
            if not s:
                msg = flash(bhw.get(res.location).text)[:1] if res and res.location else (res.status if res else 'no form')
                return False, 'not saved: %s' % msg
            made.append(dict(first=first, last=last, id=int(s[0])))
            return s[1] == 'Pending' and s[3] == 'BHW-Assisted', 'status %s via %s' % (s[1], s[3])
        return f
    n, p, notes = check([intake_run(i) for i in range(10)])
    RES.record(MOD, 'BHW-assisted census (intake)', 'The answers are saved as a Pending submission for review', n, p, notes)

    # ------------- duplicates flagged
    dups = []
    def dup_run(i):
        def f():
            first, last = letters(6), letters(8)
            # existing resident through the normal form
            r = sec.get('/modules/admin/residents/form.php')
            fm = find_form(r.text, 'action=add')
            sec.post('/modules/admin/residents/' + fm['action'], form_data(fm, firstname=first, lastname=last, midname='M', dob='1988-02-03', religion='Catholic', nationality='Filipino', pob_city='Lian',
                     occupation='Clerk', email=last.lower() + '@example.com', contact_no='09171234567', sitio=SITIOS[0], house_no='3'), follow=False)
            rid = sql1("select id from resident_records where lastname='%s'" % last)
            intake(bhw, first, last, dob='1988-02-03')
            d = dup_of(last)
            if not d:
                return False, 'no entry held in the possible-duplicates table'
            dups.append(dict(first=first, last=last, id=int(d[0]), rid=int(rid)))
            queued = sub_of(last)
            return d[1] == 'Waiting' and d[2] == str(rid) and not queued, 'status %s, matches resident %s (expected %s), also in the review queue: %s' % (d[1], d[2], rid, bool(queued))
        return f
    n, p, notes = check([dup_run(i) for i in range(5)])
    RES.record(MOD, 'Duplicate check against resident records', 'A census for an existing resident is held as a possible duplicate, outside the review queue', n, p, notes)

    # ------------- invalid intake
    def bad_intake(i):
        def f():
            last = letters(8)
            before = int(sql1("select count(*) from survey_submissions"))
            kw = [dict(first=letters(4) + '1', last=last), dict(first=letters(5), last=last + '9'), dict(first='', last=last), dict(first=letters(5), last='')][i % 4]
            intake(bhw, kw['first'], kw['last'])
            after = int(sql1("select count(*) from survey_submissions"))
            return after == before, 'invalid survey was saved'
        return f
    n, p, notes = check([bad_intake(i) for i in range(8)])
    RES.record(MOD, 'Census with invalid details', 'Refused with a message; nothing saved', n, p, notes)

    # ------------- resident online survey
    c, _ = resident_login()
    def online(i):
        def f():
            r = c.get('/modules/resident/survey/index.php')
            fm = find_form(r.text, form_id='survey-form')
            if not fm:
                return False, 'no survey form'
            last = 'Resident'
            before = int(sql1("select count(*) from survey_submissions where submitted_by_resident_id=1 or resident_id=1"))
            d = form_data(fm, occupation='Vendor%s' % letters(3))
            c.post('/modules/resident/survey/' + fm['action'], d, follow=False)
            after = int(sql1("select count(*) from survey_submissions where (submitted_by_resident_id=1 or resident_id=1)"))
            pend = int(sql1("select count(*) from survey_submissions where submitted_by_resident_id=1 and submitted_via='Online' and verification_status='Pending'"))
            return pend == 1 and after >= 1, 'pending submissions: %d' % pend
        return f
    n, p, notes = check([online(i) for i in range(3)])
    RES.record(MOD, 'Online census by a resident (submit and resubmit)', 'Saved as one Pending submission; resubmitting updates it, no duplicates', n, p, notes)

    # ------------- review: verify as new
    def verify_new(i):
        def f():
            m = made[i]
            page = sec.get('/modules/admin/survey-review/review.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=decide')
            if not fm:
                return False, 'no decision form'
            d = form_data(fm, merge_mode='new')
            d['decision'] = 'verify'
            sec.post('/modules/admin/survey-review/' + fm['action'], d, follow=False)
            st = sql1("select verification_status from survey_submissions where id=%d" % m['id'])
            cnt = sql1("select count(*) from resident_records where lastname='%s' and firstname='%s' and archive is null" % (m['last'], m['first']))
            return st == 'Verified' and cnt == '1', 'status %s, resident rows %s' % (st, cnt)
        return f
    n, p, notes = check([verify_new(i) for i in range(5)])
    RES.record(RMOD, 'Verify and merge as a new resident', 'The submission is Verified and a resident record is created', n, p, notes)

    def verify_existing(i):
        def f():
            m = dups[i]
            page = sec.get('/modules/admin/survey-review/duplicate.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=dup_merge')
            if not fm:
                return False, 'no merge form on the possible-duplicate page'
            sec.post('/modules/admin/survey-review/' + fm['action'], form_data(fm), follow=False)
            row = sql("select status,resolution,released_submission_id from survey_duplicates where id=%d" % m['id'])[0]
            st = sql1("select verification_status from survey_submissions where id=%s" % row[2]) if row[2] not in ('NULL', '') else None
            cnt = sql1("select count(*) from resident_records where lastname='%s' and archive is null" % m['last'])
            occ = sql1("select occupation from resident_records where id=%d" % m['rid'])
            ok = row[0] == 'Resolved' and row[1] == 'Merged into an existing resident' and st == 'Verified' and cnt == '1' and occ == 'Farmer'
            return ok, 'duplicate %s (%s), submission %s, rows %s, occupation %s' % (row[0], row[1], st, cnt, occ)
        return f
    n, p, notes = check([verify_existing(i) for i in range(5)])
    RES.record(RMOD, 'Verify and merge into an existing resident', 'The existing record is updated and no second record is created', n, p, notes)

    # ------------- verify clean ones (bulk)
    def bulk_run(i):
        def f():
            pair = []
            for _ in range(2):
                first, last = letters(6), letters(8)
                intake(bhw, first, last)
                s = sub_of(last)
                if not s:
                    return False, 'intake not saved'
                pair.append(dict(first=first, last=last, id=int(s[0])))
            tok = sec.csrf('/modules/admin/survey-review/index.php')
            before = int(sql1("select count(*) from resident_records"))
            sec.post('/modules/admin/survey-review/controller.php?action=bulk_verify', {'csrf_token': tok, 'ids[]': [str(p['id']) for p in pair] + [str(made[0]['id'])]}, follow=False)
            states = [sql1("select verification_status from survey_submissions where id=%d" % p['id']) for p in pair]
            rows = [sql1("select count(*) from resident_records where lastname='%s' and archive is null" % p['last']) for p in pair]
            after = int(sql1("select count(*) from resident_records"))
            return states == ['Verified', 'Verified'] and rows == ['1', '1'] and after == before + 2, 'states %s, resident rows %s, new records %d' % (states, rows, after - before)
        return f
    n, p, notes = check([bulk_run(i) for i in range(3)])
    RES.record(RMOD, 'Verify clean ones', 'Every clean submission is Verified with one new resident record; one already decided is left alone', n, p, notes)

    # ------------- possible duplicates: not a duplicate, rejected
    def make_dup():
        first, last = letters(6), letters(8)
        r = sec.get('/modules/admin/residents/form.php')
        fm = find_form(r.text, 'action=add')
        sec.post('/modules/admin/residents/' + fm['action'], form_data(fm, firstname=first, lastname=last, midname='M', dob='1988-02-03', religion='Catholic', nationality='Filipino', pob_city='Lian',
                 occupation='Clerk', email=last.lower() + '@example.com', contact_no='09171234567', sitio=SITIOS[0], house_no='3'), follow=False)
        rid = sql1("select id from resident_records where lastname='%s'" % last)
        intake(bhw, first, last, dob='1988-02-03')
        d = dup_of(last)
        return dict(first=first, last=last, id=int(d[0]), rid=int(rid)) if d and rid else None

    def dup_release(i):
        def f():
            m = make_dup()
            if not m:
                return False, 'no possible duplicate to decide'
            page = sec.get('/modules/admin/survey-review/duplicate.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=dup_release')
            if not fm:
                return False, 'no Not a duplicate form'
            sec.post('/modules/admin/survey-review/' + fm['action'], form_data(fm), follow=False)
            row = sql("select status,resolution,released_submission_id from survey_duplicates where id=%d" % m['id'])[0]
            st = sql1("select verification_status from survey_submissions where id=%s" % row[2]) if row[2] not in ('NULL', '') else None
            return row[0] == 'Resolved' and row[1] == 'Not a duplicate' and st == 'Pending', 'duplicate %s (%s), released submission %s' % (row[0], row[1], st)
        return f
    n, p, notes = check([dup_release(i) for i in range(3)])
    RES.record(RMOD, 'Not a duplicate', 'The entry is resolved and goes to the review queue as a Pending submission', n, p, notes)

    def dup_reject(i):
        def f():
            m = make_dup()
            if not m:
                return False, 'no possible duplicate to decide'
            page = sec.get('/modules/admin/survey-review/duplicate.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=dup_reject')
            if not fm:
                return False, 'no reject form'
            sec.post('/modules/admin/survey-review/' + fm['action'], form_data(fm, reason=''), follow=False)
            still = sql1("select status from survey_duplicates where id=%d" % m['id']) == 'Waiting'
            sec.post('/modules/admin/survey-review/' + fm['action'], form_data(fm, reason='Same person as the record on file'), follow=False)
            row = sql("select status,resolution from survey_duplicates where id=%d" % m['id'])[0]
            cnt = sql1("select count(*) from resident_records where lastname='%s' and archive is null" % m['last'])
            return still and row[0] == 'Resolved' and row[1] == 'Rejected as a duplicate' and cnt == '1', 'without a reason it stayed waiting=%s, then %s (%s), resident rows %s' % (still, row[0], row[1], cnt)
        return f
    n, p, notes = check([dup_reject(i) for i in range(3)])
    RES.record(RMOD, 'Reject duplicate', 'Refused without a reason; with one the entry is resolved and no second record is created', n, p, notes)

    # ------------- reject
    def reject_run(i):
        def f():
            m = made[5 + i]
            page = sec.get('/modules/admin/survey-review/review.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=decide')
            d = form_data(fm, reason='ID number does not match')
            d['decision'] = 'reject'
            sec.post('/modules/admin/survey-review/' + fm['action'], d, follow=False)
            st = sql1("select verification_status from survey_submissions where id=%d" % m['id'])
            cnt = sql1("select count(*) from resident_records where lastname='%s'" % m['last'])
            return st == 'Rejected' and cnt == '0', 'status %s, resident rows %s' % (st, cnt)
        return f
    n, p, notes = check([reject_run(i) for i in range(3)])
    RES.record(RMOD, 'Reject with a reason', 'The submission is Rejected and no resident record is created', n, p, notes)

    def reject_noreason(i):
        def f():
            m = made[8 + i]
            page = sec.get('/modules/admin/survey-review/review.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=decide')
            d = form_data(fm, reason='')
            d['decision'] = 'reject'
            sec.post('/modules/admin/survey-review/' + fm['action'], d, follow=False)
            st = sql1("select verification_status from survey_submissions where id=%d" % m['id'])
            return st == 'Pending', 'rejected without a reason'
        return f
    n, p, notes = check([reject_noreason(i) for i in range(2)])
    RES.record(RMOD, 'Reject without a reason', 'Refused: a reason is required', n, p, notes)

    # ------------- already decided
    def again(i):
        def f():
            m = made[i]
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', sec.get('/modules/admin/survey-review/index.php').text).group(1)
            before = sql1("select count(*) from resident_records")
            sec.post('/modules/admin/survey-review/controller.php?action=decide', {'csrf_token': tok, 'id': m['id'], 'decision': 'verify', 'merge_mode': 'new'}, follow=False)
            after = sql1("select count(*) from resident_records")
            return before == after, 'a decided submission was merged again'
        return f
    n, p, notes = check([again(i) for i in range(3)])
    RES.record(RMOD, 'Decide a submission twice', 'Refused: already decided', n, p, notes)

    # ------------- role rules
    def bhw_decide(i):
        def f():
            m = made[8 + i if 8 + i < len(made) else 9]
            tok = bhw.csrf('/modules/admin/survey-review/bhw-intake.php')
            r = bhw.post('/modules/admin/survey-review/controller.php?action=decide', {'csrf_token': tok, 'id': m['id'], 'decision': 'verify', 'merge_mode': 'new'}, follow=False)
            st = sql1("select verification_status from survey_submissions where id=%d" % m['id'])
            return r.status in (403, 302) and st == 'Pending', 'BHW could decide (status %s)' % st
        return f
    n, p, notes = check([bhw_decide(i) for i in range(2)])
    RES.record(RMOD, 'Health worker tries to decide', 'Refused: only the Secretary decides', n, p, notes)

    def list_view(i):
        def f():
            r = sec.get('/modules/admin/survey-review/index.php')
            r2 = bhw.get('/modules/admin/survey-review/index.php')
            return r.status == 200 and r2.status == 200, 'list not opened'
        return f
    n, p, notes = check([list_view(i) for i in range(5)])
    RES.record(RMOD, 'View the review queue', 'The Secretary and the health worker can open the queue', n, p, notes)


if __name__ == '__main__':
    run()
