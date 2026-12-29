"""Render the public test report. Never load user conversations or application state."""
from pathlib import Path
import json, statistics, sqlite3, sys, base64
from html import escape as h
from replay import expand, challenge, root
from report import report

public = root/'public'
def load(name):return json.loads((root/'eval/v3'/f'{name}.json').read_text())
def table(head,rows):
    cols=''.join('<th>'+h(t)+'</th>' for t in head)
    return '<div class="scrolltable"><table><thead><tr>'+cols+'</tr></thead><tbody>'+''.join(
        '<tr>'+''.join('<td>'+h(str(value))+'</td>' for value in row)+'</tr>' for row in rows)+'</tbody></table></div>'
def metric(value,label):
    return f'<section><b>{value}</b><span>{label}</span></section>'
def seconds(ms): return f'{ms/1000:.2f} s'
def ratio(x):return '—' if x is None else f'{x:.3f}'
def attempts(r):
    return ' → '.join(f"{a['provider']} {a['code']}" for a in r['attempts'])
def status(r):
    ok = r['status']=='answered'
    label = {'answered':'Accepted','unverified':'Withheld','provider_unavailable':'Unavailable'}.get(r['status'],r['status'])
    return '<span class="flag '+('ok' if ok else '')+'">'+h(label)+'</span>'
def source(uid):
    law,title,url=db.execute('SELECT law,heading,url FROM units WHERE uid=?',(uid,)).fetchone()
    assert url.startswith('https://www.moljpa.gov.np/')
    route=url if offline else './#unit='+uid
    return f'<a href="{h(route)}" rel="noreferrer">{h(uid)} · {h(law)} · {h(title)} ↗</a>'
def output(r):
    if not r['claims']:
        return '<p>No generated answer was displayed. The interface retained source excerpts.</p>'
    content=''
    for c in r['claims']:
        uid=r['sources'][c['source']-1]['uid']
        content+=f'<p lang="ne">{h(c["text"])} [{c["source"]}]</p><blockquote lang="ne">{h(c["quote"])}</blockquote>{source(uid)}'
    return content
def score(name):
    data=expand(load(name+'-run'))
    total=load(name+'-scores')
    if any(total[k]!=v for k,v in report(data).items()):raise ValueError('Result mismatch')
    for probe in total['probes']:
        for claim in probe['answer']['claims']:
            text=db.execute("SELECT passage FROM chunks WHERE uid='constitution-000:section-31' ORDER BY id LIMIT 1").fetchone()[0]
            if claim['source']!=1 or claim['quote'] not in text:
                raise ValueError('Invalid Article 31 probe')
    return data,total

offline='--standalone' in sys.argv
db=sqlite3.connect(f'file:{root}/var/corpus.sqlite?mode=ro',uri=True)
baseline,b=score('baseline')
initial,a=score('initial')
initial_notes=load('initial-notes')
interim,m=score('interim')
interim_notes=load('interim-notes')
live,s=score('live')
if len({x['run_id'] for x in (a,b,m,s)}) != 4:
    raise ValueError('Expected four independent runs')
prior,latest=load('before'),load('after')
notes=load('review')
assert len(notes)==len(live)==len(initial_notes)==len(interim_notes)
rt=statistics.median([r['retrieval_ms'] for r in live])
repo='https://github.com/chhatramani01/nyaya-rag'
back=repo if offline else './'
html=f'''<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>NyayaRAG · Live evaluation in Nepal</title>
<link rel="stylesheet" href="assets/app.css"><link rel="stylesheet" href="assets/report.css"></head>
<body><header><div class="bar"><a class="wordmark" href="{back}"><img width="37" alt="" src="assets/mark.svg">NyayaRAG</a><a href="#questions">Test questions ↓</a></div></header>
<main><div class="intro"><small>Nepal · 29 December 2026</small><h1>Retrieval and answers</h1><p>Four live runs on the same 12 public questions. Compare each response with the text of the provision it cites.</p></div><div class="metrics">'''
html+=metric(f"{round(s['hit1']*12)}/12",'Expected provision first')+metric(f"{round(s['hit5']*12)}/12",'Within first five')+metric(f"{s['answered']}/12",'Accepted answers')+metric(f"{s['citing_target']}/12",'Cited expected provision')+'</div>'
html+=f'''<p class="callout"><b>Research preview.</b> An exact quotation can still support a misleading answer. <a href="#case-8">Case 8</a> misapplies a family-specific amount. “Accepted” means the automated checks passed. Check the complete provision and current amendments before relying on it.</p>
<h2>End-to-end live test</h2>'''
rows=[]
for name,d,items in [('0.2 · Google first',b,baseline),('0.3 · Initial',a,initial),('0.3 · Prompt update',m,interim),('0.3 · Stricter review',s,live)]:
    rows.append([name,f"{d['answered']}/12",f"{d['citing_target']}/12",ratio(d['mrr5']),ratio(d['ndcg5']),seconds(statistics.median([r['ms'] for r in items])),seconds(d['p95_ms'])])
