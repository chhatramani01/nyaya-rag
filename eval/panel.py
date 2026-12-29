"""Fixed language / category strata. Sample by ID among nonempty model drafts, without using correctness."""
import random
from score4 import fetch,inspect,save
rows=list(map(inspect,fetch()[:90]))
rng=random.Random(41217)
panel=[]
for cat in ('constitution','act','rules'):
    for lang in ('ne','en'):
        group=[r for r in rows if r['category']==cat and r['lang']==lang and r['draft'] and r['claims']]
        for r in rng.sample(group,min(len(group),2)):
            body=r['gold']['body']
            start=max(0,body.index(r['anchor'])-250)
            panel.append(dict(id=r['id'],question=r['question'],draft=r['draft'],reference=body[start:start+620],quote=r['claims'][0]['quote']))
save('panel',panel)
print('Fixed panel',len(panel),[r['id'] for r in panel])
