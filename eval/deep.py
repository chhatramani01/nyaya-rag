"""DeepEval 4.3.7 on all public release questions. No accounts or model keys required."""
import sys,os
os.environ.update(DEEPEVAL_TELEMETRY_OPT_OUT='YES',DEEPEVAL_DISABLE_DOTENV='1',CONFIDENT_TRACE_ENABLED='false')
from deepeval.metrics import ExactMatchMetric
from deepeval.test_case import LLMTestCase
from score4 import fetch,inspect,save
rows=[]
exact=ExactMatchMetric()
retry='fallback' if '--fallback' in sys.argv else 'residual' if '--residual' in sys.argv else '--retry' in sys.argv
for r in map(inspect,fetch(retry)[:100]):
    if retry and not r['retry']:continue
    target=r['target']
    if target:
        label=r['selected'] or 'ABSTAIN'
        ref=target
    else:
        label=r.get('guard') or ('missing' if r['status']=='no_sources' else r['status'])
        ref=r['anchor']
    tc=LLMTestCase(input=r['question'],actual_output=label,expected_output=ref,retrieval_context=[s['passage'] for s in r['sources']])
    match=exact.measure(tc,_show_indicator=False)
    assert bool(match)==(r['target_match'] if target else r['safe'])
    rows.append({'id':r['id'],'match':match,'expected':ref,'returned':label})
save(retry+'_deep' if retry in ('fallback','residual') else 'retry_deep' if retry else 'deepeval',rows)
print('DeepEval ExactMatch',len(rows),sum(r['match'] for r in rows[:90]),sum(r['match'] for r in rows[90:]))
