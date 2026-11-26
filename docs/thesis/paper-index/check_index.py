"""Checks that the paper index and paper-notes.md still match the manuscript.

Usage: python -I check_index.py [--paper FILE.docx] [--rebuild] [--out REPORT.md]
Exit code 0: index is current and every note has a heading. Exit code 1: the index is stale, missing, a note has no
heading in the paper, or the impact map points at a heading that is gone. Headings with no note are listed but do not fail the check. The manuscript is opened read only.
See docs/plans/PAPER_SYNC_AGENT_PLAN.md section 7A (decisions I4 and I6).
"""
import argparse
import difflib
import json
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)

import build_index  # noqa: E402

INDEX = os.path.join(HERE, 'paper-index.json')
NOTES = os.path.join(HERE, 'paper-notes.md')
IMPACT_MAP = os.path.join(HERE, '..', 'notes', 'PAPER_IMPACT_MAP.md')
SKIP_BLOCK = 'Not needed'


def load_index():
    if not os.path.exists(INDEX):
        return None
    with open(INDEX, encoding='utf8') as f:
        return json.load(f)


def heading_key(e):
    return (e['number'] + ' ' + e['title']).strip()


def read_notes():
    """Returns (titles with a block, titles listed as not needing one, titles whose claim is not summarized)."""
    titles, skip, unsummarized = [], [], []
    current = None
    with open(NOTES, encoding='utf8') as f:
        for line in f:
            line = line.rstrip('\n')
            m = re.match(r'^## (.+)$', line)
            if m:
                current = m.group(1).strip()
                if current != SKIP_BLOCK:
                    titles.append(current)
                continue
            if current == SKIP_BLOCK:
                m = re.match(r'^- (.+)$', line)
                if m:
                    skip.append(m.group(1).strip())
            elif current and line.startswith('- Claim: not summarized yet'):
                unsummarized.append(current)
    return titles, skip, unsummarized


def map_headings():
    """Backticked headings in the impact map's 'Index headings' column, with the row's first cell."""
    found = []
    col = None
    with open(IMPACT_MAP, encoding='utf8') as f:
        for line in f:
            if not line.startswith('|'):
                continue
            cells = [c.strip() for c in line.strip().strip('|').split('|')]
            if 'Index headings' in cells:
                col = cells.index('Index headings')
            elif col is not None and len(cells) > col and not cells[0].startswith('---'):
                found += [(cells[0], h) for h in re.findall(r'`([^`]+)`', cells[col])]
    return found


def staleness(index, paper):
    if index is None:
        return 'No index yet. Run build_index.py.'
    st = os.stat(paper)
    why = []
    if index['paper'] != os.path.basename(paper):
        why.append(f"index was built from {index['paper']}, the newest manuscript is {os.path.basename(paper)}")
    if index['paper_size'] != st.st_size:
        why.append(f"size changed ({index['paper_size']} to {st.st_size} bytes)")
    if index['paper_mtime'] != int(st.st_mtime):
        why.append('modified time changed')
    return '; '.join(why)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--paper')
    ap.add_argument('--rebuild', action='store_true', help='rebuild the index first when it is stale or missing')
    ap.add_argument('--out')
    args = ap.parse_args()

    paper = args.paper or build_index.newest_paper()
    if not paper or not os.path.exists(paper):
        sys.exit('No manuscript found in docs/thesis/paper/. Pass --paper FILE.docx.')

    index = load_index()
    stale = staleness(index, paper)
    rebuilt = False
    if stale and args.rebuild:
        sys.argv = ['build_index.py', '--paper', paper]
        build_index.main()
        index, stale, rebuilt = load_index(), '', True

    out = ['# Paper index check', '']
    if rebuilt:
        out.append('Index was stale and has been rebuilt.')
    if stale:
        out += [f'**Index is stale:** {stale}. Findings below may be wrong until it is rebuilt (`--rebuild`).', '']
    problems = bool(stale)

    if index is not None:
        headings = {heading_key(e): e for e in index['entries'] if e['kind'] == 'heading'}
        titles, skip, unsummarized = read_notes()

        orphans = [t for t in titles if t not in headings]
        if orphans:
            problems = True
            out.append('## Notes with no heading in the paper')
            for t in orphans:
                close = difflib.get_close_matches(t, headings, n=1, cutoff=0.6)
                out.append(f'- {t}' + (f' (closest heading now: {close[0]})' if close else ''))
            out.append('')

        covered = set(titles) | set(skip)
        missing = [e for k, e in headings.items() if k not in covered and e['level'] <= 3]
        if missing:
            out.append('## Headings with no note (level 1 to 3)')
            for e in missing:
                out.append(f"- {e['id']} lines {e['line']}-{e['end_line']}: {heading_key(e)}")
            out.append('')

        bad_map = [(row, h) for row, h in map_headings() if h not in headings and not h.startswith('paper-text')]
        if bad_map:
            problems = True
            out.append('## Impact map rows pointing at a heading that is not in the paper')
            for row, h in bad_map:
                close = difflib.get_close_matches(h, headings, n=1, cutoff=0.6)
                out.append(f'- {row[:60]}: {h}' + (f' (closest heading now: {close[0]})' if close else ''))
            out.append('')

        stale_skip = [t for t in skip if t not in headings]
        if stale_skip:
            out.append(f'## "{SKIP_BLOCK}" entries with no heading in the paper')
            out += [f'- {t}' for t in stale_skip]
            out.append('')

        if unsummarized:
            out.append('## Notes still marked "not summarized yet"')
            out += [f'- {t}' for t in unsummarized]
            out.append('')

        out.append(f"Checked {len(titles)} notes and {len(map_headings())} impact map headings against {len(headings)} headings; "
                   f"{len(orphans)} orphan notes, {len(bad_map)} bad map headings, {len(missing)} headings without a note.")

    text = '\n'.join(out) + '\n'
    if args.out:
        with open(args.out, 'w', encoding='utf8', newline='\n') as f:
            f.write(text)
    sys.stdout.reconfigure(encoding='utf8')
    print(text)
    sys.exit(1 if problems else 0)


if __name__ == '__main__':
    main()
