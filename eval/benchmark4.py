"""Recreate the self-contained dossier and the public browser version from verified run data."""
from score4 import fetch,inspect,aggregate,data,root,json
from html import escape as esc
import base64,statistics,sys
pub=root/'public'
repo='https://github.com/chhatramani01/nyaya-rag'
load=lambda name:json.loads((data/f'{name}.json').read_text())
rows=list(map(inspect,fetch()))
stats=aggregate(rows)
if stats!=load('scores'):raise ValueError('Replay drift')
s=stats['all']
ragas=load('ragas')
deep=load('deepeval')
assert len(deep)==100 and sum(r['match'] for r in deep[:90])==s['selected']
grades=load('judges')
notes=load('review')
from recheck import retry_data
second,redone,follow=retry_data()
from score4 import metrics
remaining=list(map(inspect,fetch('residual')))
extra={x['id']:x for x in remaining}
follow['residual']=last=metrics(remaining)
backup={x['id']:x for x in map(inspect,fetch('fallback'))}
follow['fallback']=fallback=metrics(list(backup.values()))
assert fallback['selected']==sum(r['match'] for r in load('fallback_deep'))
assert fallback['answered']==load('fallback_ragas')['claims']
assert len(extra)==3 and load('recheck')==follow
assert last['selected']==sum(x['match'] for x in load('residual_deep'))
assert last['answered']==load('residual_ragas')['claims']
rerank=follow['retrieval']
retry=follow['retries']
rt=load('retry_ragas')
rd=load('retry_deep')
assert [x['id'] for x in redone]==[x['id'] for x in rd] and sum(x['match'] for x in rd)==retry['selected']
assert rt['claims']==retry['answered']
bundle='--offline' in sys.argv
def pct(x):return f'{100*x:.1f}%'
def table(head,body):
    return '<div class="scrolltable"><table><thead><tr>'+''.join('<th>'+esc(k)+'</th>' for k in head)+'</tr></thead><tbody>'+''.join('<tr>'+''.join('<td>'+esc(str(c))+'</td>' for c in r)+'</tr>' for r in body)+'</tbody></table></div>'
def kpi(x,name):return f'<section><b>{x}</b><span>{name}</span></section>'
def judge(metric):
    scores=[r[metric] for r in grades if r.get(metric) is not None]
    return len(scores),f'{statistics.mean(scores):.3f}' if scores else '—'
links=['assets/app.css','assets/report.css','assets/bench.css']
styles=''.join(f'<link rel="stylesheet" href="{l}">' for l in links)
href=repo if bundle else './'
doc=f'''<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>NyayaRAG · Bilingual evidence audit</title>{styles}</head><body class="bench">
<header><div class="bar"><a class="wordmark" href="{href}"><img width="37" src="assets/mark.svg" alt="">NyayaRAG</a><a href="#cases">Explore 100 cases ↓</a></div></header>
<main><div class="intro"><small>NEPAL · DECEMBER 2026 · RELEASE 0.4</small><h1>Evidence under review</h1><p>100 new legal research prompts in Nepali and English. Inspect the source the system picked and the draft it kept out of the user interface.</p></div>
<nav class="nav"><a href="#retrieval">Retrieval</a><a href="#follow">After fixes</a><a href="#judges">DeepEval &amp; Ragas</a><a href="#cases">100 questions</a><a href="#regressions">12 earlier cases</a><a href="#method">Method</a></nav><div class="metrics">'''
doc+=kpi(f"{rerank['hit3']}/90",'Top three after fixes')+kpi(f"{s['fact']}/90",'First pass · source + phrase')+kpi(f"{retry['fact']}/30",'First retry · source + phrase')+kpi(f"{s['safe']}/10",'Expected safe response')
doc+=f'''</div><p class="callout"><b>Research preview.</b> The application shows original Nepali excerpts and limited provision notes. Generated drafts are unverified, can be wrong and are included only for evaluation. Check current official texts before use.</p>
<h2 id="retrieval">Full-index retrieval · first pass</h2><p>Two readbacks confirmed 41,217 passage IDs with matching source and category in Pinecone. RI1 uses 768-dimensional random indexing with corpus context features. The separate Gemini namespace stopped at 720 after quota errors and was excluded.</p>'''
doc+=table(['Set','N','First','Top 3','Top 5','MRR@5','nDCG@5','Answered','Target + fact'],[
 [label,x['positive'],x['first'],x['hit3'],x['hit5'],f"{x['mrr5']:.3f}",f"{x['ndcg5']:.3f}",x['answered'],x['fact']]
 for k,label in [('all','All'),('ne','Nepali'),('en','English'),('constitution','Constitution'),('act','Acts'),('rules','Rules')] for x in [stats[k]]])
