"""Post-hoc diagnostic of literal coverage in live contexts. Does not judge legal meaning."""
import json
import sys
from pathlib import Path

rules = json.loads(Path(__file__).with_name('rubric.json').read_text())
rows = json.loads(Path(sys.argv[1]).read_text())
if len(rows) != len(rules) or set(r['expected'] for r in rows) != set(rules):
    raise ValueError('Expected the public suite')
checks = []
for row in rows:
    target = row['expected']
    anchors, instruction = rules[target]
    passages = row['sources']
    cited = [passages[c['source']-1] for c in row['claims']]
    def covered(sources):
        return all(any(s['uid'] == target and a in s['passage'] for s in sources) for a in anchors)
    checks.append({'target': target, 'first': covered(passages[:1]), 'context': covered(passages),
                   'cited_context': covered(cited), 'human_check': instruction})
print(json.dumps({key: sum(row[key] for row in checks) for key in ('first', 'context', 'cited_context')}
                 | {'n': len(checks), 'cases': checks}, indent=2))
