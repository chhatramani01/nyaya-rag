"""768-dim random indexing: IDF-weighted term features + corpus context features.
No transformer weights or external provider needed. See src/project.php for PHP query encoding.
"""
from pathlib import Path
import hashlib,json,sqlite3,math,sys
import numpy as np
from scipy.sparse import csr_matrix
from populate import run,root
def coords(key):
    h=hashlib.sha256(key.encode()).digest()
    return [(int.from_bytes(h[i:i+2],'big')%768,1 if h[i+2]&1 else -1) for i in range(0,24,3)]
def build():
    db=sqlite3.connect(f'file:{root}/var/retrieval.sqlite?mode=ro',uri=True)
    term=[];doc=[];weight=[];contexts=[];direct=[]
    for i,(token,idf,raw) in enumerate(db.execute('select term,idf,postings from terms order by term')):
        direct.append(coords('t:'+token))
        entries=[(w,d) for posts in json.loads(raw).values() for w,d in posts]
        scale=math.sqrt(sum(w*w for w,d in entries)) or 1
        idf=min(6,max(.35,idf))
        for w,d in entries:
            term.append(i);doc.append(d-1);weight.append(min(650,w)*idf);contexts.append(w/scale)
    def projection(features):
        v=np.zeros((len(features),768),np.float32)
        for i,pairs in enumerate(features):
            for j,s in pairs:v[i,j]+=s
        return v
    C=csr_matrix((np.array(contexts,np.float32),(term,doc)),shape=(len(direct),41217))
    T=csr_matrix((np.array(weight,np.float32),(doc,term)),shape=C.T.shape)
    basis=projection(direct)+.65*(C@projection([coords('d:'+str(i+1)) for i in range(41217)]))
    V=T@basis
    # Very common terms have capped postings. Keep a term projection even for the long tail.
    src=sqlite3.connect(f'file:{root}/var/corpus.sqlite?mode=ro',uri=True)
    import re,unicodedata
    short=np.flatnonzero(np.linalg.norm(V,axis=1)<1e-8)
    for d in short:
        row=src.execute('SELECT law,heading,passage FROM chunks WHERE id=?',(int(d+1),)).fetchone()
        for tok in ''.join(c if unicodedata.category(c)[0] in 'LMN' else ' ' for c in ' '.join(row)).split():
            for j,s in coords('t:'+tok):V[d,j]+=s
    V/=np.linalg.norm(V,axis=1,keepdims=True)
    assert np.isfinite(V).all()
    print("READY projection",len(V),'documents',len(direct),'terms',len(short),'tail documents',flush=True)
    return V
if __name__=='__main__':
    v=build()
    if sys.argv[1:]==['--write']:
        def encode(batch):
            return [np.round(v[int(x['_id'][1:])-1].astype(float),7).tolist() for x in batch]
        run('ri1',encode,96)
    else:np.save(root/'var/projection.npy',v)