html+=table(['Pipeline','Answered','Cited target','MRR@5','nDCG@5','Median','p95'],rows)
html+=f'''<p>All {s['hybrid']} hybrid searches used Google Gemini Embedding 2 and Pinecone alongside local search. Median initial retrieval took {rt:.1f} ms. End-to-end times include unsuccessful attempts. Compared with 0.2, the 0.3 runs used a different provider order, context selection, request deadlines and pacing. Latency differences reflect all of these changes. The latest median includes withheld answers. Median time for accepted answers was {seconds(statistics.median(r['ms'] for r in live if r['claims']))}.</p>
<p>All runs used the full 41,217-passage local corpus. The earlier temporary vector pool held {b['documents']} passages, including hand-selected targets. The revised runs used a pool of {s['documents']} passages drawn from the first three local results per prompt plus two probe records. This measures reranking in a small query-dependent pool. Production-scale cloud recall remains unknown. All cleanup checks returned zero matches.</p>
<h2>Provider checks</h2><p>For the latest run, each configured generator received the same education question and Article 31 excerpt separately. These calls are outside the twelve scored cases.</p>'''
for p in s['probes']:
    ans=p['answer']
    html+=f"""<details><summary>{status(ans)} <strong>{h(p['name'])} · {seconds(p['ms'])}</strong></summary><article><p>आधारभूत शिक्षामा पहुँचको हक कसलाई छ?</p><div class="rank">{h(attempts(p))}</div>{output(dict(ans,sources=[dict(uid='constitution-000:section-31')]))}</article></details>"""
html+='<details class="history"><summary>Compare earlier provider checks</summary><article>'+table(['Stage','Generator','Result','Tries','Elapsed'],[[label,p['name'],p['answer']['status'],attempts(p),seconds(p['ms'])] for label,d in [('Initial',a),('Prompt update',m)] for p in d['probes']])+'</article></details>'
html+='<h2 id="questions">Prompts, outputs and evidence</h2><p>Expand any case to see the original user prompt, response, verbatim Nepali text, target rank and provider attempts. The notes are engineering observations, pending legal review. In the prompt update run, the additional safety checks had passed isolated tests but were missing from the answer validation step. Replaying the results through the corrected checks rejected six of twelve answers. The final run used the corrected validator on fresh model outputs. The earlier outputs below contain known errors. Do not rely on them.</p>'
first=True
for i,(row,c,review) in enumerate(zip(live,s['cases'],notes),1):
    opened=' open' if (first and row['claims']) or i==8 else ''
    if opened:first=False
    html+=f"""<details id="case-{i}"{opened}><summary><span class="key">{i:02}</span>{status(row)} <strong>{h(row['question'])}</strong></summary>
    <article><div class="rank">{h(row['mode'])} · {h(' → '.join(row['steps']))} · {seconds(row['ms'])} · {h(attempts(row))}</div>
    <b>Displayed answer · {h(row['provider'] or 'No provider completed')}</b>{output(row)}
    <p class="comment">{h(review)}</p><b>Expected provision · Rank {c['rank'] or 'outside top five'}</b><br>{source(row['expected'])}
    <div class="rank">Returned IDs · {h(' · '.join(x['uid'] for x in row['sources']))}</div>
    <details><summary>Prompt update · before validator fix</summary><article><div class="rank">{h(interim[i-1]['status'])} · {seconds(interim[i-1]['ms'])}</div>{output(interim[i-1])}<p class="comment">{h(interim_notes[i-1])}</p></article></details>
    <details><summary>Initial 0.3 output · before stricter checks</summary><article><div class="rank">{h(initial[i-1]['status'])} · {seconds(initial[i-1]['ms'])}</div>{output(initial[i-1])}<p class="comment">{h(initial_notes[i-1])}</p></article></details>
    <details><summary>Compare with 0.2</summary><article><div class="rank">{h(baseline[i-1]['status'])} · {seconds(baseline[i-1]['ms'])}</div>{output(baseline[i-1])}</article></details></article></details>"""
