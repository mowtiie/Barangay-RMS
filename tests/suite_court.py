"""Court reservation tests: resident booking (stand-in PayMongo), webhook, staff cancel/reschedule/refund, blocked dates."""
import sys, re, random, datetime
from tl import *
from suite_crud import RES, letters, listed, login, N
from suite_resident import resident_login

MOD = 'Court Reservation Module in Resident Page'
SMOD = 'Court Reservations Module (staff)'
FEE = 300


def day(n):
    return (datetime.date.today() + datetime.timedelta(days=n)).isoformat()


def book(c, date, start='09:00', end='11:00', purpose='Basketball practice', accept='1'):
    r = c.get('/modules/resident/court-reservation/index.php?date=' + date)
    f = find_form(r.text, form_id='booking-form')
    if not f:
        return None, 'no booking form for %s' % date
    over = dict(reservation_date=date, time_start=start, time_end=end, purpose=purpose)
    if accept:
        over['accept_policy'] = accept
    d = form_data(f, **over)
    d.pop('accept_policy', None) if not accept else None
    res = c.post('/modules/resident/court-reservation/' + f['action'], d, follow=False)
    return res, ''


def latest():
    row = sql("select id,status,paymongo_link_id,ref_code,reservation_date from court_reservations order by id desc limit 1")
    return row[0] if row else None


