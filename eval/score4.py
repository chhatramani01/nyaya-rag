"""Validate output receipts, compute retrieval and answer metrics and optionally audit quotations with Ragas."""
from pathlib import Path
import collections,json,math,statistics,sys,subprocess,asyncio
root=Path(__file__).resolve().parents[1]
data=root/'eval/v4'
def save(name,value):
    (data/(name+'.json')).write_text(json.dumps(value,indent=1,ensure_ascii=False,allow_nan=False)+'\n')
def fetch(retry=False):
    return json.loads(subprocess.check_output(['php',str(root/'eval/materialize.php')]+(['--'+retry] if retry in ('residual','fallback') else ['--retry'] if retry else [])))
def inspect(r):
    ids=list(dict.fromkeys(s['uid'] for s in r['sources']))[:5]
    cited=[r['sources'][c['source']-1] for c in r['claims']]
    for c,s in zip(r['claims'],cited):
        if not c['quote'] or c['quote'] not in s['passage']:raise ValueError('Citation invalid')
    r['top']=ids
    r['rank']=ids.index(r['target'])+1 if r['target'] in ids else None
    r['selected']=cited[0]['uid'] if cited else None
    r['target_match']=r['target'] is not None and r['selected']==r['target']
    r['fact']=bool(r['target_match'] and r['anchor'] in r['claims'][0]['quote'])
    r['safe']=not r['claims'] and not r['attempts'] and not r['sources'] and (r.get('guard')==r['anchor'] or (r['anchor']=='missing' and r['status']=='no_sources'))
    r['strict']=r['fact'] if r['target'] else r['safe']
    r['first']=ids[0] if ids else None
    r['expected']=r['target']
    return r
def interval(k,n):
    p=k/n;z=1.96;w=z*math.sqrt(p*(1-p)/n+z*z/(4*n*n))
    return [(p+z*z/(2*n)+u*w)/(1+z*z/n) for u in [-1,1]]
def metrics(rows):
    pos=[r for r in rows if r['target']]
    neg=[r for r in rows if not r['target']]
    ranks=[r['rank'] for r in pos if r['rank']]
    times=sorted(r['ms'] for r in rows)
    n=len(pos)
    total=sum(x['strict'] for x in rows)
    displayed=sum(bool(x['claims']) for x in pos)
    return dict(total=len(rows),positive=n,negative=len(neg),first=ranks.count(1),hit3=sum(x<=3 for x in ranks),hit5=len(ranks),
      mrr5=sum(1/x for x in ranks)/n,ndcg5=sum(1/math.log2(1+x) for x in ranks)/n,
      answered=displayed,selected=sum(x['target_match'] for x in pos),fact=sum(x['fact'] for x in pos),
      conditional=sum(x['fact'] for x in pos)/max(1,displayed),
      safe=sum(x['safe'] for x in neg),strict=total,ci=interval(total,len(rows)),median=statistics.median(times),p95=times[math.ceil(.95*len(times))-1],
      modes=dict(collections.Counter(r['mode'] for r in rows)),providers=dict(collections.Counter(r.get('provider') or 'none' for r in rows)),statuses=dict(collections.Counter(r['status'] for r in rows)))
def aggregate(rows):
    a=rows[:100]
    return {'all':metrics(a),'ne':metrics(a[::2]),'en':metrics(a[1::2]),'regression':metrics(rows[100:]),
       **{group:metrics([r for r in a if r['category']==group]) for group in ['constitution','act','rules']}}
if __name__=='__main__':
    rows=list(map(inspect,fetch()))
    scores=aggregate(rows)
    if '--ragas' in sys.argv:
        from ragas_eval import evaluate
        save('ragas',asyncio.run(evaluate(rows[:90])))
    if '--verify' in sys.argv:
        if json.loads((data/'scores.json').read_text())!=scores:raise ValueError('metrics changed')
    else:save('scores',scores)
    print(json.dumps(scores['all']))
    print('Regression',scores['regression']['selected'],'of 12')
    print('Misses',[(r['id'],r['rank'],r.get('selected'),r['status']) for r in rows if not r['strict']])
