"""Transport for public-only, isolated, ID-keyed calls. Do not use this batcher with user conversations."""
import os,sys,json,time,re,urllib.request,urllib.error,subprocess
from pathlib import Path
root=Path(__file__).resolve().parents[1]
base=root/'eval/v5'
def read(k):return json.loads((base/f'{k}.json').read_text())
def php(*args):return subprocess.check_output(['php',str(root/'eval/replay5.php'),*args]).decode()
def log(label,x):print(label,json.dumps(x,ensure_ascii=False,separators=(',',':'),allow_nan=False),flush=True)
def compact(x):return json.dumps(x,separators=(',',':'),ensure_ascii=False)
def chat(model,system,body,limit):
    payload={'model':model,'messages':[{'role':'system','content':system},{'role':'user','content':compact(body)}],'temperature':0,'max_tokens':limit,'response_format':{'type':'json_object'}}
    payload['reasoning_effort']='none' if model.startswith('qwen/') else 'low'
    req=urllib.request.Request('https://api.groq.com/openai/v1/chat/completions',compact(payload).encode(),{'Content-Type':'application/json','Authorization':'Bearer '+os.environ['GROQ_API_KEY'],'User-Agent':'NyayaRAG-qa/0.5'})
    for attempt in range(5):
        t=time.monotonic()
        try:
            with urllib.request.urlopen(req,timeout=50) as r:
                out=json.load(r)
                log('USAGE',[model,round(time.monotonic()-t,2),out.get('usage',{}).get('total_tokens'),r.headers.get('x-ratelimit-remaining-requests')])
                return json.loads(out['choices'][0]['message']['content'])
        except urllib.error.HTTPError as err:
            detail=err.read().lower()
            daily=b'per day' in detail or b'tpd' in detail or b'rpd' in detail
            delay=max(5,float(err.headers.get('retry-after','8')))
            log('RETRY',[model,err.code,'daily' if daily else 'transient',round(delay)])
            if daily or delay>100 or err.code in (401,403,404,413):raise RuntimeError('Provider unavailable')
            if err.code==400:raise ValueError('Schema or context')
            time.sleep(min(85,delay+1))
        except (KeyError,IndexError,json.JSONDecodeError):
            raise ValueError('Invalid transport')
        except Exception as e:
            log('RETRY',[model,type(e).__name__]);time.sleep(5)
    raise RuntimeError('No response')
def keyed(raw):
    if not isinstance(raw,dict) or not isinstance(raw.get('items'),list):return {}
    result={}
    for r in raw['items']:
        if not isinstance(r,dict) or not str(r.get('id','')).isdecimal():continue
        i=int(r['id'])
        if i in result:result[i]=None
        else:result[i]=r
    return result
def generate():
    if '--rescue' in sys.argv:
        packets=read('second_pass')
        for x in packets:x.pop('docs')
    else:
        packets=json.loads(php('--packets'))
        assert len(packets)==100
    model=os.getenv('BENCH_MODEL','qwen/qwen3.8-27b')
    todo=[p for p in packets if p['id'] in wanted()]
    prefix=php('--instruction')
    while todo:
        batch=[]
        while todo and len(batch)<5 and (not batch or len(compact(batch+[todo[0]]).encode())<10500):
            batch.append(todo.pop(0))
        for attempt in range(3):
            if not batch:break
            try:outputs=keyed(chat(model,prefix,batch,1650))
            except ValueError:outputs={}
            for p in batch.copy():
                i=p['id'];item=outputs.get(i)
                if not item or type(item.get('source'))!=int or not isinstance(item.get('answer'),str):continue
                log('GENERATED',dict(id=i,model=model,source=item['source'],answer=item['answer']))
                batch.remove(p)
            if batch:log('INVALID',[p['id'] for p in batch])
        if batch:raise ValueError('Unparsed output')
def wanted():
    return set(map(int,os.getenv('EVAL_IDS',','.join(map(str,range(1,101)))).split(',')))
if __name__=='__main__':generate()
