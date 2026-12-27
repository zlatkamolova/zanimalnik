"""Smoke-test the exact static directory uploaded to the subdomain."""
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from threading import Thread
from pathlib import Path
from shutil import which
from playwright.sync_api import expect, sync_playwright


def exercise(browser, url, width, height):
    mobile = width < 500 or height < 500
    page = browser.new_page(viewport={"width": width, "height": height},
                            is_mobile=mobile, has_touch=mobile, accept_downloads=True)
    page.set_default_timeout(5000)
    errors = []
    page.on("pageerror", lambda exc: errors.append(str(exc)))
    page.on("requestfailed", lambda req: errors.append((req.url, req.failure)))
    page.on("request", lambda req: errors.append(req.url) if req.url.startswith("http") and not req.url.startswith(url) else None)
    page.add_init_script("window.print = () => { window.printCalled = true; }")
    def check_marcho():
        # A fast transition can cancel a late SVG request. Verify the actual file
        # and wait for every visible illustration before leaving this scene.
        page.evaluate("""async () => {
            const cat = new Image();
            cat.src = document.querySelector('link[rel="icon"]').href;
            await Promise.all([cat, ...document.images].map(img => img.decode()));
        }""")

    page.goto(url)
    check_marcho()
    page.evaluate("document.fonts.ready")
    assert page.evaluate("document.fonts.check('700 18px Nunito', 'Градчето')")
    assert page.evaluate("document.querySelector('.town').naturalWidth > 0")
    assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")

    def press(selector, index=0):
        target = page.locator(selector).nth(index)
        target.tap() if mobile else target.click()

    def worksheet(selector, count=1):
        press(selector)
        expect(page.locator(".sheet")).to_have_count(count)
        expect(page.locator("#worksheet")).to_be_visible()
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")
        check_marcho()
        result = page.locator("#worksheet").inner_html()
        press("#paperNav button", 1)
        assert page.evaluate("window.printCalled")
        press("#paperNav button")
        expect(page.locator("#worksheet")).not_to_be_visible()
        return result

    # Stroke the cat without a click and check that a synthetic click doesn't override it.
    box = page.locator("#cat").bounding_box()
    x, y = box["x"] + box["width"] / 2, box["y"] + box["height"] / 2
    if mobile:
        session = page.context.new_cdp_session(page)
        for action, dx in [("touchStart", -10), ("touchMove", 12), ("touchEnd", 0)]:
            session.send("Input.dispatchTouchEvent", {
                "type": action, "touchPoints": [] if not dx else [{"x": x + dx, "y": y}]
            })
        session.detach()
    else:
        page.mouse.move(x - 10, y)
        page.mouse.down()
        page.mouse.move(x + 12, y, steps=4)
        page.mouse.up()
    expect(page.locator("#meow")).to_contain_text("чесането")
    assert page.locator("#cat.purring").count()
    for _ in range(3):
        press("#cat")
    expect(page.locator("#meow")).to_contain_text("домашни")
    press("#hideSeek")
    assert "Къде се скри Мърчо?" in worksheet("#printCat")
    seen = set()
    for n in range(1, 4):
        page.get_by_text(f"Криеница · {n} от 3", exact=True).wait_for()
        seen.add(page.locator(".peeking").get_attribute("data-id"))
        press(".house:not(.peeking)")
        assert page.url == url
        previous = page.inner_text("#meow")
        press("#hint")
        expect(page.locator("#meow")).not_to_have_text(previous)
        press(".peeking")
        expect(page.locator(".found")).to_have_count(1)
    page.locator("#cat").wait_for()
    assert len(seen) == 3 and "Три от три" in page.inner_text("#meow")
    press("#hideSeek")
    press(".peeking")
    press("#hideSeek")
    expect(page.locator("#cat")).to_be_visible()
    assert page.locator(".peeking").count() == 0
    if not mobile:
        page.locator("#hideSeek").press("Enter")
        page.keyboard.press("Escape")
        expect(page.locator("#cat")).to_be_visible()

    for game, slug, answers in (("school", "akademia", [1, 2, 0, 2, 1]),
                                ("case", "detektivi", [2, 1, 2, 0, 1]),
                                ("store", "magazin", None)):
        press(f"[data-id={game}]")
        page.wait_for_url(url + slug + ("/?igra=*" if game == "store" else "/"))
        check_marcho()
        variant = page.url
        page.reload()
        check_marcho()
        assert page.url == variant
        if game == "store":
            # test_market.js checks the maths for every variant.
            answers = page.evaluate("shop.tasks.map(task => task[3])")
            balances = page.evaluate("shop.balance.map(Market.coins)")
        sheet = worksheet("#print")
        assert sheet.count("<section>") == 5
        for step, correct in enumerate(answers):
            if game == "store":
                expect(page.locator(".tracker strong")).to_have_text(balances[step])
            elif game == "case":
                expect(page.locator(".tracker li")).to_have_count(step)
            press(".pick", (correct + 1) % 3)
            expect(page.locator(".tried")).to_have_count(1)
            press(".pick", correct)
            expect(page.locator(".good")).to_have_count(1)
            press(".go")
        expect(page.locator("#round")).to_have_text("Финал")
        if game == "school":
            expect(page.locator(".slots")).to_have_text("ЗВЪНИ")
            press(".keys button", 0)
            assert page.locator(".lit").count() == 0
            for index in (1, 4, 3, 0, 2):
                press(".keys button", index)
        else:
            right = 2 if game == "case" else page.evaluate("shop.finale[3]")
            press(".pick", (right + 1) % 3)
            expect(page.locator(".tried")).to_have_count(1)
            press(".pick", right)
        expect(page.locator(".end")).to_be_visible()
        assert sheet == worksheet("#print")
        press(".repeat" if game == "store" else ".go")
        expect(page.locator("#round")).to_have_text("1 от 5")
        if game == "store":
            assert page.url == variant
            press("#change")
            press('input[value="10"]')
            press(".stall", 1)
            page.wait_for_url(url + "magazin/?igra=drakon-10-*")
            check_marcho()
            expect(page.locator("article h1")).to_have_text("Пекарна за дракони")
            expect(page.locator("#cap")).to_have_text("До 10")
            start = page.evaluate("shop.balance.slice(0, 2)")
            first = worksheet("#print")
            previous = page.url
            press("#again")
            page.wait_for_url(lambda new: new != previous)
            check_marcho()
            assert page.url.startswith(url + "magazin/?igra=drakon-10-")
            assert page.evaluate("shop.balance.slice(0, 2)") != start
            assert worksheet("#print") != first
            previous = page.url
            press("#change")
            press("#surprise")
            page.wait_for_url(lambda new: new != previous)
            check_marcho()
            assert page.evaluate("shop.stall.slug !== 'drakon' && shop.limit === 10")
        press("#back")
        page.wait_for_url(url)
        check_marcho()

    press("[data-id=art]")
    page.wait_for_url(url + "atelie/")
    check_marcho()
    for n in range(1, 6):
        press(".color", n)
        canvas = page.locator("canvas")
        canvas.scroll_into_view_if_needed()
        before = canvas.evaluate("el => el.toDataURL()")
        press("canvas")
        assert canvas.evaluate("el => el.toDataURL()") != before
        press(".tool")
        assert canvas.evaluate("el => el.toDataURL()") == before
        press("canvas")
        if n == 1:
            painted = canvas.evaluate("el => el.toDataURL()")
        with page.expect_download() as downloaded:
            press(".tool", 1)
        assert downloaded.value.suggested_filename == f"gradcheto-{n}.png"
        assert downloaded.value.path().read_bytes().startswith(b"\x89PNG")
        if n == 1:
            assert worksheet("#print", 5).count("<svg") == 5
            assert "<svg" in worksheet(".tool:nth-child(4)")
            assert painted in worksheet(".tool:nth-child(3)")
        press(".go")
    expect(page.locator(".cover")).to_have_count(5)
    assert painted in worksheet(".go", 5)
    press(".cover")
    assert page.locator("canvas").evaluate("el => el.toDataURL()") == painted
    press("#back")
    page.wait_for_url(url)
    check_marcho()
    assert not errors, errors
    page.close()
    print(f"Passed {width} x {height}", flush=True)


