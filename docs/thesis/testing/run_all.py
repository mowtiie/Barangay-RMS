"""Rebuild the isolated test copy of the app from the repository, reset its database, and run every suite from scratch."""
import os, re, subprocess, sys, time, json, shutil

SCR = os.path.dirname(os.path.abspath(__file__))
os.chdir(SCR)
PHP = 'C:/xampp/php/php.exe'
MYSQL = 'C:/xampp/mysql/bin/mysql.exe'


def port_pids(port):
    out = subprocess.run(['netstat', '-ano'], capture_output=True, text=True).stdout
    pids = set()
    for line in out.splitlines():
        if (':%d ' % port) in line and 'LISTENING' in line:
            pids.add(line.split()[-1])
    return pids


def kill_port(port):
    for pid in port_pids(port):
        subprocess.run(['taskkill', '/F', '/PID', pid], capture_output=True)


def main(only=None):
    kill_port(8099)
    time.sleep(1)
    # 1. fresh copy of the repository
    subprocess.run([sys.executable, '-X', 'utf8', 'mk_testapp.py'], check=True)
    app = os.path.join(SCR, 'testapp')
    open(os.path.join(app, '.env'), 'w').write('\n'.join([
        'DB_HOST=localhost', 'DB_NAME=census_test', 'DB_USER=root', 'DB_PASS=', 'APP_TIMEZONE=', 'BASE_URL=', 'APP_BASE_URL=http://127.0.0.1:8099',
        'PAYMONGO_SECRET_KEY=sk_test_dummy', 'PAYMONGO_PUBLIC_KEY=pk_test_dummy', 'PAYMONGO_WEBHOOK_SECRET=whsk_testsecret', 'SMS_ENABLED=0', 'MAIL_HOST=', 'OTP_ENABLED=0',
        'DATA_RETENTION_ENABLED=', 'BACKUP_ENCRYPTION_KEY=' + 'a1' * 32, 'MYSQLDUMP_PATH=C:/xampp/mysql/bin/mysqldump.exe', 'MYSQL_CLI_PATH=C:/xampp/mysql/bin/mysql.exe', '']))
    # the stand-in PayMongo (test copy only)
    p = os.path.join(app, 'includes', 'paymongo-helper.php')
    s = open(p, encoding='utf-8').read()
    assert 'https://api.paymongo.com/v1' in s
    open(p, 'w', encoding='utf-8').write(s.replace('https://api.paymongo.com/v1', 'http://127.0.0.1:8098/v1'))
    # 2. fresh database + mock accounts
    subprocess.run([PHP, 'scripts/setup/setup-database.php', '--apply', '--drop'], cwd=app, check=True, capture_output=True)
    out = subprocess.run([PHP, 'scripts/seed/seed-demo-data.php', '--mode=mock', '--yes'], cwd=app, check=True, capture_output=True, text=True).stdout
    creds = re.findall(r'^\s+(?:System Administrator|Barangay Chairman|Barangay Secretary|Barangay Health Worker|Resident)\s+(mock\.\w+)\s+(\S+)\s*$', out, flags=re.M)
    assert len(creds) == 5, out
    open(os.path.join(SCR, 'test_creds.txt'), 'w').write('\n'.join('%s %s' % c for c in creds) + '\n')
    # 3. servers
    subprocess.Popen([PHP, '-S', '127.0.0.1:8099', '-t', app], stdout=open('phpserver.log', 'w'), stderr=subprocess.STDOUT)
    if not port_pids(8098):
        subprocess.Popen([sys.executable, '-X', 'utf8', 'fake_paymongo.py'], stdout=open('fake.log', 'w'), stderr=subprocess.STDOUT)
    time.sleep(2)
    if os.path.exists('results.json'):
        os.remove('results.json')
    started = time.time()
    order = [
        ('crud', ['suite_crud.py', 'residents', 'households', 'blotters', 'officials', 'users']),
        ('auth', ['suite_auth.py']), ('docs', ['suite_docs.py']), ('reports', ['suite_reports.py']), ('resident', ['suite_resident.py']),
        ('court', ['suite_court.py']), ('survey', ['suite_survey.py']), ('register', ['suite_register.py']), ('extra', ['suite_resident_extra.py']),
        ('system', ['suite_system.py']), ('census', ['suite_census.py']), ('integration', ['suite_integration.py']), ('perf', ['suite_perf.py']),
    ]
    for name, cmd in order:
        if only and name not in only:
            continue
        t = time.time()
        r = subprocess.run([sys.executable, '-X', 'utf8'] + cmd, capture_output=True, text=True)
        print('%-12s %5.0fs  exit %d%s' % (name, time.time() - t, r.returncode, ('  ' + r.stderr.strip().splitlines()[-1]) if r.returncode and r.stderr.strip() else ''))
    print('total %.0fs' % (time.time() - started))


if __name__ == '__main__':
    main(sys.argv[1:] or None)
