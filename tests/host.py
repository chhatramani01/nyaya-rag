"""Post-install HTTPS smoke test for an operator's own dedicated pilot host."""
import argparse
import json
import ssl
from urllib import error, request, parse

cli = argparse.ArgumentParser()
cli.add_argument('site')
cli.add_argument('--ca', help='Optional private CA for local testing')
args = cli.parse_args()
root = args.site.rstrip('/')
url = parse.urlsplit(root)
if url.scheme != 'https' or url.query or url.fragment or url.username is not None:
    raise ValueError('Expected a dedicated HTTPS site')
ctx = ssl.create_default_context(cafile=args.ca)

class LocalOnly(request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None

client = request.build_opener(LocalOnly(), request.HTTPSHandler(context=ctx))

def check(path, codes=(200,), obj=None):
    payload = json.dumps(obj).encode() if obj is not None else None
    req = request.Request(root + path, data=payload, headers={'Content-Type': 'application/json'})
    try:
        res = client.open(req, timeout=10)
    except error.HTTPError as exc:
        res = exc
    with res:
        assert res.status in codes, (path, res.status)
        if res.status != 200:
            return None
        assert res.headers.get('X-Content-Type-Options') == 'nosniff'
        assert "frame-ancestors 'none'" in res.headers.get('Content-Security-Policy', '')
        if obj:
            assert 'no-store' in res.headers.get('Cache-Control', '')
            return res.headers, json.loads(res.read())
        return res.headers, res.read()

for path in ('/.env', '/database.sql', '/src/init.php', '/var/corpus.sqlite', '/var/retrieval.sqlite', '/.htaccess', '/.git/config', '/eval/run.json', '/assets/'):
    check(path, (403, 404))
for path in ('/', '/desk.html','/privacy.html','/evaluation.html', '/assets/desk.js', '/assets/inter.woff2', '/assets/notosansdevanagari.woff2'):
    headers, body = check(path)
    assert body
    if path.endswith('.woff2'):
        assert body[:4] == b'wOF2'
_, result = check('/api.php', obj={'question':'धारा ३१'})
assert result['sources'][0]['uid'] == 'constitution-000:section-31'
headers, boot = check('/desk-api.php', obj={'op':'boot'})
cookie = headers.get('Set-Cookie', '').lower()
assert boot.get('csrf') and all(x in cookie for x in ('secure', 'httponly', 'samesite=lax'))
print('HTTPS host checks passed including research, secure session, headers and private paths')