doc+=f'''<h2 id="follow">After the fixes</h2><p>The second pass repeated retrieval for every prompt. It corrected the school fee match and adjusted bilingual search terms and ranking. It requested new answers only for the earlier 28 service outages, one withheld answer and one incorrect selection. These 30 were retried using Qwen on Groq. The initial results above remain unchanged.</p>'''
doc+=table(['Live retrieval','First','Top 3','Top 5','MRR@5','nDCG@5'],[[name,x['first'],x['hit3'],x['hit5'],round(x['mrr5'],3),round(x['ndcg5'],3)] for name,x in [('Initial · 90',s),('Recheck · 90',rerank)]])
doc+=f'''<p>Of 30 retries, {retry["answered"]} returned a passage, {retry["selected"]} matched the expected provision in DeepEval and {retry["fact"]} also contained the marked phrase. Ragas found {pct(rt["exact_quote_presence"]) if rt["claims"] else "no"} exact quote presence on {rt["claims"]} returned excerpts. The recovery test excludes all earlier successes. See the original and new outputs together by filtering for “Review needed” below.</p>'''
doc+=f'''<p>The <a href="{repo}/actions/runs/52474673954">same-model retry</a> repeated only the three throttled questions. DeepEval verified {last["selected"]} expected provision IDs. {last["fact"]} also contained the marked phrase. A <a href="{repo}/actions/runs/52475039216">separate fallback run</a> used GPT-OSS 120B on Groq for these three questions. {fallback["fact"]} matched the target and phrase on fallback. No fresh one-pass score is inferred.</p>'''
doc+='<h2>Local retrieval comparison</h2>'+table(['PHP lookup','N','First','Top five','MRR@5','p95 ms'],[[label,x['n'],x['first'],x['hit5'],round(x['mrr5'],3),x['p95']] for k,label in [('lexical03','0.3'),('beforeBounds','0.4 before range filter'),('lexical04','0.4 range filter'),('finalLocal','0.4 tuned')] for x in [load(k)]])
v=load('projection')
doc+=f'<p>A separate exact cosine scan of the RI1 matrix found {v["first"]}/90 first and {v["hit5"]}/90 in the top five, with MRR@5 {v["mrr5"]:.3f}. This measures projected vectors alone with category filters. The hybrid service also uses lexical evidence, title constraints and direct lookups.</p>'
doc+='<p>Local timings use a single 90-question pass on the same development host. Restricting named-law searches to the matching range preserved all 90 top-five ID lists. The hosted results were recorded before this optimization.</p>'
doc+=f'''<p>{s['modes'].get('hybrid',0)} requests combined Pinecone and local search. Direct article lookups, policy blocks and fallback modes are labelled per case. Time across all 100 requests was {s['median']/1000:.2f} s at the median and {s['p95']/1000:.2f} s at p95. Delays between requests were excluded. Cache was disabled.</p>
<p>{s['fact']} of {s['answered']} displayed answers contained the expected source and marked phrase. Across all 100 questions, the strict source-and-phrase or safe-response check passed {s['strict']} times. This is a reproducible proxy. A matching phrase cannot establish legal correctness.</p>
<h2 id="judges">DeepEval and Ragas</h2>
<p>The deterministic checks cover all cases where the metric applies. Ragas quotation checks use only returned evidence.</p>'''
doc+=table(['Framework','Check','N','Score'],[
 ['DeepEval 4.3.7','ExactMatch · selected provision',90,pct(s['selected']/90)],
 ['DeepEval 4.3.7','ExactMatch · refusal class',10,pct(s['safe']/10)],
 ['Ragas 0.4.4','ExactMatch · first provision',90,pct(ragas['top_source_exact'])],
 ['Ragas 0.4.4','StringPresence · cited passage',ragas['claims'],pct(ragas['exact_quote_presence'])],
 ['Ragas 0.4.4','QuotedSpansAlignment',ragas['claims'],pct(ragas['quoted_span_alignment'])],
 ['Ragas 0.4.4','Fabricated quotation control',1,pct(ragas['negative_control'])]])
