"""Run the deployed code at the production origin with all network traffic intercepted."""
from pathlib import Path
from shutil import which
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright
from counter import configure

root = Path(__file__).parent / 'www'
site = 'https://grad.zanimalnik.com/'
endpoint = 'https://grad.goatcounter.com/count'
source = (root / 'stats.js').read_text()
assert configure(source, 'off') == source
assert endpoint in configure(source, '')
assert 'https://town-test.goatcounter.com/count' in configure(source, 'town-test')
try:
    configure(source, 'other.example/path')
    raise AssertionError('Invalid counter accepted')
except ValueError:
    pass
errors = []


def local(route):
    url = route.request.url
    if not url.startswith(site):
        errors.append(url)
        return route.abort()
    path = root / urlsplit(url).path.lstrip('/')
    if path.is_dir():
        path /= 'index.html'
    if path.name == 'stats.js':
        script = configure(path.read_text(), '')
        return route.fulfill(body=script, content_type='application/javascript')
    route.fulfill(path=path)


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=which('google-chrome') or which('chromium'))
    page = browser.new_page(viewport={'width': 360, 'height': 780})
    page.set_default_timeout(4000)
    page.route('**/*', local)
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.add_init_script("""window.print = () => {};
        window.hits = [];
        window.fetch = (url, options) => {
            window.hits.push([url,options]);
            return Promise.reject(Error("counter blocked"));
        };""")

    def hits():
        paths = []
        for url, options in page.evaluate("hits"):
            assert url.startswith(endpoint + '?')
            assert options['referrerPolicy'] == 'no-referrer' and options['credentials'] == 'omit'
            assert 'body' not in options
            args = parse_qs(urlsplit(url).query)
            assert set(args) <= {'p', 't', 'e', 'ns', 'b'} and args['ns'] == ['true']
            assert 'secret' not in str(args) and 'data:image' not in str(args)
            key = args['p'][0]
            assert ('e' in args) == (not key.startswith('/'))
            paths.append(key)
        return paths

    page.goto(site + '?private=secret')
    page.click('#cat')
    page.click('#hideSeek')
    for _ in range(3):
        page.click('.peeking:not(.found)')
        page.locator('.found').wait_for(state='detached')
    assert hits() == ['/', 'marcho/pet', 'start/krienitsa', 'finish/krienitsa']
    page.goto(site + 'atelie/?igra=kosmos&private=secret')
    page.click('canvas')
    for _ in range(5):
        page.click('.go')
    page.locator('.cover').last.click()
    page.click('.go')
    page.click('.go')
    page.wait_for_selector('#paperNav')
    assert hits() == ['/atelie/', 'start/atelie/kosmos', 'finish/atelie/kosmos']
    page.locator('#paperNav button').last.click()
    assert hits()[-1] == 'print/atelie/kosmos'
    page.locator('#paperNav button').first.click()
    page.click('.parents summary')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    page.goto(site + 'akademia/?igra=secret')
    page.click('[data-id=chin]')
    page.click('[data-id=zvanets]')
    assert hits() == ['/akademia/', 'start/akademia/zvanets', 'start/akademia/chin']
    page.click('#print')
    page.locator('#paperNav button').last.click()
    assert hits()[-1] == 'print/akademia/zvanets'
    page.goto(site + 'magazin/?igra=drakon-10-1&private=secret')
    for index in page.evaluate('shop.tasks.map(task => task[3])'):
        page.locator('.pick').nth(index).click()
        page.click('.go')
    page.locator('.pick').nth(page.evaluate('shop.finale[3]')).click()
    page.click('.repeat')
    assert hits() == ['/magazin/', 'start/magazin/drakon', 'finish/magazin/drakon', 'start/magazin/drakon']
    page.add_init_script("Object.defineProperty(navigator, 'globalPrivacyControl', {value: true})")
    page.goto(site)
    page.click('#cat')
    assert not hits()
    assert not errors, errors
    browser.close()
    print('Passed private page and event counts, opt-out and blocked counter')
