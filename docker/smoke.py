"""Smoke test on local Compose loopback. Uses public data only."""
import os,json,urllib.request,urllib.error
url='http://127.0.0.1:'+os.environ.get('NYAYA_PORT','8080')
def post(endpoint,data):
    req=urllib.request.Request(url+endpoint,json.dumps(data).encode(),{'Content-Type':'application/json'})
    with urllib.request.urlopen(req,timeout=6) as r:
        assert 'no-store' in r.headers['Cache-Control']
        return json.load(r)
with urllib.request.urlopen(url+'/',timeout=6) as response:
    assert "frame-ancestors 'none'" in response.headers['Content-Security-Policy']
for path in ['/.env','/src/init.php','/var/corpus.sqlite','/var/retrieval.sqlite','/database.sql','/.htaccess','/secrets/app_key']:
    try:urllib.request.urlopen(url+path,timeout=4)
    except urllib.error.HTTPError as e:assert e.code in [403,404]
    else:raise RuntimeError('private path reachable')
for _ in range(2):
    a=post('/api.php',dict(question='धारा ३१'))
    assert a['sources'][0]['uid']=='constitution-000:section-31'
assert a['cache']=='hit'
boot=post('/desk-api.php',dict(op='boot'))
assert boot['enabled'] and boot['invite']
print('HTTP, private paths, Redis hits and invite-only workspace passed')
