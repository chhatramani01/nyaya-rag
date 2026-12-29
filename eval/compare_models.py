"""Tabulate unweighted scores from real DeepEval and Ragas run logs. Never impute a score."""
import sys,json,re,statistics
from score4 import data,save
ids=[p['id'] for p in json.loads((data/'panel.json').read_text())]
records=[]
for path in sys.argv[1:]:
    for line in open(path):
        m=re.match(r'^(?:\d{4}-\S+ )?GRADE (\{.*\})$',line.strip())
        if not m:continue
        obj=json.loads(m[1])
        if obj['id'] not in ids:raise ValueError('Unexpected case')
        metrics={'faith':['faithfulness'],'deepeval':['correctness','relevance'],'ragas':['groundedness','answer_accuracy']}[obj['backend']]
        for k in metrics:
            if obj[k] is not None and not 0<=obj[k]<=1:raise ValueError(k)
        records.append(obj)
if len({(r['id'],r['backend']) for r in records})!=len(records):raise ValueError('Duplicate judgements')
save('judges',sorted(records,key=lambda x:(x['backend'],x['id'])))
for k in ['faithfulness','relevance','correctness','groundedness','answer_accuracy']:
    values=[x[k] for x in records if x.get(k)!=None]
    print(k,len(values),statistics.mean(values) if values else None)
