"""Builds a lookup index of the manuscript so the paper sync agent reads one slice instead of the whole text.

Usage: python -I build_index.py [--paper FILE.docx] [--out DIR]
Writes paper-text.txt (one numbered line per paragraph or table row) and paper-index.json (sections, figures, tables,
appendices with their line ranges) to DIR (default: this folder, both git-ignored). The manuscript is opened read only.
Standard library only. See docs/plans/PAPER_SYNC_AGENT_PLAN.md section 7A.
"""
import argparse
import glob
import json
import os
import re
import sys
import time
import zipfile
import xml.etree.ElementTree as ET

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.normpath(os.path.join(HERE, '..', '..', '..'))
W = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'

NUMBERED = re.compile(r'^(\d+(?:\.\d+){1,4})\s+(\S.*)$')
CAPTION = re.compile(r'^(Figure|Table)\s+(\d+)\s*(?:[:.–-]\s*(.*))?$', re.I)
APPENDIX = re.compile(r'^Appendix\s+([A-Z](?:-\d+)?)\s*[:.]?\s*(.*)$')


def newest_paper():
    pattern = os.path.join(ROOT, 'docs', 'thesis', 'paper', '*.docx')
    files = [f for f in glob.glob(pattern) if not os.path.basename(f).startswith(('~$', 'Test-Tables'))]
    return max(files, key=os.path.getmtime) if files else None


def spec_numbers():
    path = os.path.join(ROOT, 'docs', 'MODULE_SPEC.md')
    found = set()
    with open(path, encoding='utf8') as f:
        for line in f:
            m = re.match(r'^#+\s+(\d+(?:\.\d+)+)\b', line)
            if m:
                found.add(m.group(1))
    return found


def para_text(p):
    out = []
    for el in p.iter():
        if el.tag == W + 't':
            out.append(el.text or '')
        elif el.tag == W + 'tab':
            out.append('\t')
    return ''.join(out).strip()


def para_style(p):
    st = p.find(f'{W}pPr/{W}pStyle')
    return st.get(W + 'val') if st is not None else ''


def read_body(path):
    """Top level paragraphs and tables, in order. Rows: (kind, style, text)."""
    with zipfile.ZipFile(path) as z:
        root = ET.fromstring(z.read('word/document.xml'))
    rows = []
    for el in root.find(W + 'body'):
        if el.tag == W + 'p':
            rows.append(('p', para_style(el), para_text(el)))
        elif el.tag == W + 'tbl':
            for tr in el.iter(W + 'tr'):
                cells = [' '.join(para_text(p) for p in tc.iter(W + 'p')).strip() for tc in tr.findall(W + 'tc')]
                rows.append(('t', '', ' | '.join(cells)))
    return rows


def classify(rows, known):
    entries = []
    for i, (kind, style, text) in enumerate(rows, start=1):
        if kind != 'p' or not text or len(text) > 160:
            continue
        m = APPENDIX.match(text)
        if m:
            entries.append({'kind': 'appendix', 'level': 1, 'number': m.group(1), 'title': m.group(2),
                            'source': 'pattern', 'line': i})
            continue
        m = CAPTION.match(text)
        if m:
            title = m.group(3) or ''
            if not title:
                for k in range(i, min(i + 3, len(rows))):
                    nxt = rows[k][2]
                    if nxt:
                        title = nxt[:140]
                        break
            entries.append({'kind': m.group(1).lower(), 'level': 0, 'number': m.group(2), 'title': title,
                            'source': 'pattern', 'line': i})
            continue
        if not (text[0].isalnum() or text[0] in '("\''):
            continue
        m = re.match(r'Heading\s*(\d)', style)
        if m:
            entries.append({'kind': 'heading', 'level': int(m.group(1)), 'number': '', 'title': text,
                            'source': 'style', 'line': i})
            continue
        m = NUMBERED.match(text)
        if m and m.group(2)[0].isalpha():
            entries.append({'kind': 'heading', 'level': m.group(1).count('.') + 1, 'number': m.group(1),
                            'title': m.group(2), 'source': 'number', 'line': i,
                            'in_spec': m.group(1) in known})
    return entries


def mark_list_entries(entries):
    """A figure or table number seen more than once: the last one is the caption, earlier ones are list entries."""
    last = {}
    for e in entries:
        if e['kind'] in ('figure', 'table'):
            last[(e['kind'], e['number'])] = e['line']
    for e in entries:
        if e['kind'] in ('figure', 'table') and last[(e['kind'], e['number'])] != e['line']:
            e['kind'] = e['kind'] + '-list-entry'


def add_ranges(entries, total):
    heads = [e for e in entries if e['kind'] == 'heading']
    for n, e in enumerate(heads):
        end = total
        for nxt in heads[n + 1:]:
            if nxt['level'] <= e['level']:
                end = nxt['line'] - 1
                break
        e['end_line'] = end


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--paper')
    ap.add_argument('--out', default=HERE)
    args = ap.parse_args()
    paper = args.paper or newest_paper()
    if not paper or not os.path.exists(paper):
        sys.exit('No manuscript found in docs/thesis/paper/. Pass --paper FILE.docx.')

    rows = read_body(paper)
    entries = classify(rows, spec_numbers())
    mark_list_entries(entries)
    add_ranges(entries, len(rows))
    for n, e in enumerate(entries, start=1):
        e['id'] = f'S{n:03d}'

    os.makedirs(args.out, exist_ok=True)
    with open(os.path.join(args.out, 'paper-text.txt'), 'w', encoding='utf8', newline='\n') as f:
        for i, (kind, _style, text) in enumerate(rows, start=1):
            f.write(f'{i}\t{"T" if kind == "t" else "P"}\t{text}\n')
    st = os.stat(paper)
    index = {
        'paper': os.path.basename(paper),
        'paper_size': st.st_size,
        'paper_mtime': int(st.st_mtime),
        'built': time.strftime('%Y-%m-%d %H:%M'),
        'lines': len(rows),
        'entries': entries,
    }
    with open(os.path.join(args.out, 'paper-index.json'), 'w', encoding='utf8') as f:
        json.dump(index, f, ensure_ascii=False, indent=1)

    kinds = {}
    for e in entries:
        kinds[e['kind']] = kinds.get(e['kind'], 0) + 1
    print(f'{os.path.basename(paper)}: {len(rows)} lines, {len(entries)} index entries')
    for k, n in sorted(kinds.items()):
        print(f'  {k}: {n}')


if __name__ == '__main__':
    main()
