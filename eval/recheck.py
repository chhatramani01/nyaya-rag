"""Replay the second retrieval pass and only the attempted generations. Never pool these with the first run."""
from score4 import fetch,inspect,metrics,save,data,json,sys,asyncio
def retry_data():
    rows=list(map(inspect,fetch(True)))
    original=list(map(inspect,fetch()))[:100]
    assert all(r['retry']==bool(x['target'] and not x['fact']) for x,r in zip(original,rows))
    retries=[r for r in rows if r['retry']]
    assert len(retries)==30
    pos=[r for r in rows if r['target']]
    summary=metrics(pos)
    followup=metrics(retries)
    result={'retrieval':{k:summary[k] for k in ('positive','first','hit3','hit5','mrr5','ndcg5','modes')},'retries':followup}
    return rows,retries,result
if __name__=='__main__':
    rows,retries,result=retry_data()
    extra=list(map(inspect,fetch('residual')))
    result['residual']=metrics(extra)
    backup=list(map(inspect,fetch('fallback')))
    result['fallback']=metrics(backup)
    print([(r['id'],r['provider'],r['status'],r['fact']) for r in backup])
    print([(r['id'],r['status'],r['fact']) for r in extra])
    if '--ragas' in sys.argv:
        from ragas_eval import evaluate
        save('retry_ragas',asyncio.run(evaluate(retries)))
        save('residual_ragas',asyncio.run(evaluate(extra)))
        save('fallback_ragas',asyncio.run(evaluate(backup)))
    if '--verify' in sys.argv:
        assert result==json.loads((data/'recheck.json').read_text())
    else:save('recheck',result)
    print(json.dumps(result))
    print('Retry misses',[(x['id'],x['rank'],x['status'],x['selected']) for x in retries if not x['fact']])
