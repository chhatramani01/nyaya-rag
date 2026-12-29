"""Black-box PHP API checks. No third-party Python packages or credentials."""
import json, os, socket, subprocess, time, urllib.error, urllib.request
with socket.socket() as sock:
    sock.bind(("127.0.0.1",0))
    port=sock.getsockname()[1]
url=f"http://127.0.0.1:{port}/api.php"
def call(data=None,expected=200):
    try:
        res=urllib.request.urlopen(urllib.request.Request(url,None if data is None else json.dumps(data).encode(),{"Content-Type":"application/json"}),timeout=8)
    except urllib.error.HTTPError as exc:
        res=exc
    body=json.load(res)
    assert res.code==expected, (res.code, body)
    return body

env=dict(os.environ,AI_TIMEOUT_SECONDS='45',APP_SECRET=os.urandom(32).hex(),API_TOKEN='',PROVIDERS='',VECTOR_MODE='off',PER_IP_MINUTE='2',GLOBAL_MINUTE='500')
p=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public'],env=env,stderr=subprocess.DEVNULL)
try:
    time.sleep(.4)
    call(None,405)
    call({'question':'Article 31','online':True},401)
    assert call({'op':'info'})['timeout']==45
    assert call({'op':'info'})['snapshot']['docs']==696
    assert len(call({'op':'laws'})['laws'])==696
    assert len(call({'op':'contents','doc':'constitution-000'})['units'])==319
    call({'op':'unit','uid':"x' OR 1=1"},404)
    call({'question':[]},422)
    call({'question':'x'*601},422)
    call({'question':'x'*9000},413)
    call({'question':'test','category':'invalid'},422)
    r=call({'question':'Article 31'})
    uid=r['sources'][0]['uid']
    assert uid=='constitution-000:section-31'
    assert 'शिक्षा' in call({'op':'unit','uid':uid})['body']
    assert call({'question':'article 9999'})['status']=='no_sources'
    call({'question':'test'},429)
    print('HTTP contract checks passed')
finally:
    p.terminate()
    p.wait()
