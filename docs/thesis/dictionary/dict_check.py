"""Compares docs/DATABASE_SCHEMA.sql with the data dictionary tables in the manuscript.

Usage: python -I dict_check.py [--paper FILE.docx] [--schema FILE.sql] [--out REPORT.md]
Exit code 0 when they agree, 1 when there is drift. The manuscript is opened read only.
"""
import argparse
import glob
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)

import paper_model  # noqa: E402
import schema_model  # noqa: E402

ROOT = os.path.normpath(os.path.join(HERE, '..', '..', '..'))


def newest_paper():
    pattern = os.path.join(ROOT, 'docs', 'thesis', 'paper', '*.docx')
    files = [f for f in glob.glob(pattern) if not os.path.basename(f).startswith(('~$', 'Test-Tables'))]
    return max(files, key=os.path.getmtime) if files else None


def norm(t):
    return re.sub(r'\s+', '', t).lower()


def compare(schema, paper):
    res = {'new_tables': [], 'removed_tables': [], 'changed': {}, 'inconsistent': [], 'undescribed': []}
    for name, t in schema.items():
        if name not in paper:
            res['new_tables'].append(name)
            continue
        p = paper[name]
        s_cols = [c['name'] for c in t['columns']]
        p_cols = [f['name'] for f in p['fields']]
        added = [c for c in s_cols if c not in p_cols]
        removed = [c for c in p_cols if c not in s_cols]
        s_types = {c['name']: c['type'] for c in t['columns']}
        retyped = [(f['name'], f['type'], s_types[f['name']]) for f in p['fields']
                   if f['name'] in s_types and norm(f['type']) != norm(s_types[f['name']])]
        reordered = [c for c in s_cols if c in p_cols] != [c for c in p_cols if c in s_cols]
        if added or removed or retyped or reordered:
            res['changed'][name] = {'added': added, 'removed': removed, 'retyped': retyped, 'reordered': reordered}
        if p['contents'] and p['contents'] != p_cols:
            res['inconsistent'].append((name, p['contents'], p_cols))
        for f in p['fields']:
            if not f['description'].strip():
                res['undescribed'].append(f"{name}.{f['name']}")
    for name in paper:
        if name not in schema:
            res['removed_tables'].append(name)
    return res


def render(schema, paper, res, paper_path):
    L = ['# Data dictionary drift', '']
    L.append(f"Schema: `docs/DATABASE_SCHEMA.sql` ({len(schema)} tables). "
             f"Paper: `{os.path.basename(paper_path)}` ({len(paper)} dictionary tables).")
    L.append('')
    drift = bool(res['new_tables'] or res['removed_tables'] or res['changed'] or res['inconsistent'])
    if not drift:
        L.append('No drift: every table and column in the schema matches the paper.')
    if res['new_tables']:
        L.append('## Tables in the schema but not in the paper')
        for n in res['new_tables']:
            flag = ' (not in the approved data dictionary, confirm with adviser)' if schema[n]['proposed'] else ''
            L.append(f"- `{n}`: {len(schema[n]['columns'])} columns{flag}")
        L.append('')
    if res['removed_tables']:
        L.append('## Tables in the paper but not in the schema')
        for n in res['removed_tables']:
            L.append(f"- `{n}` (Table {paper[n]['number']}): remove it from the paper")
        L.append('')
    if res['changed']:
        L.append('## Tables whose columns differ')
        for n, d in res['changed'].items():
            L.append(f"### `{n}` (Table {paper[n]['number']})")
            if d['added']:
                L.append('- Add: ' + ', '.join(f'`{c}`' for c in d['added']))
            if d['removed']:
                L.append('- Remove: ' + ', '.join(f'`{c}`' for c in d['removed']))
            for c, old, new in d['retyped']:
                L.append(f"- Type of `{c}`: paper `{old}`, schema `{new}`")
            if d['reordered']:
                s_order = [c['name'] for c in schema[n]['columns'] if c['name'] in {f['name'] for f in paper[n]['fields']}]
                p_order = [f['name'] for f in paper[n]['fields'] if f['name'] in s_order]
                first = next(k for k in range(len(s_order)) if s_order[k] != p_order[k])
                L.append(f"- Column order differs (low priority: the dictionary follows the live database order). "
                         f"First difference: position {first + 1}, paper `{p_order[first]}`, schema `{s_order[first]}`")
        L.append('')
    if res['inconsistent']:
        L.append('## Inside the paper: the Contents line and the field rows disagree')
        for n, a, b in res['inconsistent']:
            extra = [c for c in a if c not in b]
            missing = [c for c in b if c not in a]
            line = f"- `{n}`: Contents line has {len(a)} names, field rows {len(b)}"
            if extra:
                line += f"; only in Contents: {', '.join(extra)}"
            if missing:
                line += f"; only in rows: {', '.join(missing)}"
            L.append(line)
        L.append('')
    if res['undescribed']:
        L.append('## Fields with no description in the paper')
        L.append(', '.join(f'`{x}`' for x in res['undescribed']))
        L.append('')
    return '\n'.join(L) + '\n', drift


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--paper')
    ap.add_argument('--schema', default=os.path.join(ROOT, 'docs', 'DATABASE_SCHEMA.sql'))
    ap.add_argument('--out')
    a = ap.parse_args()
    paper_path = a.paper or newest_paper()
    if not paper_path:
        sys.exit('No manuscript found in docs/thesis/paper/.')
    schema = schema_model.load(a.schema)
    paper = paper_model.read(paper_path)
    res = compare(schema, paper)
    text, drift = render(schema, paper, res, paper_path)
    if a.out:
        with open(a.out, 'w', encoding='utf-8', newline='\n') as fh:
            fh.write(text)
    else:
        sys.stdout.reconfigure(encoding='utf-8')
        print(text)
    sys.exit(1 if drift else 0)


if __name__ == '__main__':
    main()
