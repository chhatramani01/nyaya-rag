"""Run with Python Playwright after the corpus and PHP runtime are available."""
import os
import socket
import subprocess
import time
from playwright.sync_api import sync_playwright
with socket.socket() as sock:
    sock.bind(('127.0.0.1',0))
    port=sock.getsockname()[1]
env=dict(os.environ, APP_SECRET=os.urandom(32).hex(),API_TOKEN='',PROVIDERS='',VECTOR_MODE='off',PER_IP_MINUTE='50',GLOBAL_MINUTE='500')
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public'],env=env,stderr=subprocess.DEVNULL)
try:
    time.sleep(.3)
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.getenv('CHROME_PATH'))
        for width,lang in [(1280,'ne'),(390,'en'),(360,'ne')]:
            page=browser.new_page(viewport={'width':width,'height':840})
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            page.set_default_timeout(6000)
            page.goto(f'http://127.0.0.1:{port}/')
            page.wait_for_selector('#stats:not(:empty)')
            page.evaluate('document.fonts.ready')
            assert page.evaluate("document.fonts.check('15px Inter') && document.fonts.check('15px Nepali')")
            if lang=='en':
                page.click('#lang')
            for i,target in enumerate(['शिक्षा सम्बन्धी हक','प्रसूति बिदा','पर्यटक भिसा']):
                page.locator('.card').nth(i).click()
                page.click('#submit')
                page.wait_for_selector('#results .panel')
                result=page.locator('#results .panel').first
                assert target in result.inner_text(),result.inner_text()[:100]
                result.locator('button').click()
                page.wait_for_selector('article')
                page.click('#close')
                page.click('#home')
            page.click('#browse')
            page.fill('#filter','श्रम ऐन')
            page.click('#laws button')
            page.click('#detail button')
            page.wait_for_selector('article')
            assert not errors,errors
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            print('Browser passed',width,lang)
            page.close()
        browser.close()
finally:
    server.terminate()
    server.wait()
