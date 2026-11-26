"""Reads docs/DATABASE_SCHEMA.sql into tables and columns (standard library only)."""
import re

TYPE_DISPLAY = {
    ('int', False): 'int(11)', ('int', True): 'int(10) unsigned',
    ('bigint', False): 'bigint(20)', ('bigint', True): 'bigint(20) unsigned',
    ('smallint', False): 'smallint(6)', ('smallint', True): 'smallint(5) unsigned',
    ('tinyint', False): 'tinyint(4)', ('tinyint', True): 'tinyint(3) unsigned',
}
SKIP = ('CONSTRAINT', 'PRIMARY KEY', 'UNIQUE KEY', 'UNIQUE INDEX', 'KEY ', 'INDEX ', 'FOREIGN KEY', 'CHECK ', 'CHECK(')  # not a column named checks


def display_type(raw):
    t = re.sub(r'\s+', ' ', raw.strip())
    m = re.match(r'(?i)^(tinyint|smallint|int|integer|bigint)(?:\((\d+)\))?( unsigned)?$', t)
    if m:
        base = 'int' if m.group(1).lower() == 'integer' else m.group(1).lower()
        unsigned = bool(m.group(3))
        if m.group(2):
            return f"{base}({m.group(2)})" + (' unsigned' if unsigned else '')
        return TYPE_DISPLAY[(base, unsigned)]
    if re.match(r'(?i)^enum\(', t):
        return 'enum(' + t[5:]
    if t.lower() == 'year':
        return 'year(4)'
    if t.lower() == 'json':
        return 'longtext'
    return t.lower() if "'" not in t else t


def clean_comment(c):
    c = re.sub(r'^\s*-*\s*', '', c).strip()
    c = re.sub(r'^PROPOSED ADDITION(?: \([^)]*\))?\s*:?\s*', '', c)
    c = re.sub(r'^FROM THESIS\s*:?\s*', '', c)
    return c.strip()


def parse(sql_text):
    tables = {}
    pending = []
    lines = sql_text.splitlines()
    i = 0
    while i < len(lines):
        line = lines[i]
        m = re.match(r'^CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?\s*\(', line)
        if not m:
            if line.startswith('--'):
                pending.append(line)
            elif line.strip():
                pending = []
            i += 1
            continue
        name = m.group(1)
        header = [clean_comment(x) for x in pending]
        header = [x for x in header if x and not re.match(r'^[-=]+$', x)]
        # a comment block belongs to this table only when it starts with the table's name
        start = next((k for k, x in enumerate(header) if re.match(rf'^(Table \d+:\s*)?{name}', x)), None)
        header = header[start:] if start is not None else []
        proposed_table = any('PROPOSED ADDITION' in x.upper() for x in header)
        pending = []
        i += 1
        raw_lines = []
        while i < len(lines) and not re.match(r'^\)\s*(ENGINE|;)', lines[i]):
            raw_lines.append(lines[i])
            i += 1
        i += 1
        stmts, comments, buf, bufc = [], [], '', []
        for rl in raw_lines:
            code, _, com = rl.partition('--')
            buf += ' ' + code
            if com.strip():
                bufc.append(com.strip())
            if code.rstrip().endswith(','):
                stmts.append(buf.strip())
                comments.append(' '.join(bufc))
                buf, bufc = '', []
        if buf.strip():
            stmts.append(buf.strip())
            comments.append(' '.join(bufc))
        cols = []
        for stmt, com in zip(stmts, comments):
            stmt = stmt.rstrip(',').strip()
            if not stmt or stmt.upper().startswith(SKIP):
                continue
            cm = re.match(r'^`?(\w+)`?\s+(.*)$', stmt)
            if not cm:
                continue
            cname, rest = cm.group(1), cm.group(2)
            tm = re.match(r"^(\w+(?:\([^)]*\))?(?:\s+UNSIGNED)?)", rest, flags=re.I)
            ctype = display_type(tm.group(1)) if tm else rest.split()[0].lower()
            cols.append({
                'name': cname,
                'type': ctype,
                'comment': clean_comment(com),
                'proposed': 'PROPOSED ADDITION' in com.upper(),
                'pk': 'PRIMARY KEY' in rest.upper(),
            })
        tables[name] = {'name': name, 'columns': cols, 'comment': ' '.join(header), 'proposed': proposed_table}
    return tables


def describe(table):
    """First sentence of the schema's own comment about the table, or ''."""
    text = re.sub(rf'^(Table \d+:\s*)?{table["name"]}\s*-*\s*', '', table['comment'])
    text = re.sub(r'^(FROM THESIS|PROPOSED ADDITION)\s*(\([^)]*\))?\s*[:.]?\s*', '', text)
    m = re.match(r'^(.+?[.!?])(\s|$)', text)
    sentence = (m.group(1) if m else text).strip()
    ok = len(sentence) > 25 and sentence[0].isupper() and 'PROPOSED' not in sentence.upper()
    return sentence if ok else ''


def load(path):
    with open(path, encoding='utf-8') as fh:
        return parse(fh.read())