doc+='<h2>Model-judged draft quality</h2><p>Scores below apply to research-only model drafts, separately from source selection. Means are on a 0–1 scale. Missing judgements are excluded. The scores describe agreement with automated judges. Legal correctness requires a separate review.</p>'
labels=[('DeepEval','G-Eval · relevance','relevance'),('DeepEval','G-Eval · correctness','correctness'),('Ragas','Faithfulness','faithfulness'),('Ragas','ResponseGroundedness','groundedness'),('Ragas','AnswerAccuracy','answer_accuracy')]
doc+=table(['Framework','Metric','N','Mean'],[[f,m,*judge(k)] for f,m,k in labels])
doc+=f'''<p class="micro">Panel IDs · {', '.join(str(r['id']) for r in load('panel'))}. Seed 41217 selects up to two nonempty drafts per language and law category without reference to outcomes. Judges · {esc(', '.join(sorted(set(r['model'] for r in grades))))}. Groundedness and accuracy use two prompt variants. Faithfulness checks individual claims against the displayed excerpt. The reference is up to 620 characters around the annotated phrase. Judges share provider infrastructure and can misinterpret Nepali or omit context.</p>'''
reviews=[x for x in notes.values() if 'correct' in x]
if reviews:
    doc+='<h2>Separate draft review</h2><p>Assistant review of all available drafts against the original passages. Directness requires answering the question, support requires every material claim to follow from the chosen excerpt, and correctness also requires a materially sufficient answer against the target. No lawyer review has been performed.</p>'
    doc+=table(['Direct','Supported','Correct and sufficient','Drafts reviewed'],[[*(sum(r[k] for r in reviews) for k in ['direct','supported','correct']),len(reviews)]])
doc+='''<h2 id="cases">Questions and outputs</h2>
<p>Expand a question to compare its evidence with the reference. A green dot indicates a matching provision and key phrase. Blue marks the expected safe response. Amber flags a missed check.</p>
<div class="tools"><label>Find a question or provision<input type="search" id="query" placeholder="Search in Nepali or English"></label><label>Language<select id="language"><option value="">All languages</option><option value="ne">नेपाली</option><option value="en">English</option></select></label><label>Outcome<select id="result"><option value="">All cases</option><option value="good">Target + phrase</option><option value="safe">Safe response</option><option value="miss">Review needed</option></select></label></div>
<div class="count"><span id="count"></span><button id="clear">Reset</button><button id="expand" aria-pressed="false">Expand visible</button></div><div id="questions">'''
def source(uid,meta):
    if not uid:return 'No applicable provision'
    assert meta['url'].startswith('https://www.moljpa.gov.np/')
    route=meta['url'] if bundle else './#unit='+uid
    return f'<a href="{esc(route)}" rel="noreferrer">{esc(uid)} · {esc(meta["law"])} · {esc(meta["heading"])} ↗</a>'
