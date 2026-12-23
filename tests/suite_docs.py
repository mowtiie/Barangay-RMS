"""Module tests: Document Request (walk-in issuance, view, print, revoke, extra copy, QR verification), Revenue."""
import sys, re, random
from tl import *
from suite_crud import RES, letters, listed, login, N

DT = {1: (150, 1), 2: (100, 8), 3: (150, 14), 4: (100, 20)}   # doc type -> (fee, a valid purpose id)
MOD = 'Document Request Module'


def issue(sec, doc_type=None, last=None, copies='1', expect_ok=True, payment=None, **extra):
    dt = doc_type or random.choice([1, 2, 3, 4])
    fee, purpose = DT[dt]
    last = last or letters(8)
    r = sec.get('/modules/admin/document-requests/walkin.php')
    f = find_form(r.text, 'issue_walkin')
    over = dict(firstname=letters(5), lastname=last, midname='M', dob='1992-03-04', pob_city='Lian', contactno='0917%07d' % random.randint(0, 9999999),
                email=last.lower() + '@example.com', house_no='5', sitio=SITIOS[0], doc_type=str(dt), purpose_choice=str(purpose), copies=copies,
                payment_type=payment or sql1("select id from payment_type where type_name='Cash'"), emergency_name=letters(5) + ' ' + letters(5), emergency_contact='09181234567')
    over.update(extra)
    d = form_data(f, **over)
    res = sec.post('/modules/admin/document-requests/' + f['action'], d, follow=False)
    row = sql("select id, ref_code, qr_code_value, copies_allowed from document_request where lastname='%s' order by id desc limit 1" % last)
    return (row[0] if row else None), last, res


