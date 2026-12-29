"""Create a cPanel archive from a clean Git checkout and its compiled corpus."""
import argparse
import hashlib
from pathlib import Path
import re
import sqlite3
import subprocess
import zipfile

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument("output", type=Path)
dest = parser.parse_args().output.resolve()
if dest.exists() or dest.suffix.lower() != '.zip':
    raise SystemExit("Choose a new ZIP file")
if subprocess.check_output(['git','status','--porcelain'], cwd=root):
    raise SystemExit("Commit or remove working tree changes before releasing")
tracked = subprocess.check_output(['git','ls-files','-z'], cwd=root).decode().strip('\0').split('\0')
files = []
for f in tracked:
    if f.startswith('var/') and f != 'var/.keep':
        raise SystemExit('Refusing to ship application state')
    if f != '.env.example' and re.search(r'(^|/)\.env|\.(key|pem|sqlite|db|log|jsonl|zip|bak)$', f):
        raise SystemExit('Review protected files')
    p = root / f
    if not p.is_file() or p.is_symlink() or root not in p.resolve().parents:
        raise SystemExit('Expected regular files inside the checkout')
    if p.suffix not in ('.woff2','.png') and re.search(
        rb'(^|\n)(APP_SECRET|GEMINI_API_KEY|PINECONE_API_KEY|GROQ_API_KEY|OPENROUTER_API_KEY|DB_PASSWORD)=\S'
        rb'|\b(AIza|gsk_|pcsk_|sk-or-v1-|github_pat_)[A-Za-z0-9_-]{20,}|-----BEGIN (?:RSA )?PRIVATE KEY-----',
        p.read_bytes()):
        raise SystemExit(f'Check secret-like data in {f}')
    files.append(f)

db = sqlite3.connect(f"file:{root}/var/corpus.sqlite?mode=ro",uri=True)
if db.execute('PRAGMA integrity_check').fetchone() != ('ok',):
    raise SystemExit('Failed corpus integrity check')
if db.execute("SELECT rev,units,docs,passages FROM meta").fetchone() != (
    '2149d57ac280cdac87393b51a77f1c3d4ad263ee',33455,696,41217):
    raise SystemExit('Wrong snapshot')
if db.execute('SELECT COUNT(*) FROM chunks').fetchone()[0] != 41217:
    raise SystemExit('Incomplete index')
db.close()
files.append('var/corpus.sqlite')
with sqlite3.connect(f"file:{root}/var/retrieval.sqlite?mode=ro",uri=True) as fast:
    if fast.execute('PRAGMA integrity_check').fetchone()!=('ok',) or fast.execute('SELECT version,passages FROM meta').fetchone()!=(1,41217):
        raise SystemExit('Missing or damaged retrieval index')
files.append('var/retrieval.sqlite')
with zipfile.ZipFile(dest, 'x', zipfile.ZIP_DEFLATED, compresslevel=6) as z:
    for f in files:
        z.write(root / f, 'nyaya-rag/' + f)
with zipfile.ZipFile(dest) as z:
    if z.testzip() is not None or len(z.infolist()) != len(files):
        raise SystemExit('Archive verification failed')
print(len(files), 'files,', dest.stat().st_size, 'bytes')
with dest.open('rb') as src:
    print(hashlib.file_digest(src, 'sha256').hexdigest(), dest.name)
