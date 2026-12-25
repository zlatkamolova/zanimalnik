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
    page.on("requestfailed", lambda req: errors.append(req.url))
    page.on("request", lambda req: errors.append(req.url) if req.url.startswith("http") and not req.url.startswith(url) else None)
    # Simulate the native print dialog and inspect only the worksheet it receives.
    page.add_init_script("""window.print = () => {
        window.dispatchEvent(new Event('beforeprint'));
        window.sheet = document.querySelector('#worksheet').innerHTML;
        window.dispatchEvent(new Event('afterprint'));
    };""")
    page.goto(url)
    page.evaluate("document.fonts.ready")
    assert page.evaluate("document.fonts.check('700 18px Nunito', 'Градчето')")
    assert page.evaluate("document.querySelector('.town').naturalWidth > 0")
    assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")

    def press(selector, index=0):
        target = page.locator(selector).nth(index)
        target.tap() if mobile else target.click()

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
    press("#printCat")
    assert "Къде се скри Мърчо?" in page.evaluate("window.sheet")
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
                                ("store", "magazin", [0, 1, 2, 0, 1])):
        press(f"[data-id={game}]")
        page.wait_for_url(url + slug + "/")
        page.reload()
        press("#print")
        sheet = page.evaluate("window.sheet")
        assert sheet.count("<section>") == 5
        for correct in answers:
            press(".pick", (correct + 1) % 3)
            expect(page.locator(".tried")).to_have_count(1)
            press(".pick", correct)
            expect(page.locator(".good")).to_have_count(1)
            press(".go")
        expect(page.locator(".end")).to_be_visible()
        press("#print")
        assert sheet == page.evaluate("window.sheet")
        press(".go")
        expect(page.locator("#round")).to_have_text("1 от 5")
        press("#back")
        page.wait_for_url(url)

    press("[data-id=art]")
    page.wait_for_url(url + "atelie/")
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
        press("#print")
        assert "<svg" in page.evaluate("window.sheet")
        press(".tool", 2)
        assert canvas.evaluate("el => el.toDataURL()") in page.evaluate("window.sheet")
        press(".go")
    assert page.locator("canvas").evaluate("el => el.toDataURL()") == painted
    press("#back")
    page.wait_for_url(url)
    assert not errors, errors
    page.close()
    print(f"Passed {width} x {height}", flush=True)


if __name__ == "__main__":
    handler = partial(SimpleHTTPRequestHandler, directory=Path(__file__).parent / "www")
    with ThreadingHTTPServer(("127.0.0.1", 0), handler) as server, sync_playwright() as pw:
        Thread(target=server.serve_forever, daemon=True).start()
        url = f"http://127.0.0.1:{server.server_port}/"
        browser = pw.chromium.launch(executable_path=which("google-chrome") or which("chromium"))
        for size in [(1280, 800), (390, 844), (320, 580), (844, 390)]:
            exercise(browser, url, *size)
        browser.close()
        server.shutdown()
