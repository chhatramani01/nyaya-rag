"""Run the real local search and guard relevance on the release sets. Never time-gate CI."""
import json
from pathlib import Path
import subprocess

root = Path(__file__).resolve().parents[1]
prior = json.loads((root / 'eval/v3/after.json').read_text())
now = json.loads(subprocess.check_output(['php', 'eval/local.php'], cwd=root))
assert set(prior) == set(now) == {'cases', 'transfer', 'challenge'}
for name, measured in now.items():
    reference = prior[name]
    cases = json.loads((root / 'eval' / f'{name}.json').read_text())
    assert len(cases) == measured['n'] == len(measured['rows']) == reference['n']
    for row, expected in zip(measured['rows'], cases, strict=True):
        assert [row['q'], row['cat'], row['gold']] == expected
        assert len(row['ids']) == len(set(row['ids']))
        first = row['ids'][:5]
        assert row['rank'] == (first.index(row['gold']) + 1 if row['gold'] in first else None)
    for key in ('hit1', 'hit5', 'mrr5'):
        assert measured[key] + 1e-8 >= reference[key], (name, key, measured[key], reference[key])
    print(f"{name} · top 1 {measured['hit1']}/{len(cases)}, top 5 {measured['hit5']}/{len(cases)}, p95 {measured['p95']} ms")
