"""Integration tests. Run against an isolated MySQL database with database.sql imported."""
import os, time, json, urllib.request, urllib.error, http.cookiejar, subprocess, secrets, socket
from pathlib import Path
assert os.environ['DB_NAME'].endswith('_test')
with socket.socket() as s:
    s.bind(('127.0.0.1',0))
    port=s.getsockname()[1]
base=f'http://127.0.0.1:{port}/'
env=dict(os.environ,AI_TIMEOUT_SECONDS='44',COOKIE_SECURE='0',APP_SECRET=secrets.token_hex(32),INVITE_CODE='',API_TOKEN='',PROVIDERS='',VECTOR_MODE='off',PER_IP_MINUTE='50',GLOBAL_MINUTE='1000',FREE_MONTHLY='2',AUTH_LIMIT='100')
p=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public'],env=env)
time.sleep(.4)
class Client:
    def __init__(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.token=''
        self.email=secrets.token_hex(7)+'@example.com'
        self.pwd=secrets.token_hex(10)
        self.call('boot')
    def call(self,op,code=200,**data):
        req=urllib.request.Request(base+'desk-api.php',json.dumps({'op':op,**data}).encode(),
          {'Content-Type':'application/json','X-CSRF-Token':self.token})
        try: r=self.opener.open(req,timeout=10)
        except urllib.error.HTTPError as e: r=e
        obj=json.load(r)
        assert r.status==code,(op,r.status,obj)
        if op=='boot':
            assert obj['timeout']==44
            self.token=obj['csrf']
        return obj
    def login(self,op):
        self.call(op,email=self.email,password=self.pwd)
        return self.call('boot')['user']

try:
    a,b=Client(),Client()
    a.call('list',401)
    saved=a.token;a.token='wrong';a.call('signup',403);a.token=saved
    user=a.login('signup');b.login('signup')
    a.call('logout');a.call('boot');a.call('login',401,email=a.email,password='incorrect-value')
    a.login('login')
    m=a.call('create',title='Test encrypted case')['id']
    other=b.call('create',title='B')['id']
    assert len(a.call('list')['matters'])==1
    for op in ['open','delete','save','chat','memory','clear','remove','edit','toggle']:
        b.call(op,404,matter=m)
    a.call('memory',matter=m,text='Education Act',remember=True)
    a.call('chat',matter=m,online=True,question='Article 31',code=409)
    res=a.call('chat',matter=m,question='Article 31')
    assert res['payload']['usedMemory'] and res['payload']['result']['sources'][0]['uid']=='constitution-000:section-31'
    a.call('save',422,matter=m,kind='task',title='Bad date',date='2027-02-29')
    ids=[]
    for kind in ['draft','note','task']:
        idx=a.call('save',matter=m,kind=kind,title='Case summary',text='कानून',date='2027-02-14')['id']
        ids.append(idx)
        b.call('remove',404,matter=other,entry=idx)
        if kind=='task':a.call('toggle',matter=m,entry=idx)
        else:a.call('edit',matter=m,entry=idx,title='New',text='बिदा')
    assert a.call('open',matter=m)['entries'][-1]['completed']==1
    a.call('clear',matter=m)
    snapshot=a.call('open',matter=m)
    assert len(snapshot['entries'])==3 and snapshot['memory']=='' and not snapshot['remember']
    a.call('remove',matter=m,entry=ids[0])
    assert len(a.call('open',matter=m)['entries'])==2
    a.call('upgrade')
    a.call('admin',403)
    a.call('plan',403,user=user['id'],until='2030-01-01')
    subprocess.run(['php','bin/admin.php',b.email],env=env,check=True)
    assert b.call('admin')['users'][0]['requested']
    b.call('plan',user=user['id'],until='2099-12-31')
    assert a.call('boot')['user']['pro']
    b.call('plan',user=user['id'],until='')
    assert not a.call('boot')['user']['pro']
    assert a.call('evaluation')['comparison']['candidates']==669
    a.call('delete',matter=m);a.call('open',404,matter=m)
    c=Client()
    c.login('signup')
    c.call('create',title='Temporary account')
    c.call('erase_account',401,password='invalid')
    c.call('erase_account',password=c.pwd)
    assert c.call('boot')['user'] is None
    c.call('login',401,email=c.email,password=c.pwd)
    b.call('erase_account',403,password=b.pwd)
    print('MySQL, authorization, CSRF, memory, chat, notes, dates, drafts, subscription and evaluation checks passed')
    if os.getenv('UI_TEST'):
        from playwright.sync_api import sync_playwright
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.getenv('CHROME_PATH'))
            page=browser.new_page(viewport={'width':1400,'height':880})
            errors=[]
            page.on('pageerror',lambda e: errors.append(str(e)))
            page.set_default_timeout(4500)
            page.goto(base+'desk.html')
            def click(label):
                page.get_by_role('button',name=label,exact=True).first.click()
            click('EN')
            page.wait_for_selector('html[lang=en]')
            page.fill('[type=email]',a.email);page.fill('[type=password]',a.pwd)
            click('Sign in')
            page.locator('.new').click()
            page.fill('dialog input','Employment · 2026')
            click('Create matter')
            page.wait_for_selector('.compose textarea')
            page.evaluate('document.fonts.ready')
            if os.getenv('UI_PREVIEW'):page.screenshot(path='/tmp/desk.png')
            page.locator('.tiles button').first.click();click('Send ↑')
            page.wait_for_selector('.reply .row')
            page.locator('.reply .row').first.click()
            page.wait_for_selector('dialog article');page.click('#dismiss')
            click('Draft studio')
            assert page.locator('.tiles button').count()==6
            for i in range(6):
                page.locator('.tiles button').nth(i).click()
                assert 'act-312' in page.input_value('#editor')
                if i<5:page.click('#dismiss')
            click('Check draft')
            assert 'placeholder' in page.inner_text('#boxBody')
            with page.expect_download() as file:
                click('Word RTF')
            assert Path(file.value.path()).read_bytes().startswith(b'{\\rtf1')
            with page.expect_download() as file:
                click('Download TXT')
            assert 'act-312' in Path(file.value.path()).read_text()
            click('Save');page.wait_for_selector('.panel article')
            click('Memory');page.fill('.work textarea','Public test');page.check('.work input');click('Save settings')
            page.wait_for_selector('.compose textarea')
            click('RAG evaluation');page.wait_for_selector('table')
            if Path('eval/v3/live-scores.json').exists():
                measured=json.loads(Path('eval/v3/live-scores.json').read_text())
                expected=measured['cases'][0]['expected']
                assert str(measured['documents'])+' temporary passages' in page.inner_text('.work')
                assert 'MRR@5 '+format(measured['mrr5'],'.3f') in page.inner_text('.work')
                page.get_by_text('Question and answer status').click()
                assert expected in page.inner_text('details[open]')
                assert page.get_by_text('Read target provision').count()==measured['questions']
                page.get_by_text('Read target provision').first.click()
                page.wait_for_selector('dialog article');page.click('#dismiss')
                page.get_by_text('Question and answer status').click()
            page.get_by_text('Evaluate this matter').click()
            page.fill('details input','act-312:section-45')
            click('Score')
            assert 'Hit@5 1' in page.locator('details').filter(has_text='Evaluate this matter').inner_text()
            page.set_viewport_size({'width':375,'height':820})
            assert page.evaluate("document.documentElement.scrollWidth<=innerWidth")
            click('☰');click('Research chat')
            page.wait_for_selector('.reply .row')
            assert not errors,errors
            if os.getenv('UI_PREVIEW'):page.screenshot(path='/tmp/deskMobile.png')
            browser.close()
            print('SaaS UI checks passed')
finally:
    p.terminate();p.wait()
