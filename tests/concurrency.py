"""Exercise independent PHP workers sharing one temporary SQLite quota counter."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import sqlite3
import subprocess
import tempfile
import time

php = """
require 'src/init.php';
$db = new PDO('sqlite:'.$argv[1]);
$db->exec('PRAGMA busy_timeout=5000');
try { charge($db,'ci',10,3600); echo 'admitted'; }
catch (Throttled $e) { echo 'limited'; }
"""

if time.time() % 3600 > 3585:
    time.sleep(16)
with tempfile.TemporaryDirectory() as d:
    path = Path(d) / 'counter.db'
    db = sqlite3.connect(path)
    db.execute('CREATE TABLE quota(bucket TEXT PRIMARY KEY, expires INTEGER, hits INTEGER)')
    db.commit()
    def worker(i):
        return subprocess.check_output(['php', '-r', php, str(path)], text=True)
    with ThreadPoolExecutor(max_workers=8) as pool:
        results = list(pool.map(worker, range(48)))
    assert results.count('admitted') == 10 and results.count('limited') == 38
    assert db.execute('SELECT sum(hits) FROM quota').fetchone()[0] == 48
    db.close()
print('8 concurrent workers, 48 attempts, 10 admitted, 38 throttled')
