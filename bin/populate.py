"""Idempotent corpus ingestion. Public passages only. Resume is based on remote metadata."""
from pathlib import Path
import argparse, sqlite3, urllib.request, urllib.error, json, time, math, re, os, sys
root=Path(__file__).resolve().parents[1]
def emit(*args): print(*args,flush=True)
def post(url,headers,body,allow_missing=False):
    req=urllib.request.Request(url,json.dumps(body,ensure_ascii=False).encode(),{'Content-Type':'application/json',**headers})
    class Fixed(urllib.request.HTTPRedirectHandler):
        def redirect_request(self,*args):return None
    client=urllib.request.build_opener(Fixed)
    for attempt in range(5):
        try:
            with client.open(req,timeout=75) as response:
                return json.load(response)
        except urllib.error.HTTPError as exc:
            msg=exc.read().decode(errors='ignore').lower()
            code=exc.code
            if code==404 and allow_missing and 'namespace' in msg:return {'documents':{}}
            daily=bool(re.search('perday|per.day|daily|permonth|per.month|monthly',msg))
            emit('INDEX retry',code,'daily/monthly limit' if daily else 'request',attempt+1)
            if daily or code not in [408,429,500,502,503,504]:raise RuntimeError('provider HTTP '+str(code)) from None
            delay=60 if code==429 else 2**attempt
        except (TimeoutError,urllib.error.URLError,ConnectionError):
            delay=2**attempt
        if attempt<4:time.sleep(delay)
    raise RuntimeError('provider retry budget exhausted')
def docs(ns,op,payload):
    host=os.environ['PINECONE_HOST'].removeprefix('https://').rstrip('/')
    if not re.fullmatch('[a-zA-Z0-9.-]+[.]pinecone[.]io',host):raise ValueError('host')
    return post(f'https://{host}/namespaces/{ns}/documents/{op}',{'Api-Key':os.environ['PINECONE_API_KEY'],'X-Pinecone-Api-Version':'2026-10'},payload,op=='fetch')
def google(batch):
    name='gemini-embedding-2'
    payload={'requests':[dict(model='models/'+name,content=dict(parts=[dict(text=x['text'])]),outputDimensionality=768) for x in batch]}
    res=post('https://generativelanguage.googleapis.com/v1beta/models/'+name+':batchEmbedContents',
          {'x-goog-api-key':os.environ['GEMINI_API_KEY']},payload)
    return [x['values'] for x in res['embeddings']]
def partitions(items,k):
    for i in range(0,len(items),k):yield items[i:i+k]
def missing(ns,records):
    need=[]
    for block in partitions(records,800):
        result=docs(ns,'fetch',{'ids':[x['_id'] for x in block],'include_fields':['uid','category']})
        if result.get('namespace',ns)!=ns:raise ValueError("Unexpected namespace alias")
        found=result['documents']
        for x in block:
            if x['_id'] not in found:need.append(x)
            elif any(found[x['_id']].get(k)!=x[k] for k in ('uid','category')):raise ValueError("Unexpected existing metadata")
    return need
def run(mode,embed,size=48):
    db=sqlite3.connect(f'file:{root}/var/corpus.sqlite?mode=ro',uri=True)
    rev,n=db.execute('select rev,passages from meta').fetchone()
    if rev!='2149d57ac280cdac87393b51a77f1c3d4ad263ee' or n!=41217:raise ValueError("Wrong snapshot")
    ns=f'nyaya-v4-{mode}-{rev[:12]}'
    rows=[dict(_id=f'c{i}',uid=u,category=t,text=f'title: {law} {title} | text: {p}') for i,u,t,law,title,p in db.execute('SELECT c.id,c.uid,u.category,c.law,c.heading,c.passage FROM chunks c JOIN units u USING(uid) ORDER BY c.id')]
    if len(rows)!=n:raise ValueError("Invalid corpus")
    emit('INDEX target',ns,n)
    from concurrent.futures import ThreadPoolExecutor
    pool=ThreadPoolExecutor(max_workers=4 if mode=='ri1' else 1)
    def write(block):
            vectors=embed(block)
            if len(vectors)!=len(block):raise ValueError("Bad count")
            data=[]
            for row,v in zip(block,vectors):
                if len(v)!=768 or not all(map(math.isfinite,v)) or sum(x*x for x in v)<1e-8:raise ValueError("Bad embedding")
                data.append(dict(_id=row['_id'],uid=row['uid'],category=row['category'],embedding=v))
            result=docs(ns,'upsert',dict(documents=data))
            if result.get('upserted_count')!=len(block):raise ValueError("Incomplete write")
            return len(block)
    done=0
    for part in partitions(rows,2400):
        pending=missing(ns,part)
        done+=len(part)-len(pending)
        for written in pool.map(write,partitions(pending,size)):
            done+=written
            if done==written or done%480==0 or done==n:emit("INDEX written or already present",done,n)
    pool.shutdown()
    for attempt in range(4):
        time.sleep(5)
        missing_rows=missing(ns,rows)
        emit('CHECK verified IDs, provision IDs and categories',n-len(missing_rows),n)
        if not missing_rows:break
    if missing_rows:raise ValueError('Incomplete index')
    for i in [0,20608,41216]:
        x=rows[i]
        v=docs(ns,'fetch',{'ids':[x['_id']],'include_fields':['embedding']})['documents'][x['_id']]['embedding']
        if len(v)!=768:raise ValueError('dimension')
        hits=docs(ns,'search',dict(top_k=5,score_by=[dict(type='dense_vector',fields=['embedding'],values=v)],include_fields=['uid']))['matches']
        emit('CHECK vector roundtrip',i+1,any(m['uid']==x['uid'] for m in hits))
    emit("SUMMARY",ns,n,"verified")
if __name__=='__main__':
    if sys.argv[1:]!=['--write']:raise SystemExit('Use --write to consume provider quota.')
    run('gemini',google)
