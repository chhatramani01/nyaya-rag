"""Answer-span and evidence audit. No LLM judge, telemetry or network required."""
import argparse, asyncio, json, os, sqlite3
from pathlib import Path
os.environ['RAGAS_DO_NOT_TRACK']='true'
from ragas.metrics.collections import QuotedSpansAlignment, StringPresence, ExactMatch

root=Path(__file__).resolve().parents[1]
db=sqlite3.connect(f"file:{root}/var/corpus.sqlite?mode=ro",uri=True)
def passage(uid):
    result=db.execute('SELECT passage FROM chunks WHERE uid=? AND pos=0',(uid,)).fetchone()
    return result[0] if result else ''

def baseline():
    for item in json.loads((root/'eval/challenge-lexical.json').read_text())['cases']:
        text=passage(item['first'])
        yield dict(expected=item['gold'],first=item['first'],claims=([dict(text=text[:180],
            quote=text[:180],source=1)] if text else []),sources=[dict(passage=text)])

async def evaluate(data):
    align=QuotedSpansAlignment(min_span_words=1,casefold=False)
    exact=ExactMatch()
    present=StringPresence()
    scores=[]; hits=[]; coverage=[]; checked=0; quoted=0
    for item in data:
        hits.append((await exact.ascore(reference=item['expected'],response=item['first'] or '')).value)
        coverage.append(int(bool(item['claims'])))
        for claim in item['claims']:
            index=claim['source']-1
            passage=item['sources'][index]['passage'] if 0<=index<len(item['sources']) else ''
            quote=claim['quote']
            checked+=1
            quoted+=(await present.ascore(reference=quote,response=passage)).value if quote else 0
            result=await align.ascore(response='"'+quote.replace('"','')+'"',retrieved_contexts=[passage])
            scores.append(result.value)
    negative=await align.ascore(response='"fabricated unrelated text for testing"',retrieved_contexts=['मूल प्रमाण'])
    return dict(questions=len(hits),answered=sum(coverage),claims=checked,top_source_exact=sum(hits)/len(hits),
        quoted_span_alignment=sum(scores)/len(scores) if scores else None,
        exact_quote_presence=quoted/checked if checked else None,negative_control=negative.value)

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--input',type=Path,help='JSON array of live answer cases')
    args=parser.parse_args()
    result=asyncio.run(evaluate(json.loads(args.input.read_text()) if args.input else baseline()))
    result['mode']='live' if args.input else 'extractive baseline, first 180 characters'
    print(json.dumps(result,indent=2))
