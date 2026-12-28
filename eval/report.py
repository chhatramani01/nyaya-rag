"""Compute measured retrieval and answer metrics from live PHP challenge results."""
import argparse,collections,json,math
from pathlib import Path

def report(data):
    if not data: raise ValueError("No measurements")
    per_case=[]
    for item in data:
        refs=[x['uid'] for x in item['sources']]
        top=list(dict.fromkeys(refs))[:5]
        expected=item['expected']
        rank=top.index(expected)+1 if expected in top else None
        citations=[]
        for claim in item['claims']:
            i=claim['source']-1
            if not 0<=i<len(refs) or not claim['quote'] or claim['quote'] not in item['sources'][i]['passage']:
                raise ValueError("Unverifiable citation in recorded output")
            citations.append(refs[i])
        per_case.append(dict(expected=expected,first=refs[0] if refs else None,rank=rank,status=item['status'],
                          provider=item['provider'],mode=item['mode'],ms=item.get('ms'),claims=len(citations),
                          cites_target=expected in citations,steps=item['steps']))
    n=len(per_case)
    ranks=[c['rank'] for c in per_case if c['rank']]
    durations=sorted(c['ms'] for c in per_case if c['ms'] is not None)
    answered=sum(c['claims']>0 for c in per_case)
    cites=sum(c['cites_target'] for c in per_case)
    return dict(questions=n,answered=answered,claims=sum(c['claims'] for c in per_case),
                citing_target=cites,target_share_among_answers=cites/answered if answered else None,
                hybrid=sum(c['mode']=='hybrid' for c in per_case),hit1=ranks.count(1)/n,
                hit5=len(ranks)/n,mrr5=sum(1/r for r in ranks)/n,
                ndcg5=sum(1/math.log2(r+1) for r in ranks)/n,
                p95_ms=durations[math.ceil(len(durations)*.95)-1] if durations else None,
                status=dict(collections.Counter(c['status'] for c in per_case)),cases=per_case)

if __name__=='__main__':
    p=argparse.ArgumentParser()
    p.add_argument('input',type=Path)
    r=json.loads(p.parse_args().input.read_text())
    print(json.dumps(report(r),indent=2,ensure_ascii=False,allow_nan=False))
