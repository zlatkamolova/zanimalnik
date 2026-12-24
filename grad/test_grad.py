"""Smoke-test the exact static directory uploaded to the subdomain."""
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from threading import Thread
from pathlib import Path
from shutil import which
from playwright.sync_api import sync_playwright


def exercise(browser, url, width, height):
    mobile = width < 500 or height < 500
    page = browser.new_page(viewport={"width": width, "height": height},
                            is_mobile=mobile, has_touch=mobile, accept_downloads=True)
    page.set_default_timeout(5000)
    errors = []
    page.on("pageerror", lambda exc: errors.append(str(exc)))
    page.on("requestfailed", lambda req: errors.append(req.url))
    page.on("request", lambda req: errors.append(req.url) if req.url.startswith("http") and not req.url.startswith(url) else None)
    page.goto(url)
    page.evaluate("document.fonts.ready")
    assert page.evaluate("document.fonts.check('700 18px Nunito', 'Градчето')")
    assert page.evaluate("document.querySelector('.town').naturalWidth > 0")
    assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")

    def press(selector, index=0):
        target = page.locator(selector).nth(index)
        target.tap() if mobile else target.click()

    for _ in range(3):
        press("#cat")
    assert "домашни" in page.inner_text("#meow")
    for game, answers in (("school", [1, 2, 0]), ("case", [2, 1, 0]), ("store", [0, 1, 2])):
        press(f"[data-id={game}]")
        for correct in answers:
            press(".pick", (correct + 1) % 3)
            assert page.locator(".tried").count() == 1
            press(".pick", correct)
            assert page.locator(".good").count() == 1
            press(".go")
        assert not page.locator("dialog").is_visible()

    press("[data-id=art]")
    for n in range(1, 4):
        press(".color", n)
        canvas = page.locator("canvas")
        canvas.scroll_into_view_if_needed()
        before = canvas.evaluate("el => el.toDataURL()")
        press("canvas")
        assert canvas.evaluate("el => el.toDataURL()") != before
        press(".tool")
        assert canvas.evaluate("el => el.toDataURL()") == before
        press("canvas")
        with page.expect_download() as downloaded:
            press(".tool", 1)
        assert downloaded.value.suggested_filename == f"gradcheto-{n}.png"
        assert downloaded.value.path().read_bytes().startswith(b"\x89PNG")
        press(".go")
    assert not page.locator("dialog").is_visible()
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
