"""Exhaustive RI1 cosine reference. No Pinecone approximation, direct lookups or title filtering."""
import subprocess,json,sqlite3
import numpy as np
from score4 import root,save
v=np.load(root/'var/projection.npy',mmap_mode='r')
assert v.shape==(41217,768)
rows=[json.loads(x) for x in subprocess.check_output(['php',str(root/'eval/ri_queries.php')]).splitlines()]
db=sqlite3.connect(f'file:{root}/var/corpus.sqlite?mode=ro',uri=True)
lookup=list(db.execute('SELECT c.uid,u.category FROM chunks c JOIN units u USING(uid) ORDER BY c.id'))
cats=np.array([x[1] for x in lookup])
vectors=np.array([r['vector'] or [0]*768 for r in rows],dtype=np.float32)
matrix=vectors@v.T
report=[]
for query,sim in zip(rows,matrix):
    choices=[]
    if query['vector']:
        for pos in np.argsort(-np.where(cats==query['category'],sim,-2),kind='stable'):
            uid=lookup[pos][0]
            if uid not in choices:choices.append(uid)
            if len(choices)>=5:break
    target=query['target']
    report.append(dict(id=query['id'],ids=choices,rank=choices.index(target)+1 if target in choices else None))
ranks=[r['rank'] for r in report if r['rank']]
result=dict(n=len(report),first=ranks.count(1),hit5=len(ranks),mrr5=sum(1/x for x in ranks)/len(report))
print(result)
save('projection',dict(result,rows=report))
