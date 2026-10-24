"""Reads the data dictionary tables out of the manuscript (opened read only).

Layout in the paper: a caption paragraph, then a table with rows Name, Description and Contents; the Contents cell holds
the line "name=(col+col+...)" and a nested table with the header Field Name | Data Type | Description and one row per column.
"""
import re

from docx import Document
from docx.oxml.ns import qn

CAPTION = re.compile(r'^Table\s+(\d+):\s*Data Dictionary for\s+(\w+)')


def _text(el):
    return ''.join(t.text or '' for t in el.iter(qn('w:t'))).strip()


def _direct_text(tc):
    return ''.join(_text(p) for p in tc.findall(qn('w:p'))).strip()


def read(path):
    doc = Document(path)
    body = list(doc.element.body.iterchildren())
    out = {}
    i = 0
    while i < len(body):
        el = body[i]
        if el.tag == qn('w:p'):
            m = CAPTION.match(_text(el))
            if m:
                number, name = int(m.group(1)), m.group(2)
                j = i + 1
                while j < len(body) and body[j].tag != qn('w:tbl'):
                    j += 1
                if j < len(body):
                    out[name] = _table(body[j], number)
                    out[name]['closing'] = _closing(body, j + 1)
                    i = j
        i += 1
    return out


def _closing(body, k):
    for el in body[k:k + 4]:
        if el.tag == qn('w:p'):
            t = _text(el)
            if t.startswith('This table'):
                return t
            if t:
                return ''
    return ''


def _table(tbl, number):
    info = {'number': number, 'description': '', 'contents': [], 'fields': []}
    for tr in tbl.findall(qn('w:tr')):
        tcs = tr.findall(qn('w:tc'))
        if len(tcs) < 2:
            continue
        head = _direct_text(tcs[0]).rstrip(':').strip()
        if head == 'Description':
            info['description'] = _direct_text(tcs[1])
        elif head == 'Contents':
            m = re.search(r'\((.*?)\)', _direct_text(tcs[1]))
            if m:
                info['contents'] = [c for c in m.group(1).split('+') if c]
            for nested in tcs[1].findall(qn('w:tbl')):
                for ntr in nested.findall(qn('w:tr')):
                    cells = [_text(c) for c in ntr.findall(qn('w:tc'))]
                    if len(cells) >= 3 and cells[:3] != ['Field Name', 'Data Type', 'Description']:
                        info['fields'].append({'name': cells[0], 'type': cells[1], 'description': cells[2]})
    return info
