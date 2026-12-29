"""Recompute four release reports from recorded public outputs. No provider keys needed."""
import asyncio
import json
from ragas_eval import evaluate
from replay import root, expand
from report import report

def read(name):
    return json.loads((root / 'eval/v3' / f'{name}.json').read_text())

async def verify():
    seen=set()
    for name in ['baseline','initial','interim','live']:
        items=expand(read(name+'-run'))
        saved=read(name+'-scores')
        if saved['run_id'] in seen:
            raise ValueError('Duplicate recorded run')
        seen.add(saved['run_id'])
        score=report(items)
        audit=await evaluate(items)
        for data,expected in [(score,saved),(audit,saved['ragas'])]:
            for key,actual in data.items():
                if actual != expected[key]:
                    raise ValueError(f'{name} {key} differs from published value')
        print(f"{name}: {len(items)} questions, {score['answered']} accepted, {audit['claims']} claims verified against stored spans")
if __name__=='__main__':
    asyncio.run(verify())
