"""Browser coverage for saved provisions, share links, report and privacy."""
import os,socket,subprocess,time
from playwright.sync_api import sync_playwright
with socket.socket() as sock:
    sock.bind(('127.0.0.1',0))
    port=sock.getsockname()[1]
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public'],
    env=dict(os.environ,APP_SECRET=os.urandom(32).hex(),API_TOKEN='',PROVIDERS='',VECTOR_MODE='off'),
    stderr=subprocess.DEVNULL)
try:
    time.sleep(.4)
    with sync_playwright() as p:
        base=f'http://127.0.0.1:{port}/'
        browser=p.chromium.launch(executable_path=os.getenv('CHROME_PATH'))
        for width in (360,820,1400):
            page=browser.new_page(viewport={'width':width,'height':900})
            page.set_default_timeout(5000)
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            page.goto(base+'#unit=constitution-000%3Asection-31')
            page.wait_for_selector('.saveStrip')
            page.locator('.saveStrip button').first.click()
            page.click('#close')
            page.click('#saved')
            assert page.locator('#savedList button').count()==1
            page.click('#savedList button')
            page.locator('.saveStrip button').first.click()
            page.click('#close')
            assert page.locator('#savedList button').count()==0
            page.click('#home')
            page.keyboard.press('/')
            assert page.evaluate("document.activeElement.id==='question'")
            page.click('#shortcuts button')
            page.wait_for_selector('dialog .row')
            page.click('#close')
            page.click('#lang')
            assert page.evaluate('document.body.scrollWidth<=innerWidth')
            page.goto(base+'privacy.html')
            assert page.evaluate('document.body.scrollWidth<=innerWidth')
            page.goto(base+'evaluation.html')
            page.wait_for_selector('details')
            assert page.locator('main > details').count()>=12
            page.locator('details:not([open]) summary').first.click()
            page.locator('details').evaluate_all('(items)=>items.forEach(el=>el.open=true)')
            assert page.locator('main>details').count()==16
            assert page.locator('blockquote').count()>=20
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),width
            assert not errors,errors
            page.close()
        page=browser.new_page()
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.set_default_timeout(5000)
        page.add_init_script("Object.defineProperty(window,'localStorage',{get(){throw new Error('Blocked')}})")
        page.goto(base)
        page.wait_for_selector('#stats:not(:empty)')
        page.click('#lang')
        assert page.locator('html').get_attribute('lang')=='en'
        page.goto(base+'desk.html')
        page.wait_for_selector('form')
        assert not errors,errors
        page.close()
        browser.close()
        print('Bookmarks, citation navigation and evidence report passed at all 3 widths')
finally:
    server.terminate();server.wait()
