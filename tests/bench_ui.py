"""Exercises the public 0.4 report on desktop and narrow screens."""
from playwright.sync_api import sync_playwright
import os
from pathlib import Path
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.getenv('CHROME_PATH'))
    for w in (375,900,1440):
        page=browser.new_page(viewport={'width':w,'height':840},offline=True)
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.goto(Path('public/benchmark.html').resolve().as_uri())
        page.wait_for_selector('#count:not(:empty)',timeout=5000)
        assert page.locator('#questions details').count()==100
        page.select_option('#language','ne')
        assert page.locator('#questions details:visible').count()==50
        page.click('#clear')
        page.select_option('#result','miss')
        assert page.locator('#questions details:visible').count()==30
        page.locator('[data-case="87"] summary').click()
        assert page.locator('[data-case="87"] .output').count()==2
        page.click('#clear')
        page.fill('#query','Canadian Charter')
        assert page.locator('#questions details:visible').count()==1
        page.click('#clear')
        page.click('#expand')
        assert page.locator('#questions details[open]').count()==100
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
        assert not errors,errors
        page.close()
    print('Report controls, 100 cases, 50/50 split, search and responsive layout passed')
    browser.close()
