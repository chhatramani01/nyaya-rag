"""Check evaluation denominators, deduplication, abstentions and evidence handling."""
from pathlib import Path
import sys
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'eval'))
from report import report

row = dict(expected='b', sources=[dict(uid=uid, passage='a public passage') for uid in 'aab'],
           claims=[], status='unverified', provider='google', mode='hybrid', ms=100, steps=[])
r = report([row])
assert r['answered'] == 0 and r['target_share_among_answers'] is None
assert r['hit1'] == 0 and r['hit5'] == 1 and r['mrr5'] == .5
claim = dict(source=3, quote='public passage')
answer = dict(row, claims=[claim], status='answered', ms=999)
r = report([answer, dict(row, sources=[])])
assert r['hit5'] == .5 and r['mrr5'] == .25 and r['p95_ms'] == 999
assert r['answered'] == r['citing_target'] == 1
for invalid in [dict(source=0, quote='public'), dict(source=3, quote='made up')]:
    try:
        report([dict(answer, claims=[invalid])])
    except ValueError:
        continue
    raise AssertionError('Invalid quote accepted')
print('Evaluation checks passed')
