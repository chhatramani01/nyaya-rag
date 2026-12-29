"""One public-language connectivity test per configured model. Report only status and throttle metadata."""
import json,os,re,urllib.request as u,urllib.error as e
for model in ['qwen/qwen3.8-27b','openai/gpt-oss-120b','openai/gpt-oss-20b','gemma-4-31b-it','openrouter/free']:
    google=model.startswith('gemma')
    router=model.startswith('openrouter')
    url='https://generativelanguage.googleapis.com/v1beta/models/'+model+':generateContent' if google else ('https://openrouter.ai/api/v1/chat/completions' if router else 'https://api.groq.com/openai/v1/chat/completions')
    key=os.getenv('GEMINI_API_KEY' if google else ('OPENROUTER_API_KEY' if router else 'GROQ_API_KEY'))
    if not key:continue
    prompt='Return the number one as JSON {"n":1}.'
    body={'model':model,'messages':[{'role':'user','content':prompt}],'max_tokens':300,'temperature':0} if not google else {'contents':[{'parts':[{'text':prompt}]}],'generationConfig':{'maxOutputTokens':300,'thinkingConfig':{'thinkingLevel':'minimal'}}}
    req=u.Request(url,json.dumps(body).encode(),{'Content-Type':'application/json','User-Agent':'NyayaRAG/0.5',**({'x-goog-api-key':key} if google else {'Authorization':'Bearer '+key})})
    try:
        x=u.urlopen(req,timeout=25)
        d=json.load(x)
        print('CAP',model,x.status,(d.get('usage') or {}).get('total_tokens'),flush=True)
    except e.HTTPError as x:
        reason=x.read().lower()
        print('CAP',model,x.code,'daily' if (b'tpd' in reason or b'per day' in reason) else 'transient or unknown',flush=True)
    except Exception as x:print('CAP',model,type(x).__name__,flush=True)
    else:
        for k,v in x.headers.items():
            if 'ratelimit' in k.lower() and re.fullmatch('[0-9.smh]+',v):print('CAP',k,v)
