from pathlib import Path
import runpy
chunks=runpy.run_path(str(Path(__file__).resolve().parents[1]/'bin'/'corpus.py'))['chunks']
for body in ['a','b'*1400, 'यो ऐन लागू हुनेछ ।\n'*910,'न'*160620,'न' * 1390 + ' ।' + 'हक '*900]:
    out=list(chunks(body))
    assert all(body[pos:pos+len(span)]==span and 0<len(span)<=1400 for pos,span in out)
    assert out[0][0]==0
    assert all(a+len(x)-b==160 for (a,x),(b,_) in zip(out,out[1:]))
    assert out[-1][0]+len(out[-1][1])==len(body)
print('Chunk boundaries passed')
