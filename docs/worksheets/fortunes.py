from reportlab.pdfgen import canvas
from reportlab.lib.colors import HexColor as col
from reportlab.lib.pagesizes import A4
from reportlab.pdfbase import pdfmetrics as fm
from reportlab.pdfbase.ttfonts import TTFont
from pathlib import Path
import math
import json
import subprocess

root = Path(__file__).resolve().parents[2]
editions = {"fortunes": "tayni-zli-kovarni-zamisli", "office": "ofis-kasmetcheta"}
for key, f in [
    ("r", "Manrope-Regular"),
    ("b", "Manrope-SemiBold"),
    ("t", "CormorantGaramond-SemiBold"),
]:
    fm.registerFont(TTFont(key, str(root / "resources/fonts" / (f + ".ttf"))))
W, H = A4
L = 29
R = W - L
a = (R - L) / 3
top = H - 101
bottom = 49
h = (top - bottom) / 10
ink = "#1D3036"
red = "#8B3826"
gold = "#AD6333"
pale = "#F9F4EB"
gray = "#455963"


def text(x, y, s, font, size, color=ink, align="center"):
    c.setFillColor(col(color))
    c.setFont(font, size)
    getattr(
        c,
        dict(center="drawCentredString", left="drawString", right="drawRightString")[
            align
        ],
    )(x, y, s)


def line(x, y, x1, y1, color, weight=0.5, dash=[]):
    c.setLineWidth(weight)
    c.setStrokeColor(col(color))
    c.setDash(dash)
    c.line(x, y, x1, y1)
    c.setDash([])


def star(x, y, r):
    c.setFillColor(col(gold))
    path = c.beginPath()
    for i in range(8):
        q = i * math.pi / 4
        d = r * (0.31 if i % 2 else 1)
        (path.moveTo if i == 0 else path.lineTo)(
            x + math.cos(q) * d, y + math.sin(q) * d
        )
    path.close()
    c.drawPath(path, stroke=0, fill=1)


def block(cx, cy, s, font, size, width, maxlines, leading, color):
    while True:
        lines = []
        cur = ""
        for word in s.split():
            if fm.stringWidth((cur + " " + word).strip(), font, size) > width:
                lines.append(cur)
                cur = ""
            cur = (cur + " " + word).strip()
        lines.append(cur)
        if len(lines) <= maxlines:
            break
        size -= 0.15
    if size < 9.3:
        print("small", s, size)
    for i in range(1, len(lines)):
        while len(lines[i - 1].split()) > 1:
            u, v = lines[i - 1].rsplit(" ", 1)
            q = v + " " + lines[i]
            if fm.stringWidth(q, font, size) > width or len(q) > len(lines[i - 1]) + 1:
                break
            lines[i - 1] = u
            lines[i] = q
    for i, t in enumerate(lines):
        assert fm.stringWidth(t, font, size) <= width
        text(
            cx,
            cy + (len(lines) - 1 - 2 * i) * leading * size / 2 - size * 0.33,
            t,
            font,
            size,
            color,
        )


def eye(x, y):
    c.setLineWidth(0.9)
    c.setStrokeColor(col(gold))
    for sign in (-1, 1):
        c.bezier(x - 13, y, x - 5, y + sign * 9, x + 5, y + sign * 9, x + 13, y)
    c.setFillColor(col(gold))
    c.circle(x, y, 4, stroke=0, fill=1)
    c.setFillColor(col("#ffffff"))
    c.circle(x + 1.3, y + 1.4, 1.05, stroke=0, fill=1)
    for angle in [50, 70, 90, 110, 130]:
        q = math.radians(angle)
        line(
            x + 8 * math.cos(q),
            y + 8 * math.sin(q),
            x + 11 * math.cos(q),
            y + 11 * math.sin(q),
            gold,
            0.7,
        )


