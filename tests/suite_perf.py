"""Performance check: how fast the main pages answer with a few thousand residents in the database."""
import sys, time, random, statistics
from tl import *
from suite_crud import RES, letters, login

LIMIT = 2.0   # seconds


def run():
    set_env(OTP_ENABLED=0)
    sec = login('mock.secretary')
    cha = login('mock.chairman')
    have = int(sql1("select count(*) from resident_records"))
    need = max(0, 3000 - have)
    vals = []
    for i in range(need):
        yr = random.randint(1940, 2015)
        vals.append("('Perf%s','Test%s','%d-0%d-1%d','%s','%s','Sitio %d','%s','Verified',now())" % (letters(4), letters(5) + str(i), yr, random.randint(1, 9), random.randint(0, 9), random.choice(['Male', 'Female']),
                                                                                                    random.choice(['Single', 'Married']), random.randint(1, 5), random.choice(['Voter', 'Non-Voter'])))
    for k in range(0, len(vals), 100):
        sql("insert into resident_records (firstname,lastname,dob,gender,civil_status,sitio,voter_status,verification_status,date_added) values " + ','.join(vals[k:k + 100]))
    total = int(sql1("select count(*) from resident_records"))
    pages = [
        ('Resident list', sec, '/modules/admin/residents/index.php'),
        ('Resident search', sec, '/modules/admin/residents/index.php?q=Perf'),
        ('Population report', sec, '/modules/admin/reports/population.php'),
        ('Population report export (CSV, all residents)', sec, '/modules/admin/reports/population.php?export=csv'),
        ('Senior citizen report', sec, '/modules/admin/reports/senior-citizen.php'),
        ('Audit trail', cha, '/modules/admin/reports/audit-trail.php'),
        ('Document request form (resident side)', None, '/modules/resident/document-request/index.php?tab=request'),
        ('Public document verification page', Client(), '/modules/verify-document.php'),
    ]
    from suite_resident import resident_login
    rc, _ = resident_login()
    for name, c, path in pages:
        c = c or rc
        times = []
        for i in range(10):
            t = time.time()
            r = c.get(path)
            times.append(time.time() - t)
            assert r.status == 200
        avg = statistics.mean(times)
        RES.record('Performance', name, 'Opens in under %.0f seconds with %d residents on record' % (LIMIT, total), 10, 10 if max(times) < LIMIT else sum(1 for x in times if x < LIMIT), 'average %.2f s, slowest %.2f s' % (avg, max(times)))
    sql("delete from resident_records where firstname like 'Perf%' and lastname like 'Test%'")


if __name__ == '__main__':
    run()
