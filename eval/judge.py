"""Optional paid semantic audit. Accept only the public challenge run."""
import asyncio
import json
import math
import os
from pathlib import Path
import sys
os.environ['RAGAS_DO_NOT_TRACK']='true'
from openai import AsyncOpenAI
from ragas.llms.base import llm_factory
from ragas.metrics.collections import Faithfulness, ContextRelevance

root=Path(__file__).resolve().parents[1]

def metrics(key,model):
    client=AsyncOpenAI(api_key=key,base_url='https://generativelanguage.googleapis.com/v1beta/openai/',
                       timeout=45,max_retries=1)
    llm=llm_factory(model,client=client)
    return Faithfulness(llm=llm),ContextRelevance(llm=llm)

async def main():
    if sys.argv[1:]!=['--allow-judge-calls']:
        print('No calls. Use --allow-judge-calls to evaluate public challenge outputs.')
        return
    model=os.environ['JUDGE_MODEL']
    faith,relevance=metrics(os.environ['GEMINI_API_KEY'],model)
    cases=json.loads((root/'eval/challenge.json').read_text())
    answers=json.loads((root/'var/live.json').read_text())
    if [x['question'] for x in answers]!=[x[0] for x in cases]:
        raise ValueError('Expected the complete public challenge run')
    results=[]
    for i,ans in enumerate(answers):
        item={'case':i+1,'status':ans['status'],'retrieval':ans['mode']}
        ctx=[r['passage'] for r in ans['sources']]
        text=' '.join(c['text'] for c in ans['claims'])
        if ctx and text:
            args={'user_input':ans['question'],'retrieved_contexts':ctx}
            for name,metric,extra in [('faithfulness',faith,{'response':text}),('context_relevance',relevance,{})]:
                try:
                    result=await metric.ascore(**args,**extra)
                    item[name]=result.value if math.isfinite(result.value) else None
                except Exception as exc:
                    item[name]=None
                    item[name+'_error']=type(exc).__name__
        results.append(item)
    report={'judge':model,'results':results}
    for key in ['faithfulness','context_relevance']:
        values=[r[key] for r in results if r.get(key) is not None]
        report[key]={'count':len(values),'mean':sum(values)/len(values) if values else None}
    print(json.dumps(report,indent=2))
    if not report['faithfulness']['count']:
        sys.exit(1)
if __name__=='__main__':
    asyncio.run(main())
