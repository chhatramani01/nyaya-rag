"""Recompute metrics from a trusted live workflow's public RESULT lines, including Ragas."""
import argparse,json,re,subprocess,sys
from replay import root,expand
from report import report
from pathlib import Path
cli=argparse.ArgumentParser()
cli.add_argument("log",type=Path)
cli.add_argument("id",type=int)
cli.add_argument("date")
args=cli.parse_args()
log=args.log.read_text()
def read(key):
    return [json.loads(m[1]) for m in re.finditer(r'^(?:\d{4}-\S+ )?'+key+r' (.+)$',log,re.M)]
if not re.search(r'^(?:\d{4}-\S+ )?CLEAN verified\s*$',log,re.M):raise ValueError('Cleanup unconfirmed')
rows=read('RESULT')
data=expand(rows)
path=root/'var/candidate.json'
path.write_text(json.dumps(data,ensure_ascii=False))
audit=json.loads(subprocess.check_output([sys.executable,str(root/'eval/ragas_eval.py'),'--input',str(path)]))
stats=dict(run_id=str(args.id),date=args.date,providers=read('START')[0]['providers'],cleanup='verified',
           documents=read('READY')[0],probes=read('PROBE'),ragas=audit,**report(data))
for name,value in [('scores',stats),('run',rows)]:
    (root/'var'/f'candidate-{name}.json').write_text(json.dumps(value,indent=2,ensure_ascii=False)+'\n')
print(json.dumps({k:v for k,v in stats.items() if k not in ['probes','cases']},indent=2))
