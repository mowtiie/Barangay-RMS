"""Builds paste-ready data dictionary tables (a Word file) for the tables that drifted from the schema.

Usage: python -I dict_build.py [--tables a,b | --all] [--paper FILE.docx] [--out FILE.docx]
Default: the tables that are new, or whose columns were added, removed or retyped (not order-only differences).
Descriptions already in the paper are kept. New columns and tables get a draft from the schema comments, highlighted
yellow so a person rewrites them. The manuscript is opened read only; the output is a separate file in docs/thesis/extracts/.
"""
import argparse
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)

import dict_check  # noqa: E402
import paper_model  # noqa: E402
import schema_model  # noqa: E402
from docx import Document  # noqa: E402
from docx.enum.text import WD_COLOR_INDEX  # noqa: E402
from docx.oxml import OxmlElement  # noqa: E402
from docx.oxml.ns import qn  # noqa: E402
from docx.shared import Inches, Pt  # noqa: E402

ROOT = dict_check.ROOT
PLACEHOLDER = '[describe]'


def set_font(run, size=12, bold=False, highlight=False):
    run.font.name = 'Times New Roman'
    run._element.rPr.rFonts.set(qn('w:eastAsia'), 'Times New Roman')
    run.font.size = Pt(size)
    run.font.bold = bold
    if highlight:
        run.font.highlight_color = WD_COLOR_INDEX.YELLOW


def put(cell, text, bold=False, highlight=False):
    cell.text = ''
    p = cell.paragraphs[0]
    p.paragraph_format.space_after = Pt(0)
    set_font(p.add_run(text), bold=bold, highlight=highlight)


def shade(cell, fill='D9D9D9'):
    tcPr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement('w:shd')
    shd.set(qn('w:val'), 'clear')
    shd.set(qn('w:color'), 'auto')
    shd.set(qn('w:fill'), fill)
    tcPr.append(shd)


def paragraph(doc, text, bold=False, highlight=False, keep_next=False):
    p = doc.add_paragraph()
    p.paragraph_format.space_after = Pt(6)
    p.paragraph_format.keep_with_next = keep_next
    set_font(p.add_run(text), bold=bold, highlight=highlight)
    return p


def draft_description(col):
    text = col['comment']
    if col['pk'] and not text:
        return 'Unique id (primary key)', False
    if text:
        return text, True
    return PLACEHOLDER, True


def shared_descriptions(paper):
    """Description for a column name and type that the paper words the same way in at least two tables (date_added, archive ...)."""
    seen = {}
    for p in paper.values():
        for f in p['fields']:
            seen.setdefault((f['name'], dict_check.norm(f['type'])), {}).setdefault(f['description'], 0)
            seen[(f['name'], dict_check.norm(f['type']))][f['description']] += 1
    out = {}
    for key, words in seen.items():
        text, n = max(words.items(), key=lambda kv: kv[1])
        if n >= 2 and text.strip():
            out[key] = text
    return out