def run():
    set_env(OTP_ENABLED=0)
    c, _ = resident_login()
    sec = login('mock.secretary')
    sql("delete from court_reservation_reschedules")
    sql("delete from email_log where court_transaction_id is not null")
    sql("delete from court_reservation_transactions")
    sql("delete from court_reservations")
    sql("delete from court_blocked_dates")
    made = []

    # ---------------- resident: book ----------------
    def book_run(i):
        def f():
            date = day(3 + i)
            before = int(sql1("select count(*) from court_reservations"))
            res, err = book(c, date, '0%d:00' % (6 + (i % 3)), '1%d:00' % (i % 3))
            if res is None:
                return False, err
            after = int(sql1("select count(*) from court_reservations"))
            if after != before + 1:
                msg = flash(c.get(res.location).text)[:1] if res.location else res.status
                return False, 'not saved: %s' % msg
            rid, st, link, ref, rdate = latest()
            made.append(dict(id=int(rid), link=link, ref=ref, date=rdate))
            return st == 'Pending Payment' and link not in ('NULL', None), 'status %s link %s' % (st, link)
        return f
    n, p, notes = check([book_run(i) for i in range(10)])
    RES.record(MOD, 'Book a date (pending payment)', 'The reservation is saved as Pending Payment with a payment link', n, p, notes)

    # ---------------- invalid bookings ----------------
    cases = [
        ('overlapping time on a booked date', lambda: book(c, made[0]['date'], '09:30', '10:30')),
        ('a past date', lambda: book(c, day(-2), '09:00', '11:00')),
        ('end before start', lambda: book(c, day(15), '11:00', '09:00')),
        ('before opening hours', lambda: book(c, day(15), '03:00', '04:00')),
        ('after closing hours', lambda: book(c, day(15), '22:00', '23:59')),
        ('no purpose', lambda: book(c, day(15), '09:00', '11:00', purpose='')),
        ('policy not accepted', lambda: book(c, day(15), '09:00', '11:00', accept='')),
        ('beyond the booking window', lambda: book(c, day(400), '09:00', '11:00')),
    ]
    def invalid(name, fn):
        def f():
            before = int(sql1("select count(*) from court_reservations"))
            fn()
            after = int(sql1("select count(*) from court_reservations"))
            return after == before, '%s was accepted' % name
        return f
    n, p, notes = check([invalid(nm, fn) for nm, fn in cases for _ in range(2)])
    RES.record(MOD, 'Booking with invalid details', 'Refused with a message: overlap, past date, bad times, no purpose, policy not accepted, outside the window', n, p, notes)

    # ---------------- pay (webhook) ----------------
    def pay_run(i):
        def f():
            m = made[i]
            r = webhook(m['link'], FEE)
            st = sql1("select status from court_reservations where id=%d" % m['id'])
            tx = sql1("select count(*) from court_reservation_transactions where reservation_id=%d and amount=%d" % (m['id'], FEE))
            return r.status == 200 and st == 'Confirmed' and tx == '1', 'webhook %s status %s transactions %s' % (r.status, st, tx)
        return f
    n, p, notes = check([pay_run(i) for i in range(8)])
    RES.record(MOD, 'Payment confirmed (reservation confirmed)', 'Paid reservation becomes Confirmed (no staff approval) and a payment record is saved', n, p, notes)

    # webhook twice
    def twice(i):
        def f():
            m = made[i]
            webhook(m['link'], FEE)
            tx = sql1("select count(*) from court_reservation_transactions where reservation_id=%d" % m['id'])
            return tx == '1', '%s payment records' % tx
        return f
    n, p, notes = check([twice(i) for i in range(4)])
    RES.record(MOD, 'Same payment confirmed twice', 'Only one payment record is kept', n, p, notes)

    # a payment of a different amount is recorded as paid and flagged in the Audit Trail
    def mismatch(i):
        def f():
            m = made[8 + i]
            r = webhook(m['link'], FEE + 25.5)
            st = sql1("select status from court_reservations where id=%d" % m['id'])
            amt = sql1("select amount from court_reservation_transactions where reservation_id=%d" % m['id'])
            logged = sql1("select count(*) from user_logs where description like 'Payment amount mismatch, Court reservation #%d:%%'" % m['id'])
            return st == 'Confirmed' and float(amt) == FEE + 25.5 and logged != '0', 'status %s recorded %s audit rows %s' % (st, amt, logged)
        return f
    n, p, notes = check([mismatch(i) for i in range(2)])
    RES.record(MOD, 'Payment of a different amount', 'The amount PayMongo reports is recorded and the difference is written to the Audit Trail', n, p, notes)

    # my reservations
    def mine(i):
        def f():
            m = made[i]
            r = c.get('/modules/resident/court-reservation/index.php#my-reservations')
            r2 = c.get('/modules/resident/court-reservation/my-reservations.php')
            return m['ref'] in r.text or m['ref'] in r2.text, 'reservation not listed'
        return f
    n, p, notes = check([mine(i) for i in range(8)])
    RES.record(MOD, 'View my reservations', 'The resident sees each reservation with its status', n, p, notes)

    # ---------------- staff ----------------
    def s_search(i):
        def f():
            m = made[i]
            r = sec.get('/modules/admin/court-reservations/index.php?q=' + m['ref'])
            return m['ref'] in r.text and 'Confirmed' in r.text, 'reservation not found'
        return f
    n, p, notes = check([s_search(i) for i in range(8)])
    RES.record(SMOD, 'Search', 'Show the reservation that was searched', n, p, notes)

    def s_view(i):
        def f():
            m = made[i]
            r = sec.get('/modules/admin/court-reservations/view.php?id=%d' % m['id'])
            return r.status == 200 and m['ref'] in r.text, 'details missing'
        return f
    n, p, notes = check([s_view(i) for i in range(8)])
    RES.record(SMOD, 'View (details)', 'Show the complete details of each reservation', n, p, notes)

    # reschedule
    def resched(i):
        def f():
            m = made[i]
            new_date = day(20 + i)
            page = sec.get('/modules/admin/court-reservations/view.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=reschedule')
            if not fm:
                return False, 'no reschedule form'
            d = form_data(fm, id=str(m['id']), new_date=new_date, new_time_start='13:00', new_time_end='15:00', requested_by='Barangay', reason='Court needed for a barangay event')
            sec.post('/modules/admin/court-reservations/' + fm['action'], d, follow=False)
            row = sql("select reservation_date,time_start from court_reservations where id=%d" % m['id'])[0]
            log = sql1("select count(*) from court_reservation_reschedules where reservation_id=%d" % m['id'])
            m['date'] = new_date
            return row[0] == new_date and '13:00' in row[1] and log == '1', 'row %s, log %s' % (row, log)
        return f
    n, p, notes = check([resched(i) for i in range(5)])
    RES.record(SMOD, 'Reschedule a confirmed reservation', 'The new date and time are saved and the change is logged', n, p, notes)

    def resched_conflict(i):
        def f():
            a, b = made[5 + i], made[0]
            page = sec.get('/modules/admin/court-reservations/view.php?id=%d' % a['id'])
            fm = find_form(page.text, 'action=reschedule')
            if not fm:
                return False, 'no reschedule form'
            d = form_data(fm, id=str(a['id']), new_date=b['date'], new_time_start='13:30', new_time_end='14:30', requested_by='Barangay', reason='Test clash')
            sec.post('/modules/admin/court-reservations/' + fm['action'], d, follow=False)
            row = sql1("select reservation_date from court_reservations where id=%d" % a['id'])
            return row != b['date'], 'moved onto an already booked slot'
        return f
    n, p, notes = check([resched_conflict(i) for i in range(3)])
    RES.record(SMOD, 'Reschedule onto a booked slot', 'Refused (no double booking)', n, p, notes)

    # cancel + refund
    def cancel_run(i):
        def f():
            m = made[i]
            page = sec.get('/modules/admin/court-reservations/view.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=cancel')
            if not fm:
                return False, 'no cancel form'
            sec.post('/modules/admin/court-reservations/' + fm['action'], form_data(fm, id=str(m['id']), cancel_reason='Court under repair'), follow=False)
            row = sql("select status,refund_status from court_reservations where id=%d" % m['id'])[0]
            return row[0] == 'Cancelled' and row[1] not in ('NULL', None, ''), 'status %s refund %s' % tuple(row)
        return f
    n, p, notes = check([cancel_run(i) for i in range(4)])
    RES.record(SMOD, 'Cancel a paid reservation', 'Status becomes Cancelled and a refund is marked as due', n, p, notes)

    def refund_run(i):
        def f():
            m = made[i]
            page = sec.get('/modules/admin/court-reservations/view.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=mark_refunded')
            if not fm:
                return False, 'no refund form'
            over = sec.post('/modules/admin/court-reservations/' + fm['action'], form_data(fm, id=str(m['id']), refund_note='GCash refund done by hand', refunded_on=day(0), refund_amount='99999.00'), follow=False)
            still = sql1("select refund_status from court_reservations where id=%d" % m['id'])
            sec.post('/modules/admin/court-reservations/' + fm['action'], form_data(fm, id=str(m['id']), refund_note='GCash refund done by hand', refunded_on=day(0), refund_amount=sql1("select amount from court_reservation_transactions where reservation_id=%d" % m['id'])), follow=False)
            rs, amt = sql("select refund_status, refund_amount from court_reservations where id=%d" % m['id'])[0]
            return still == 'Due' and rs == 'Refunded' and float(amt) > 0, 'over-large refund left status %s; final %s amount %s' % (still, rs, amt)
        return f
    n, p, notes = check([refund_run(i) for i in range(4)])
    RES.record(SMOD, 'Record a manual refund', 'A refund above the amount paid is refused; refund status goes from Refund due to Refunded with the amount saved', n, p, notes)

    # blocked dates
    blocked = []
    def block_run(i):
        def f():
            d = day(40 + i)
            page = sec.get('/modules/admin/court-reservations/blocked-dates.php')
            fm = find_form(page.text, 'action=block')
            if not fm:
                return False, 'no block form'
            sec.post('/modules/admin/court-reservations/' + fm['action'], form_data(fm, blocked_date=d, reason='Barangay fiesta'), follow=False)
            ok = sql1("select count(*) from court_blocked_dates where blocked_date='%s'" % d) == '1'
            if ok:
                blocked.append(d)
            return ok, 'date not blocked'
        return f
    n, p, notes = check([block_run(i) for i in range(5)])
    RES.record(SMOD, 'Block a date (event or holiday)', 'The date is saved as unavailable', n, p, notes)

    def blocked_book(i):
        def f():
            before = int(sql1("select count(*) from court_reservations"))
            book(c, blocked[i], '09:00', '11:00')
            after = int(sql1("select count(*) from court_reservations"))
            return after == before, 'booked on a blocked date'
        return f
    n, p, notes = check([blocked_book(i) for i in range(len(blocked))]) if blocked else (0, 0, 'no blocked dates')
    RES.record(MOD, 'Booking on a blocked date', 'Refused', n, p, notes)

    def unblock(i):
        def f():
            d = blocked[i]
            bid = sql1("select id from court_blocked_dates where blocked_date='%s'" % d)
            page = sec.get('/modules/admin/court-reservations/blocked-dates.php')
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
            sec.post('/modules/admin/court-reservations/controller.php?action=unblock', {'csrf_token': tok, 'id': bid}, follow=False)
            return sql1("select count(*) from court_blocked_dates where id=%s" % bid) == '0', 'date still blocked'
        return f
    n, p, notes = check([unblock(i) for i in range(len(blocked))]) if blocked else (0, 0, 'no blocked dates')
    RES.record(SMOD, 'Unblock a date', 'The date is open again', n, p, notes)

    # unpaid reservations expire
    def expire(i):
        def f():
            date = day(60 + i)
            book(c, date, '09:00', '11:00')
            rid = latest()[0]
            sql("update court_reservations set payment_expires_at = now() - interval 5 minute where id=%s" % rid)
            sec.get('/modules/admin/court-reservations/index.php')
            c.get('/modules/resident/court-reservation/index.php?date=' + date)
            st = sql1("select status from court_reservations where id=%s" % rid)
            res, err = book(c, date, '09:00', '11:00')
            reuse = sql1("select count(*) from court_reservations where reservation_date='%s' and status in ('Pending Payment','Confirmed')" % date)
            return st == 'Expired' and reuse == '1', 'status %s, live bookings on that date %s' % (st, reuse)
        return f
    n, p, notes = check([expire(i) for i in range(3)])
    RES.record(MOD, 'Unpaid reservation passes the payment window', 'It expires and the slot becomes free again', n, p, notes)

    # late payment after expiry should not confirm an expired slot blindly (record what happens)
    json.dump(made, open(os.path.join(SCR, 'made_court.json'), 'w'))


if __name__ == '__main__':
    run()