def run():
    set_env(OTP_ENABLED=0)
    sec = login('mock.secretary')
    cha = login('mock.chairman')
    made = []

    # ---- Add (walk-in issuance) ----
    def add_run(i):
        def f():
            row, last, res = issue(sec, doc_type=(i % 4) + 1)
            if not row:
                msg = flash(sec.get(res.location).text) if res.location else res.status
                return False, 'not issued: %s' % (msg[:1] if isinstance(msg, list) else msg)
            made.append(dict(id=int(row[0]), ref=row[1], qr=row[2], last=last))
            t = sql("select count(*) from transactions where docreq_id=%s and amount>0" % row[0])[0][0]
            return t == '1', 'no payment record'
        return f
    n, p, notes = check([add_run(i) for i in range(N)])
    RES.record(MOD, 'Add (walk-in request: issue on the spot)', 'Walk-in document is issued and the payment is recorded', n, p, notes)

    # ---- Amount: the walk-in fee per copy x copies, not editable ----
    copy_fee = float(sql1("select setting_value from barangay_settings where setting_key='walkin_copy_fee'") or 10)
    def amount_run(i):
        def f():
            copies = str(i % 4 + 1)
            row, last, res = issue(sec, copies=copies, amount='999', fee_waived='1', fee_note='tampered')   # a posted amount or waiver is ignored
            if not row:
                return False, 'not issued'
            got = float(sql1("select amount from transactions where docreq_id=%s" % row[0]) or -1)
            return abs(got - copy_fee * int(copies)) < 0.005, 'amount %s for %s copies at %s' % (got, copies, copy_fee)
        return f
    n, p, notes = check([amount_run(i) for i in range(6)])
    RES.record(MOD, 'Walk-in amount is the walk-in fee per copy times the copies', 'The amount recorded is the fee per copy x copies; an amount or waiver sent by the form is ignored', n, p, notes)

    page = sec.get('/modules/admin/document-requests/walkin.php').text
    plain = 'fee_waived' not in page and 'fee_note' not in page and re.search(r'<output[^>]*id="amount"', page) is not None
    RES.record(MOD, 'Walk-in form has no waiver and a read-only amount', 'No waiver box or reason field; the amount is shown, not an input', 1, 1 if plain else 0, '' if plain else 'waiver or amount input still on the page')

    # ---- E-Wallet or Bank Transfer at the counter goes through PayMongo ----
    def online_run(i):
        def f():
            kind, method = [('E-Wallet', 'gcash'), ('Bank Transfer', 'dob')][i % 2]
            copies = str(i % 3 + 1)
            row, last, res = issue(sec, copies=copies, payment=sql1("select id from payment_type where type_name='%s'" % kind))
            if not row:
                return False, 'not saved'
            st = sql("select s.status_name, dr.paymongo_link_id, dr.fee_charged from document_request dr join document_request_status s on s.id = dr.docreq_status where dr.id=%s" % row[0])[0]
            if st[0] != 'Awaiting Payment' or st[1] in (None, 'NULL') or 'walkin-pay.php' not in res.location:
                return False, 'not waiting for payment: %s' % st
            webhook(st[1], float(st[2]), method=method)
            after = sql1("select s.status_name from document_request dr join document_request_status s on s.id = dr.docreq_status where dr.id=%s" % row[0])
            n_copies = sql1("select count(*) from document_copies where docreq_id=%s" % row[0])
            paid = sql1("select p.type_name from transactions t join payment_type p on p.id = t.payment_type where t.docreq_id=%s" % row[0])
            return after == 'Completed' and n_copies == copies and paid == kind, 'status %s, copies %s of %s, paid by %s' % (after, n_copies, copies, paid)
        return f
    n, p, notes = check([online_run(i) for i in range(6)])
    RES.record(MOD, 'Walk-in paid by E-Wallet or Bank Transfer through PayMongo', 'Waits for payment, then is issued with its numbered copies and the method used is recorded', n, p, notes)

    def cancel_run(i):
        def f():
            row, last, res = issue(sec, payment=sql1("select id from payment_type where type_name='E-Wallet'"))
            if not row:
                return False, 'not saved'
            tok = sec.csrf('/modules/admin/document-requests/walkin-pay.php?id=%s' % row[0])
            sec.post('/modules/admin/document-requests/controller.php?action=cancel_walkin_pay', {'csrf_token': tok, 'id': row[0]}, follow=False)
            gone = sql1("select archive is not null from document_request where id=%s" % row[0])
            copies = sql1("select count(*) from document_copies where docreq_id=%s" % row[0])
            return gone == '1' and copies == '0', 'archived %s, copies %s' % (gone, copies)
        return f
    n, p, notes = check([cancel_run(i) for i in range(3)])
    RES.record(MOD, 'Cancel an unpaid walk-in payment', 'The request is archived and nothing is issued', n, p, notes)

    # ---- Search ----
    def search_run(i):
        def f():
            m = made[i % len(made)]
            r = sec.get('/modules/admin/document-requests/index.php?q=%s' % m['ref'])
            return m['last'].lower() in r.text.lower(), 'issued document not found by reference'
        return f
    n, p, notes = check([search_run(i) for i in range(N)]) if made else (0, 0, 'nothing issued')
    RES.record(MOD, 'Search', 'Show the issued document that was searched', n, p, notes)

    # ---- View ----
    def view_run(i):
        def f():
            m = made[i % len(made)]
            r = sec.get('/modules/admin/document-requests/view.php?id=%d' % m['id'])
            return r.status == 200 and m['ref'] in r.text, 'details missing'
        return f
    n, p, notes = check([view_run(i) for i in range(N)]) if made else (0, 0, 'nothing issued')
    RES.record(MOD, 'View (details)', 'Show the complete details of each document', n, p, notes)

    # ---- Print / reprint ----
    def print_run(i):
        def f():
            m = made[i % len(made)]
            r = sec.get('/modules/admin/document-requests/print.php?id=%d' % m['id'])
            ok = r.status == 200 and ('Republic of the Philippines' in r.text or 'BARANGAY' in r.text.upper()) and m['last'].lower() in r.text.lower()
            has_qr = '<svg' in r.text or 'qr' in r.text.lower()
            return ok and has_qr, 'printout missing details or QR (status %s)' % r.status
        return f
    n, p, notes = check([print_run(i) for i in range(N)]) if made else (0, 0, 'nothing issued')
    RES.record(MOD, 'Print (generated document)', 'Printable document with the resident details and a QR code', n, p, notes)

    # ---- QR verification (public page) ----
    def qr_run(i):
        def f():
            m = made[i % len(made)]
            t = Client().get('/modules/verify-document.php?code=' + m['qr']).text
            return 'Genuine document' in t and m['ref'] in t, 'verification page did not confirm the document'
        return f
    n, p, notes = check([qr_run(i) for i in range(N)]) if made else (0, 0, 'nothing issued')
    RES.record('QR Verification', 'Scan QR code / open verification link', 'The page confirms the document is genuine and shows its details', n, p, notes)

    def ref_run(i):
        def f():
            m = made[i % len(made)]
            t = Client().get('/modules/verify-document.php?code=' + m['ref']).text
            return 'Genuine document' in t, 'reference code not accepted'
        return f
    n, p, notes = check([ref_run(i) for i in range(5)]) if made else (0, 0, 'nothing issued')
    RES.record('QR Verification', 'Enter the reference code by hand', 'The same result as scanning the QR code', n, p, notes)

    def qr_bad(i):
        def f():
            t = Client().get('/modules/verify-document.php?code=' + ''.join(random.choice('abcdef0123456789') for _ in range(32))).text
            return 'No matching document' in t and 'Genuine document' not in t, 'unknown code not refused'
        return f
    n, p, notes = check([qr_bad(i) for i in range(5)])
    RES.record('QR Verification', 'Unknown code', 'The page says there is no matching document', n, p, notes)

    # guessing reference codes is rate limited
    sql("delete from document_verify_attempts")
    c = Client()
    seen_limit = False
    for i in range(40):
        t = c.get('/modules/verify-document.php?code=' + ''.join(random.choice('ABCDEFGHJKMNPQRSTUVWXYZ23456789') for _ in range(6))).text
        if re.search(r'too many|try again|slow down|later', t, re.I):
            seen_limit = True
            break
    RES.record('QR Verification', 'Many wrong reference codes in a row', 'The visitor is slowed down (guess limit)', 1, 1 if seen_limit else 0, '' if seen_limit else 'no limit after 40 wrong guesses')
    sql("delete from document_verify_attempts")

    # ---- Reprint ----
    def reprint_run(i):
        def f():
            m = made[10 + i] if len(made) > 10 + i else made[i]
            before = sql1('select count(*) from document_copies where docreq_id=%d' % m['id'])
            page = sec.get('/modules/admin/document-requests/view.php?id=%d' % m['id'])
            fm = find_form(page.text, 'action=reprint')
            if not fm:
                return False, 'no reprint button'
            sec.post('/modules/admin/document-requests/' + fm['action'], form_data(fm), follow=False)
            after = sql1('select count(*) from document_copies where docreq_id=%d' % m['id'])
            return int(after) == int(before) + 1, 'copy not recorded'
        return f
    n, p, notes = check([reprint_run(i) for i in range(5)]) if made else (0, 0, 'nothing issued')
    RES.record(MOD, 'Reprint a walk-in document', 'A new numbered copy is recorded', n, p, notes)

    # ---- Revoke ----
    def revoke_run(i):
        def f():
            m = made[i]
            page = sec.get('/modules/admin/document-requests/view.php?id=%d' % m['id'])
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
            sec.post('/modules/admin/document-requests/controller.php?action=revoke&id=%d' % m['id'], {'csrf_token': tok, 'reason': 'Issued by mistake (test)'}, follow=False)
            st = sql1("select drs.status_name from document_request dr join document_request_status drs on drs.id=dr.docreq_status where dr.id=%d" % m['id'])
            v = Client().get('/modules/verify-document.php?code=' + m['qr']).text
            return st == 'Revoked' and 'Revoked: not valid' in v, 'status=%s' % st
        return f
    n, p, notes = check([revoke_run(i) for i in range(5)]) if made else (0, 0, 'nothing issued')
    RES.record(MOD, 'Revoke an issued document', 'Status becomes Revoked and the QR page shows it as revoked', n, p, notes)

    # revoke without a reason is refused
    def revoke_noreason(i):
        def f():
            m = made[5 + i]
            page = sec.get('/modules/admin/document-requests/view.php?id=%d' % m['id'])
            tok = re.search(r'name="csrf_token"\s+value="([0-9a-f]+)"', page.text).group(1)
            sec.post('/modules/admin/document-requests/controller.php?action=revoke&id=%d' % m['id'], {'csrf_token': tok, 'reason': ''}, follow=False)
            st = sql1("select drs.status_name from document_request dr join document_request_status drs on drs.id=dr.docreq_status where dr.id=%d" % m['id'])
            return st != 'Revoked', 'revoked without a reason'
        return f
    n, p, notes = check([revoke_noreason(i) for i in range(3)]) if len(made) >= 8 else (0, 0, 'not enough issued')
    RES.record(MOD, 'Revoke without a reason', 'Refused: a reason is required', n, p, notes)

    # ---- Validation ----
    def bad_issue(i):
        def f():
            tag = letters(8)
            r = sec.get('/modules/admin/document-requests/walkin.php')
            f_ = find_form(r.text, 'issue_walkin')
            base = dict(firstname=letters(5), lastname=tag, dob='1992-03-04', pob_city='Lian', contactno='09171234567', house_no='5', sitio=SITIOS[0], doc_type='2', purpose_choice='8', copies='1', amount='100',
                        payment_type='4', emergency_name='A B', emergency_contact='09181234567')
            kind = i % 4
            if kind == 0:
                base['firstname'] = letters(4) + '1'
            elif kind == 1:
                base['lastname'] = tag[:6] + '123'
                tag = base['lastname']
            elif kind == 2:
                base['dob'] = '2090-01-01'   # walk-ins no longer ask a contact number (no document prints it)
            else:
                base['doc_type'] = ''
            res = sec.post('/modules/admin/document-requests/' + f_['action'], form_data(f_, **base), follow=False)
            n_rows = sql1("select count(*) from document_request where lastname='%s' or firstname='%s'" % (tag, base['firstname']))
            return n_rows == '0', 'invalid walk-in was issued (%s)' % ['digit in first name', 'digits in last name', 'birth date in the future', 'no document'][kind]
        return f
    n, p, notes = check([bad_issue(i) for i in range(8)])
    RES.record(MOD, 'Walk-in with invalid details', 'Refused with a message; nothing is issued', n, p, notes)

    # ---- Blotter check on a Barangay Clearance ----
    def blotter_run(i):
        def f():
            fn, ln = letters(6), letters(7)
            r = sec.get('/modules/admin/blotters/form.php')
            bf = find_form(r.text, 'action=add')
            sec.post('/modules/admin/blotters/' + bf['action'], form_data(bf, blotter_owner_firstname=letters(5), blotter_owner_lastname=letters(6), blotter_to_firstname=fn, blotter_to_lastname=ln,
                                                                                 reason_choice='other', reason_other='Dispute ' + letters(4), blotter_desc='Test dispute', date_filed='2026-10-01'), follow=False)
            r = sec.get('/modules/admin/document-requests/walkin.php')
            f_ = find_form(r.text, 'issue_walkin')
            d = form_data(f_, firstname=fn, lastname=ln, midname='', dob='1990-01-01', pob_city='Lian', contactno='09171234567', house_no='1', sitio=SITIOS[0], doc_type='1', purpose_choice='1', copies='1', amount='150',
                          payment_type='4', emergency_name='A B', emergency_contact='09181234567')
            res = sec.post('/modules/admin/document-requests/' + f_['action'], d, follow=False)
            issued = sql1("select count(*) from document_request where lastname='%s'" % ln)
            return issued == '0', 'Clearance issued even though a blotter names the person'
        return f
    n, p, notes = check([blotter_run(i) for i in range(5)])
    RES.record(MOD, 'Barangay Clearance with a matching blotter', 'The system warns and does not issue until the Secretary confirms', n, p, notes)

    # ---- Revenue ----
    def rev_search(i):
        def f():
            m = made[i % len(made)]
            r = sec.get('/modules/admin/revenue/index.php?q=' + m['last'])
            return listed(r.text, m['last']) or m['last'].lower() in r.text.lower(), 'transaction not found'
        return f
    n, p, notes = check([rev_search(i) for i in range(N)]) if made else (0, 0, 'nothing issued')
    RES.record('Revenue Records Module', 'Search', 'Show the transaction that was searched', n, p, notes)

    def rev_view(i):
        def f():
            r = sec.get('/modules/admin/revenue/index.php')
            ok = r.status == 200 and ('Total' in r.text or 'total' in r.text)
            return ok, 'revenue list/total missing'
        return f
    n, p, notes = check([rev_view(i) for i in range(5)])
    RES.record('Revenue Records Module', 'View (transactions and total)', 'Show the transactions with a correct total', n, p, notes)

    def rev_total(i):
        def f():
            start, end = sql('select curdate() - interval 30 day, curdate()')[0]
            r = sec.get('/modules/admin/revenue/index.php?from=%s&to=%s' % (start, end))
            t = html.unescape(re.sub(r'<[^>]+>', ' ', r.text))
            sources = [('transactions', 'transac_date', 'amount'), ('court_reservation_transactions', 'transac_date', 'amount'), ('blotters', 'fee_paid_at', 'fee_amount')]
            db_total = sum(float(sql1("select coalesce(sum(%s),0) from %s where date(%s) between '%s' and '%s'" % (amount, table, day, start, end)) or 0) for table, day, amount in sources)
            m = re.findall(r'Total \([^)]*\)\s*₱([\d,]+\.\d{2})', t)
            shown = [float(x.replace(',', '')) for x in m]
            return any(abs(s - db_total) < 0.01 for s in shown), 'total shown %s, database %s' % (shown, db_total)
        return f
    n, p, notes = check([rev_total(i) for i in range(5)])
    RES.record('Revenue Records Module', 'Total with a date range', 'The total equals the sum of the transactions in the range', n, p, notes)

    json.dump(made, open(os.path.join(SCR, 'made_docs.json'), 'w'))


if __name__ == '__main__':
    run()
