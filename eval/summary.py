"""Create a GitHub job summary exclusively from public numeric measurements."""
import json
import sys
from pathlib import Path

metrics, audit = [json.loads(Path(path).read_text()) for path in sys.argv[1:]]
n = metrics['questions']
if n != audit['questions'] or metrics['answered'] != audit['answered']:
    raise ValueError("Run mismatch")

print('## NyayaRAG · public challenge')
print()
print('This test uses a small temporary vector pool drawn from local candidates and two probe passages. '
      'It uses the full local keyword index. A matched quotation does not establish legal accuracy.')
print()
print('| Measure | Result |')
print('|---|---:|')
for key in ('hybrid', 'answered', 'citing_target'):
    print(f"| {key.replace('_', ' ').capitalize()} | {metrics[key]} / {n} |")
for label, value in [
    ('Hit@1', metrics['hit1']), ('Hit@5', metrics['hit5']),
    ('MRR@5', metrics['mrr5']), ('nDCG@5', metrics['ndcg5']),
    ('Ragas · exact source', audit['top_source_exact']),
    ('Ragas · quotation alignment', audit['quoted_span_alignment']),
    ('Ragas · quoted text present', audit['exact_quote_presence']),
    ('Ragas · fabricated control', audit['negative_control']),
]:
    print(f"| {label} | {value:.3f} |" if value is not None else f"| {label} | No samples |")
print(f"| p95 | {metrics['p95_ms'] / 1000:.2f} s |")
print()
print('| Question | Target rank ≤5 | Claims | Cites target | Seconds |')
print('|---:|---:|---:|---:|---:|')
for i, row in enumerate(metrics['cases'], 1):
    print(f"| {i} | {row['rank'] or '—'} | {int(row['claims'])} | "
          f"{'Yes' if row['cites_target'] else '—'} | {row['ms'] / 1000:.2f} |")