for edition, slug in editions.items():
    for lang in ["bg", "en"]:
        office = edition == "office"
        en = lang == "en"
        fortunes = json.loads(
            Path(__file__).with_name(f"{edition}.{lang}.json").read_text()
        )
        assert len(fortunes) == 20
        title = "Secret Plots & Wicked Schemes" if en else "Тайни зли коварни замисли"
        if office:
            title = "Office Fortunes" if en else "Офис късметчета"
        output = root / "public_html/worksheets" / lang
        pdf = output / (slug + ".pdf")
        c = canvas.Canvas(str(pdf), pagesize=A4, invariant=1)
        c.setTitle(title)
        c.setAuthor("Zanimalnik" if en else "Занималник")
        for page in range(2):
            text(
                L,
                H - 32,
                "Z A N I M A L N I K    /    D E T O U R S"
                if en
                else "З А Н И М А Л Н И К    /    К Р И В И Т Е   П Ъ Т Е К И",
                "b",
                8.4,
                gold,
                "left",
            )
            text(
                R,
                H - 32,
                (
                    (
                        ("TERMS APPLY" if en else "ВАЖИ ПРИ ИЗПЪЛНЕНИЕ НА УСЛОВИЯТА")
                        if office
                        else (
                            "FORTUNES WITH FINE PRINT"
                            if en
                            else "КЪСМЕТЧЕТА С ДРЕБЕН ШРИФТ"
                        )
                    )
                    + "     %d / 2"
                )
                % (page + 1),
                "b",
                8.3,
                gray,
                "right",
            )
            text(L, H - 61, title, "t", 29, ink, "left")
            eye(R - 17, H - 52)
            instructions = (
                [
                    "Pick a slip. Read just the fortune on the outside aloud. Unfold it and read the rest in silence.",
                    "Carry out your secret scheme straight away. Then show everyone the slip.",
                ]
                if en
                else [
                    "Изтегли едно. Прочети на глас само късмета отвън. Разгъни и прочети останалото наум.",
                    "Изпълни тайния замисъл веднага. После покажи листчето на останалите.",
                ]
            )
            if office:
                instructions = (
                    [
                        "Pick a slip and read your prediction aloud. Open it to find out how to make it come true.",
                        "Read the fine print to your colleagues. Your line manager’s approval is entirely optional.",
                    ]
                    if en
                    else [
                        "Изтегли късметче и прочети прогнозата на глас. Разгъни листчето, за да видиш как да я сбъднеш.",
                        "Прочети и дребния шрифт на колегите. Одобрението на прекия ръководител е по желание.",
                    ]
                )
            for i, st in enumerate(instructions):
                text(L, H - 77 - 13 * i, st, "r", 10.2, gray, "left")
            for i, (fortune, twist, task) in enumerate(
                fortunes[10 * page : 10 * page + 10]
            ):
                y = top - h * (i + 1)
                cy = y + h / 2
                c.setFillColor(col(pale))
                c.rect(L + 3, y + 3, a - 6, h - 6, stroke=0, fill=1)
                for dy in (-1, 1):
                    star(L + a / 2, cy + dy * 25, 3.8)
                    for dx in (-1, 1):
                        line(
                            L + a / 2 + dx * 7,
                            cy + dy * 25,
                            L + a / 2 + dx * 27,
                            cy + dy * 25,
                            gold,
                            0.42,
                        )
                block(L + a / 2, cy, fortune, "t", 14.6, a - 21, 3, 1.00, ink)
                block(L + 1.5 * a, cy, twist, "b", 10.6, a - 20, 4, 1.26, red)
                block(L + 2.5 * a, cy, task, "r", 10.1, a - 17, 5, 1.19, ink)
            for i in range(11):
                line(L, top - i * h, R, top - i * h, "#7D8D91", 0.57)
            for x in (L, R):
                line(x, top, x, bottom, "#7D8D91", 0.57)
            for x in (L + a, R - a):
                line(x, top, x, bottom, "#988777", 0.58, [2, 3])
            text(
                L,
                34,
                "Print single-sided. Cut along the solid lines. Fold the right panel over the middle one,"
                if en
                else "Печатай едностранно. Изрежи лентите по плътните линии. Сгъни дясната част върху средната,",
                "b",
                9,
                gray,
                "left",
            )
            text(
                L,
                22,
                "then tuck both behind the fortune. Shuffle the slips and put them in a bowl."
                if en
                else "после прибери двете заедно зад късмета. Разбъркай и сложи в купа.",
                "b",
                9,
                gray,
                "left",
            )
            text(R, 22, "zanimalnik.com", "b", 9, gold, "right")
            c.showPage()
        c.save()
        for page in [1, 2]:
            target = output / (slug if page == 1 else slug + "-2")
            subprocess.run(
                [
                    "pdftoppm",
                    "-png",
                    "-singlefile",
                    "-f",
                    str(page),
                    "-scale-to",
                    "1650",
                    str(pdf),
                    str(target),
                ],
                check=True,
            )
        subprocess.run(
            [
                "pdftoppm",
                "-png",
                "-singlefile",
                "-scale-to",
                "420",
                str(pdf),
                str(output / "thumb" / slug),
            ],
            check=True,
        )
