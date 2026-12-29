"""Compile a read-only field-weighted inverted index from the exact FTS5 tokenizer."""
import json, math, os, sqlite3, tempfile
from itertools import groupby
from pathlib import Path

var = Path(__file__).resolve().parents[1] / 'var'
src = sqlite3.connect(f"file:{var}/corpus.sqlite?mode=ro",uri=True)
rev,n = src.execute('SELECT rev,passages FROM meta').fetchone()
src.execute('CREATE VIRTUAL TABLE temp.v USING fts5vocab(main,terms,instance)')
docs = {i:(cat,0.45+0.55*length/490) for i,cat,length in src.execute(
    'SELECT c.id,u.category,length(c.passage) FROM chunks c JOIN units u USING(uid)')}
with tempfile.TemporaryDirectory(dir=var) as tmp:
    file = Path(tmp) / 'retrieval.sqlite'
    out = sqlite3.connect(file)
    out.executescript('''PRAGMA journal_mode=OFF;
        CREATE TABLE meta(rev TEXT,version INT,passages INT);
        CREATE TABLE terms(term TEXT PRIMARY KEY,idf REAL,postings TEXT) WITHOUT ROWID;''')
    out.execute('INSERT INTO meta VALUES (?,1,?)',(rev,n))
    out.execute('CREATE TABLE bounds(law TEXT, category TEXT, lo INTEGER, hi INTEGER)')
    out.executemany('INSERT INTO bounds VALUES (?,?,?,?)',src.execute('SELECT u.law,u.category,min(c.id),max(c.id) FROM units u JOIN chunks c USING(uid) GROUP BY u.law,u.category'))
    total = 0
    # The instance vocabulary scans in term order then document order.
    for token, matches in groupby(src.execute('SELECT term,doc,col FROM temp.v'),lambda x:x[0]):
        if len(token)<2 or len(token)>80:continue
        posting = {}
        df = 0
        for doc, hits in groupby(matches,lambda x:x[1]):
            cat,norm = docs[doc]
            cols = [col for _,_,col in hits]
            tf = cols.count('passage')
            weight = int(100*(tf*2.2/(tf+1.2*norm)+3.3*('heading' in cols)+1.65*('law' in cols)))
            posting.setdefault(cat,[]).append((weight,doc))
            df += 1
        for cat, items in posting.items():
            items.sort(key=lambda pair:-pair[0])
            posting[cat]=items[:400]
        out.execute('INSERT INTO terms VALUES(?,?,?)',(token,round(math.log((n+1)/(df+.5)),3),json.dumps(posting,separators=(',',':'))))
        total+=1
    out.commit()
    assert out.execute('pragma integrity_check').fetchone()==('ok',)
    out.close()
    os.replace(file,var/'retrieval.sqlite')
    print('Indexed',n,'passages and',total,'terms')