html+='<h2>Local search across all 696 documents</h2>'
html+='<div class="comparison">'
for key,label in [('challenge','Top five · paraphrases'),('transfer','Top five · additional set')]:
    html+='<section><b>'+label+'</b>'
    for version,src in [('0.2',prior),('0.3',latest)]:
        d=src[key]
        html+=f'<label>{version}<progress value="{d["hit5"]}" max="{d["n"]}"></progress>{d["hit5"]}/{d["n"]}</label>'
    html+='</section>'
html+='</div>'
rows=[]
for key,label in [('cases','Direct lookups'),('challenge','Paraphrases'),('transfer','Additional questions')]:
    for version,src in [('0.2',prior),('0.3',latest)]:
        d=src[key]
        rows.append([label,version,d['n'],d['hit1'],d['hit5'],ratio(d['mrr5']),d['p50'],d['p95']])
html+=table(['Set','Build','N','Hit@1','Hit@5','MRR@5','Median ms','p95 ms'],rows)
html+='<p>Three in-process passes per set on the same development host. Only retrieval is timed. The direct and paraphrase questions informed development. The additional set was written separately and shares topics. None is a blind legal benchmark.</p>'
html+='<h2>Ragas quotation audit</h2>'
rows=[]
for version,run in [('0.2',b),('0.3 initial',a),('0.3 prompt update',m),('0.3 stricter',s)]:
    audit=run['ragas']
    rows.append([version,audit['claims'],ratio(audit['top_source_exact']),ratio(audit['exact_quote_presence']),ratio(audit['quoted_span_alignment']),ratio(audit['negative_control'])])
html+=table(['Build','Claims','Exact first ID','String presence','Span alignment','False quote control'],rows)
html+=f'''<p>First ID uses all questions. The two quotation measures use accepted claims only. The app retrieves each quoted span directly from the source. Those scores test extraction integrity and cannot measure whether a claim follows from the quotation. No independent LLM judge or lawyer accuracy score is claimed.</p><p>One annotated target per question. Repeated provision IDs count once. Rank r within five contributes 1/r to MRR and 1/log₂(1+r) to nDCG. Some questions have other plausible sources. p95 is the nearest-rank percentile and equals the slowest request for twelve observations.</p><p>Provider attempts show HTTP status or client timeout (408). A 200 means a response arrived. Answers can still be withheld after parsing or review. 422 may also indicate an empty reply. Source material dates to 20 December 2026.</p>
<p><a href="{repo}/actions/runs/{b['run_id']}/attempts/2">Baseline run ↗</a> · <a href="{repo}/actions/runs/{a['run_id']}">Initial run ↗</a> · <a href="{repo}/actions/runs/{m['run_id']}">Prompt update ↗</a> · <a href="{repo}/actions/runs/{s['run_id']}">Revised run ↗</a> · GitHub access required</p>
</main><footer>NyayaRAG · Chhatramani Yadav · Nepal</footer></body></html>'''
if offline:
    css=''.join((public/'assets'/f).read_text() for f in ('app.css','report.css'))
    html=html.replace('<link rel="stylesheet" href="assets/app.css"><link rel="stylesheet" href="assets/report.css">','<style>'+css+'</style>')
    for path,mime in [('assets/mark.svg','image/svg+xml'),('himalaya.svg','image/svg+xml'),('inter.woff2','font/woff2'),('notosansdevanagari.woff2','font/woff2')]:
        file=public/path if path.startswith('assets/') else public/'assets'/path
        html=html.replace(path,'data:'+mime+';base64,'+base64.b64encode(file.read_bytes()).decode())
    (root.parent/'NyayaRAG-0.3-Evaluation.html').write_text(html)
else:
    (public/'evaluation.html').write_text(html)