def add_table(doc, t, p, number, shared):
    label = f"Table {number}" if number else 'Table ??'
    paragraph(doc, f"{label}: Data Dictionary for {t['name']}", keep_next=True)
    known = {f['name']: f for f in p['fields']} if p else {}
    rows = 3 + 1 + len(t['columns'])
    tbl = doc.add_table(rows=rows, cols=3)
    tbl.style = 'Table Grid'
    for r in tbl.rows:
        r.cells[0].width, r.cells[1].width, r.cells[2].width = Inches(1.6), Inches(1.3), Inches(3.1)
    desc = p['description'] if p and p['description'] else (schema_model.describe(t) or PLACEHOLDER)
    desc_new = not (p and p['description'])
    put(tbl.cell(0, 0), 'Name:', bold=True)
    tbl.cell(0, 1).merge(tbl.cell(0, 2))
    put(tbl.cell(0, 1), t['name'])
    put(tbl.cell(1, 0), 'Description:', bold=True)
    tbl.cell(1, 1).merge(tbl.cell(1, 2))
    put(tbl.cell(1, 1), desc, highlight=desc_new)
    put(tbl.cell(2, 0), 'Contents:', bold=True)
    tbl.cell(2, 1).merge(tbl.cell(2, 2))
    put(tbl.cell(2, 1), f"{t['name']}=(" + '+'.join(c['name'] for c in t['columns']) + ')')
    for k, text in enumerate(('Field Name', 'Data Type', 'Description')):
        put(tbl.cell(3, k), text, bold=True)
        shade(tbl.cell(3, k))
    for n, col in enumerate(t['columns'], start=4):
        old = known.get(col['name'])
        if old and old['description'].strip():
            d, new = old['description'], False
        elif (col['name'], dict_check.norm(col['type'])) in shared and not old:
            d, new = shared[(col['name'], dict_check.norm(col['type']))], False
        else:
            d, new = draft_description(col)
        type_changed = bool(old) and dict_check.norm(old['type']) != dict_check.norm(col['type'])
        put(tbl.cell(n, 0), col['name'], highlight=not old)
        put(tbl.cell(n, 1), col['type'], highlight=(not old) or type_changed)
        put(tbl.cell(n, 2), d, highlight=new or not old)
    closing = p['closing'] if p and p['closing'] else None
    paragraph(doc, closing or f"This table serves as a storage or repository of {PLACEHOLDER} and helps to manage and maintain it in the system.",
              highlight=closing is None)
    doc.add_paragraph()


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--paper')
    ap.add_argument('--schema', default=os.path.join(ROOT, 'docs', 'DATABASE_SCHEMA.sql'))
    ap.add_argument('--tables')
    ap.add_argument('--all', action='store_true')
    ap.add_argument('--out', default=os.path.join(ROOT, 'docs', 'thesis', 'extracts', 'Data-Dictionaries-UPDATE.docx'))
    a = ap.parse_args()
    paper_path = a.paper or dict_check.newest_paper()
    schema = schema_model.load(a.schema)
    paper = paper_model.read(paper_path)
    res = dict_check.compare(schema, paper)
    if a.all:
        names = list(schema)
    elif a.tables:
        names = [n.strip() for n in a.tables.split(',') if n.strip()]
    else:
        names = list(res['new_tables']) + [n for n, d in res['changed'].items() if d['added'] or d['removed'] or d['retyped']]
    unknown = [n for n in names if n not in schema]
    if unknown:
        sys.exit('Not in the schema: ' + ', '.join(unknown))
    if not names:
        print('Nothing to build: no new tables and no added, removed or retyped columns.')
        return
    doc = Document()
    sec = doc.sections[0]
    sec.page_width, sec.page_height = Inches(8.5), Inches(11)
    sec.left_margin, sec.right_margin, sec.top_margin, sec.bottom_margin = Inches(1.5), Inches(1), Inches(1), Inches(1)
    paragraph(doc, 'Data dictionary update (working file, delete this page before pasting)', bold=True)
    paragraph(doc, f"Built from docs/DATABASE_SCHEMA.sql against {os.path.basename(paper_path)}. Yellow = new or changed, rewrite it. "
                   "Descriptions already in the paper are kept as they are.")
    for n in names:
        t = schema[n]
        if n in res['new_tables']:
            note = 'new table' + (' (not in the approved data dictionary, confirm with adviser)' if t['proposed'] else '')
        elif n in res['changed']:
            d = res['changed'][n]
            bits = []
            if d['added']:
                bits.append('add ' + ', '.join(d['added']))
            if d['removed']:
                bits.append('remove ' + ', '.join(d['removed']))
            if d['retyped']:
                bits.append('retyped ' + ', '.join(c for c, _, _ in d['retyped']))
            if d['reordered']:
                bits.append('order differs')
            note = '; '.join(bits)
        else:
            note = 'rebuilt, no drift'
        paragraph(doc, f"{n}: {note}")
    doc.add_page_break()
    shared = shared_descriptions(paper)
    for n in names:
        p = paper.get(n)
        add_table(doc, schema[n], p, p['number'] if p else None, shared)
    doc.save(a.out)
    print(f"Wrote {a.out} ({len(names)} table(s): {', '.join(names)})")


if __name__ == '__main__':
    main()