def exercise_stories(browser, url):
    """Solve each new adventure and switch stories halfway through a game."""
    page = browser.new_page(viewport={"width": 360, "height": 780}, is_mobile=True, has_touch=True)
    page.set_default_timeout(5000)
    errors = []
    page.on("pageerror", lambda exc: errors.append(str(exc)))

    def choose(key):
        page.locator(f'#stories [data-id="{key}"]').tap()
        expect(page.locator('#stories [aria-pressed=true]')).to_have_attribute("data-id", key)
        assert page.url.endswith("?igra=" + key)
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")

    for house, key, answers, final in [
        ("akademia", "chin", [0, 2, 1, 0, 1], "ПОЛЕТ"),
        ("akademia", "prane", [1, 0, 2, 0, 2], "ЧОРАП"),
        ("detektivi", "zvan", [1, 0, 2, 1, 0], 2),
        ("detektivi", "kolet", [0, 2, 1, 0, 2], 1),
    ]:
        page.goto(f"{url}{house}/?igra={key}#pechat")
        expect(page.locator(".sheet h1")).to_have_text(page.inner_text("article h1"))
        expect(page.locator(".sheet section")).to_have_count(5)
        page.locator("#paperNav button").first.tap()
        assert page.url.endswith("?igra=" + key)
        picks = page.locator(".pick")
        for i, correct in enumerate(answers):
            expect(page.locator("#round")).to_have_text(f"{i+1} от 5")
            picks.nth(correct).tap()
            expect(page.locator(".good")).to_have_count(1)
            if i == 2:
                tracker = page.inner_text(".tracker")
                choose("torta" if house == "detektivi" else "zvanets")
                expect(page.locator("#round")).to_have_text("1 от 5")
                choose(key)
                assert page.inner_text(".tracker") == tracker
            page.locator(".go").tap()
        if house == "akademia":
            expect(page.locator(".slots")).to_have_text(final)
            for letter in final:
                page.locator(".keys").get_by_text(letter, exact=True).tap()
        else:
            expect(page.locator(".tracker li")).to_have_count(5)
            picks.nth(final).tap()
        expect(page.locator(".end")).to_be_visible()
        page.locator(".next-story").tap()
        assert not page.url.endswith("?igra=" + key)

    page.goto(url + "atelie/")
    painted = {}
    paths = set()
    for key in ["kosmos", "more"]:
        choose(key)
        page.locator("#print").tap()
        sheets = page.locator(".sheet")
        expect(sheets).to_have_count(5)
        expect(sheets.first.locator(".brand")).to_contain_text(page.inner_text("article h1"))
        paths.update(page.locator(".drawing path").evaluate_all("ps => ps.map(p => p.getAttribute('d'))"))
        page.locator("#paperNav button").first.tap()
        canvas = page.locator("canvas")
        canvas.tap()
        painted[key] = canvas.evaluate("el => el.toDataURL()")
        page.locator(".go").tap()
    assert len(paths) == 10
    for key in painted:
        choose(key)
        expect(page.locator("#round")).to_have_text("2 от 5")
        for _ in range(4):
            page.locator(".go").tap()
        expect(page.locator(".cover")).to_have_count(5)
        assert page.locator(".cover img").first.get_attribute("src") == painted[key]
        page.locator(".go").tap()
        expect(page.locator(".sheet")).to_have_count(5)
        assert page.locator(".drawing img").first.get_attribute("src") == painted[key]
        page.locator("#paperNav button").first.tap()
    assert not errors, errors
    page.close()
    print("Passed six new stories", flush=True)


if __name__ == "__main__":
    handler = partial(SimpleHTTPRequestHandler, directory=Path(__file__).parent / "www")
    with ThreadingHTTPServer(("127.0.0.1", 0), handler) as server, sync_playwright() as pw:
        Thread(target=server.serve_forever, daemon=True).start()
        url = f"http://127.0.0.1:{server.server_port}/"
        browser = pw.chromium.launch(executable_path=which("google-chrome") or which("chromium"))
        exercise_stories(browser, url)
        for size in [(1280, 800), (390, 844), (320, 580), (844, 390)]:
            exercise(browser, url, *size)
        browser.close()
        server.shutdown()
