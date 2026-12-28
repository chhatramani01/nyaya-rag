"""Restore a public preflight run using only saved result rows and the pinned snapshot."""
import argparse
import json
from pathlib import Path
import re
import sqlite3

from report import report

root = Path(__file__).resolve().parents[1]
challenge = json.loads((root / 'eval/challenge.json').read_text())


def expand(records):
    if [r['case'] for r in records] != list(range(len(challenge))):
        raise ValueError('Expected the complete challenge in order')
    db = sqlite3.connect(f"file:{root}/var/corpus.sqlite?mode=ro", uri=True)
    output = []
    for row, (q, category, gold) in zip(records, challenge):
        sources = []
        for entry in row['sources']:
            data = db.execute('SELECT c.passage FROM chunks c JOIN units u ON c.uid=u.uid '
                              'WHERE c.id=? AND c.uid=? AND u.category=?',
                              (entry['id'], entry['uid'], category)).fetchone()
            if data is None:
                raise ValueError('Source outside category or corpus snapshot')
            sources.append(dict(id=entry['id'], uid=entry['uid'], passage=data[0]))
        if bool(row['claims']) != (row['status'] == 'answered'):
            raise ValueError('Inconsistent answer status')
        output.append(dict(row, sources=sources, question=q, expected=gold,
                           first=sources[0]['uid'] if sources else None))
    db.close()
    return output


if __name__ == '__main__':
    cli = argparse.ArgumentParser()
    cli.add_argument('--log', type=Path, help='Public preflight step log with RESULT lines')
    cli.add_argument('--out', type=Path, default=root / 'var/replay.json')
    cli.add_argument('--diagnostic', action='store_true',
                     help='Replay the separate single-step generation test')
    args = cli.parse_args()
    recorded = root / ('eval/diagnostic' if args.diagnostic else 'eval')
    if args.log:
        rows = [json.loads(m[1]) for m in re.finditer(
            r'^(?:\d{4}-\S+ )?RESULT (\{.+\})\r?$', args.log.read_text(), flags=re.M)]
    else:
        rows = json.loads((recorded / 'run.json').read_text())
    data = expand(rows)
    score = report(data)
    if not args.log:
        stored = json.loads((recorded / 'hosted.json').read_text())
        if any(stored[k] != v for k, v in score.items()):
            raise ValueError('Published metrics do not reproduce')
    args.out.write_text(json.dumps(data, ensure_ascii=False))
    print(json.dumps(score, ensure_ascii=False, indent=2, allow_nan=False))