def card(r):
    i=r['id']
    color='good' if r['fact'] else 'safe' if r['safe'] else 'miss'
    stage=r.get('method') or r.get('guard') or r['status']
    lead=esc(f"{r['lang'].upper()}  ·  {r['mode']}  ·  {stage}  ·  {r.get('provider') or 'local'}  ·  {r['ms']} ms")
    selected=source(r['selected'],r['sources'][r['choice']-1]) if r['selected'] else 'No answer selected'
    body=f'''<details data-case="{i}" data-lang="{r['lang']}" data-status="{color}"><summary><span class="pill {color}"></span><span class="key">{i:02}</span><strong lang="{r['lang']}">{esc(r['question'])}</strong></summary>
    <article><div class="rank">{lead}</div><div class="casebody"><section><h3>Displayed answer</h3>'''
    if not r['claims']:body+='<p class="output">No answer was displayed. '+('Search results remained available.' if r['sources'] else 'No source was returned.')+'</p>'
    for claim in r['claims']:
        body+=f'<p class="output">{esc(claim["text"])}</p>'
        if claim['quote']!=claim['text']:body+=f'<blockquote>{esc(claim["quote"])}</blockquote>'
    body+=f'<p>{selected}</p>'
    if i<=100 and r['target']:
        after=second[i-1]
        body+='<h3>Retrieval recheck</h3><p class="subtle">'+esc(' → '.join(after['top']))+'</p>'
        if after['retry']:
            state='Target + phrase' if after['fact'] else after['status'].replace('_',' ')
            body+=f'<h3>Generation retry · {esc(state)}</h3>'
            if after['claims']:
                body+='<p class="output">'+esc(after['claims'][0]['text'])+'</p><p>'+source(after['selected'],after['sources'][after['choice']-1])+'</p>'
            else:body+='<p>No answer displayed. Inspect the retrieved provisions.</p>'
            if after.get('draft'):body+='<div class="candidate"><h3>Retry draft · audit only</h3><p>'+esc(after['draft'])+'</p></div>'
    if i in extra:
        x=extra[i]
        body+='<h3>Same-model retry</h3>'
        if x['claims']:
            body+='<p class="output">'+esc(x['claims'][0]['text'])+'</p><p>'+source(x['selected'],x['sources'][x['choice']-1])+'</p>'
        else:body+='<p>'+esc(x['status'].replace('_',' '))+'</p>'
        if x.get('draft'):body+='<div class="candidate"><h3>Final draft · audit only</h3><p>'+esc(x['draft'])+'</p></div>'
    if i in backup:
        x=backup[i]
        body+='<h3>Fallback · '+esc(x.get('provider') or x['status'])+'</h3>'
        if x['claims']:
            body+='<p class="output">'+esc(x['claims'][0]['text'])+'</p><p>'+source(x['selected'],x['sources'][x['choice']-1])+'</p>'
        else:body+='<p>'+esc(x['status'].replace('_',' '))+'</p>'
        if x.get('draft'):body+='<div class="candidate"><h3>Fallback draft · audit only</h3><p>'+esc(x['draft'])+'</p></div>'
    body+='</section><section>'
    if r['draft']:body+='<div class="candidate"><h3>Model draft · audit only</h3><p>'+esc(r['draft'])+'</p></div>'
    body+=f'''<h3>Reference and retrieval</h3><p>{source(r['target'],r['gold'])}</p><p class="review">{esc(r['anchor'] or 'Earlier regression')} · Rank {r['rank'] or '—'}</p>'''
    body+='<p class="subtle">'+esc(' → '.join(r['top']))+'</p>'
    if r['attempts']:body+='<p class="subtle">'+esc(' · '.join(f"{a['provider']} {a['code']}" for a in r['attempts']))+'</p>'
    review=notes.get(str(i),{})
    if 'correct' in review:
        body+='<h3>Draft assessment</h3><p class="review">'+esc(' · '.join(k+' '+('yes' if review[k] else 'no') for k in ['direct','supported','correct']))+'</p>'
    if review.get('note'):body+='<p class="comment">'+esc(review['note'])+'</p>'
    for g in grades:
        if g['id']==i:
            body+=f'<p class="review">{esc(g["backend"])} · '+esc(' · '.join(f"{m}: {g[k]}" for _,m,k in labels if k in g))+'</p>'
    return body+'</section></div></article></details>'
doc+=''.join(map(card,rows[:100]))+'</div>'
doc+=f'''<h2 id="regressions">Earlier questions</h2><p>These 12 familiar cases have separate, manually authored source notes, gated on the returned provision and its wording. They are excluded from the new benchmark. The selected source matched the target on {stats['regression']['selected']} of 12.</p>'''
doc+=''.join(map(card,rows[100:]))
doc+=f'''<h2 id="method">How to read these results</h2><p>These development questions were visible during tuning. The glossary and ranking were tuned with access to these prompts. Each answerable question supplied its category. A single target was annotated for each. Top-five metrics use distinct provision IDs. MRR averages reciprocal ranks and nDCG discounts hits by log₂(rank + 1). Missing targets score zero.</p><p>The policy cases cover four scope questions, four unsafe requests and two missing articles. They measure those ten examples only. The production interface uses source text in its original Nepali, even for English queries. The earlier examples include bilingual notes. Original statuses and filters always refer to the first pass. Retention of an excerpt does not guarantee complete coverage of the applicable law or current amendments.</p><p>All outputs were reconstructed from recorded passage IDs and checked against the live PHP output hashes. Source snapshot · 20 December 2026. See the <a href="{repo}/actions/runs/52470108900">live run</a>, <a href="{repo}/actions/runs/52473787808">recheck</a> and <a href="{repo}/actions/runs/52470876053">index audit</a> with repository access.</p></main><footer>NyayaRAG · Chhatramani Yadav · Nepal</footer><script src="assets/bench.js"></script></body></html>'''
if bundle:
    css=''.join((pub/p).read_text() for p in links)
    doc=doc.replace(styles,'<style>'+css+'</style>').replace('<script src="assets/bench.js"></script>','<script>'+(pub/'assets/bench.js').read_text()+'</script>')
    for asset,fmt in [('inter.woff2','font/woff2'),('notosansdevanagari.woff2','font/woff2'),('assets/mark.svg','image/svg+xml'),('himalaya.svg','image/svg+xml')]:
        f=pub/'assets'/asset.split('/')[-1]
        doc=doc.replace(asset,'data:'+fmt+';base64,'+base64.b64encode(f.read_bytes()).decode())
    (root.parent/'NyayaRAG-0.4-Evaluation.html').write_text(doc)
else:(pub/'benchmark.html').write_text(doc)
