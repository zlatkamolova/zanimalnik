"""Build the bilingual A4 sheets locally. Drawing coordinates are in points from the top left.
Each game has its own illustration and handwriting layout, with shared typography, footer and QR.
"""

from pathlib import Path
import json
import math
import shutil
import subprocess
import zipfile
import qrcode
from reportlab.pdfgen import canvas
from reportlab.lib.colors import HexColor
from reportlab.lib.pagesizes import A4
from reportlab.pdfbase import pdfmetrics as fm
from reportlab.pdfbase.ttfonts import TTFont

root = Path(__file__).resolve().parents[2]
fonts = root / "resources/fonts"
out = root / "var/worksheets"
public = root / "public_html/worksheets"
for a, b in [("r", "Manrope-Regular"), ("b", "Manrope-SemiBold"), ("t", "CormorantGaramond-SemiBold")]:
    fm.registerFont(TTFont(a, str(fonts / (b + ".ttf"))))
W, H = A4
L = 39
R = W - L
M = W / 2
ink = "#1D3036"
gray = "#455963"
hair = "#A1AEAE"
gold = "#AD6333"
white = "#FFFFFF"
sin, cos, pi = math.sin, math.cos, math.pi


def pen(k, w=1, f=None):
    c.setLineWidth(w)
    c.setStrokeColor(HexColor(k))
    c.setFillColor(HexColor(f or k))


def line(x, y, X, Y, k=None, w=0.85, dash=None):
    pen(k or accent, w)
    if dash:
        c.setDash(dash)
    c.line(x, H - y, X, H - Y)
    if dash:
        c.setDash()


def poly(pts, k=None, w=0.95, fill=None, close=True):
    pen(k or accent, w, fill)
    p = c.beginPath()
    p.moveTo(pts[0][0], H - pts[0][1])
    for x, y in pts[1:]:
        p.lineTo(x, H - y)
    if close:
        p.close()
    c.drawPath(p, stroke=w > 0, fill=fill != None)


def box(x, y, a, b, k=None, w=0.75, f=None, r=0):
    pen(k or accent, w, f)
    c.roundRect(x, H - y - b, a, b, r, stroke=w > 0, fill=f != None)


def oval(x, y, a, b, k=None, w=0.85, f=None):
    pen(k or accent, w, f)
    c.ellipse(x - a, H - y - b, x + a, H - y + b, stroke=w > 0, fill=f != None)


def circ(x, y, r, k=None, w=0.85, f=None):
    oval(x, y, r, r, k, w, f)


def dot(x, y, r=1, k=None):
    circ(x, y, r, k, 0, k or accent)


def curve(x, y, a, b, d, e, u, v, k=None, w=0.9):
    pen(k or accent, w)
    c.bezier(x, H - y, a, H - b, d, H - e, u, H - v)


def at(x, y, angle=0, scale=1):
    c.saveState()
    c.translate(x, H - y)
    c.rotate(angle)
    c.scale(scale, scale)
    c.translate(0, -H)


def done():
    c.restoreState()


def t(x, y, s, size=11, font="r", k=ink, align="l", sp=0, limit=None):
    width = fm.stringWidth(s, font, size) + sp * (len(s) - 1)
    if limit and width > limit:
        raise ValueError(f"Text too long by {width - limit:.1f} pt: {s}")
    if align == "c":
        x -= width / 2
    if align == "r":
        x -= width
    c.setFillColor(HexColor(k))
    o = c.beginText(x, H - y)
    o.setFont(font, size)
    o.setCharSpace(sp)
    o.textOut(s)
    o.setCharSpace(0)
    c.drawText(o)
    return width


def label(x, y, s, align="l", k=None, sz=8.6, sp=1.05):
    return t(x, y, s.upper(), sz, "b", k or accent, align, sp)


def tx(bg, en):
    return (bg, en)[english]


def star(x, y, r, k=None):
    poly(
        [
            (
                x + cos(i * pi / 4) * (r if i % 2 == 0 else 0.22 * r),
                y + sin(i * pi / 4) * (r if i % 2 == 0 else 0.22 * r),
            )
            for i in range(8)
        ],
        k,
        0,
        k or accent,
    )


def moon(x, y, r, k=None):
    a = [(x + r * cos(i * pi / 180), y + r * sin(i * pi / 180)) for i in range(5, 275, 4)]
    a += [
        (x + r * 0.34 + r * 0.75 * cos(i * pi / 180), y - r * 0.34 + r * 0.75 * sin(i * pi / 180))
        for i in range(220, 32, -4)
    ]
    poly(a, k, 0, k or accent)


def seal(x, y, i):
    circ(x, y, 13, accent, 0.65, white)
    circ(x, y, 11.3, accent, 0, accent)
    if i == 0:
        for u in (-1, 1):
            curve(x - 8, y, x - 3, y + u * 6, x + 3, y + u * 6, x + 8, y, white, 1.1)
        circ(x, y, 2.1, white, 1, white)
    if i == 1:
        moon(x - 0.7, y + 0.6, 7, white)
        star(x + 3.1, y - 3, 2, white)
    if i == 2:
        pts = [(x + 0.033 * j * cos(j / 14), y + 0.033 * j * sin(j / 14)) for j in range(220)]
        poly(pts, white, 1.1, close=False)


def sparkle(x, y):
    star(x, y, 4.6, gold)
    star(x + 9, y - 7, 2.7)
    dot(x + 1, y - 10, 0.9)


def house(x, y, w, h):
    box(x, y - h, w, h, accent, 1, white)
    poly([(x - 2, y - h), (x + w * 0.5, y - h - w * 0.44), (x + w + 2, y - h)], accent, 1, light)
    for j in range(1, 4):
        line(x + w - 4, y - h - j * 1.1, x + w - j * 0.8, y - h - j * 1.1, accent, 0.45)
    box(x + w * 0.4, y - 6, w * 0.2, 6, accent, 0.8, light)
    for j in [0.22, 0.78]:
        box(x + w * j - 1.2, y - h + 3, 2.4, 3.8, accent, 0.6, accent)


def map_art():
    # Accordion street plan with a tiny skyline rising from its folds.
    poly([(-66, 29), (-28, 12), (15, 19), (53, 4), (67, 32), (23, 52), (-25, 44), (-66, 55)], accent, 0, light)
    pts = [(-68, 25), (-30, 9), (14, 15), (50, 1), (65, 29), (22, 48), (-26, 40), (-68, 51)]
    poly(pts, accent, 1.4, white)
    for seg in [
        [(-65, 31), (-41, 21), (-29, 29), (-47, 36), (-47, 44)],
        [(-63, 43), (-56, 39), (-56, 33), (-46, 29)],
        [(-24, 17), (-17, 27), (2, 29), (1, 39)],
        [(7, 20), (11, 34), (18, 36)],
        [(27, 16), (33, 29), (51, 22), (55, 29)],
        [(27, 39), (40, 34), (37, 30)],
        [(37, 11), (40, 17), (50, 13)],
    ]:
        poly(seg, accent, 0.66, close=False)
    for a in [(-30, 9, -26, 40), (14, 15, 22, 48)]:
        line(*a, accent, 0.95)
    for j in range(5):
        line(-43 + j * 2, 36 - j * 0.9, -41 + j * 2, 40 - j * 0.9, accent, 0.48)
        line(46 + j * 2, 12 - j * 0.7, 50 + j * 2, 19 - j * 0.7, accent, 0.5)
    prev = (-57, 28)
    dot(*prev, 2.5, gold)
    for pt in [(-37, 33), (-27, 22), (-1, 34), (19, 29), (31, 20)]:
        line(*prev, *pt, gold, 1.55, [2.1, 3])
        prev = pt

    def tree(x, y, h):
        oval(x, y - h * 0.65, h * 0.22, h * 0.43, accent, 0.95, light)
        line(x, y, x, y - h * 0.77, accent, 1)
        line(x, y - h * 0.38, x - h * 0.13, y - h * 0.56)

    tree(-51, 16, 24)
    house(-38, 14, 18, 23)
    house(-19, 15, 15, 32)
    house(-6, 18, 20, 19)
    tree(11, 14, 20)
    line(-16, -23, -16, -31)
    line(-16, -31, -9, -28, gold, 1.3)
    line(-9, -28, -16, -26, gold, 1.3)
    oval(32, 20, 6, 1.8, gold, 0.75)
    x, y = 32, -10
    poly(
        [(x + 14 * cos(j * pi / 180), y + 14 * sin(j * pi / 180)) for j in range(150, 397, 3)] + [(32, 19)],
        gold,
        1,
        gold,
    )
    circ(32, -10, 6.6, white, 1, white)
    curve(-65, -17, -62, -22, -57, -22, -54, -17)
    curve(-54, -17, -50, -21, -46, -22, -42, -20)
    sparkle(10, -27)
    star(55, -9, 4)
    dot(49, -17, 1.5)


def orb_art():
    oval(0, 51, 48, 3, light, 0, light)
    circ(0, -3, 40, accent, 1.4, white)
    circ(0, -3, 37, accent, 0.52)
    for a in range(5):
        curve(16 + a * 2, -32 + a * 2, 41, -7 + a, 27, 19 + a, 7 + a, 28 + a, accent, 0.48)
    curve(-30, -16, -28, -23, -21, -30, -12, -32, accent, 2.4)
    curve(-32, -12, -33, -9, -33, -5, -33, -3, accent, 1.4)
    moon(-4, -6, 16)
    star(8, -18, 6, gold)
    star(2, -8, 3, gold)
    star(-16, 17, 3.6)
    for x, y in [(-23, 9), (12, 17), (-18, -18), (16, -1), (19, -14), (-5, 21), (0, -26)]:
        dot(x, y, 1)
    for sign in (-1, 1):
        for j in range(3):
            line(45 * sign, 6 * j - 5, (51 + j) * sign, 8 * j - 8, accent, 0.72)
    sparkle(-59, -24)
    star(49, 24, 5, gold)
    star(52, -27, 6)
    star(-45, 26, 4)
    poly(
        [(-23, 29), (23, 29), (20, 38), (33, 46), (33, 49), (-33, 49), (-33, 46), (-20, 38)], accent, 1.2, light
    )
    box(-29, 27, 58, 6, accent, 1.15, white, 3)
    box(-36, 46, 72, 5, accent, 1.1, white, 2)
    line(-28, 43, 28, 43, accent, 0.9)
    for j in range(-4, 5):
        line(j * 4, 35, j * 4, 40, accent, 0.67)


def customs_art():
    oval(0, 47, 63, 3.3, light, 0, light)
    at(-9, 6, 7)
    box(-14, -38, 30, 17, accent, 1.45, white, 4)
    box(-10, -34, 22, 15, accent, 0.95, white, 3)
    box(-51, -25, 102, 64, accent, 1.4, light, 6)
    box(-48, -22, 96, 58, accent, 0.8, white, 4)
    for d in (-1, 1):
        x = 31 * d
        box(x - 3, -25, 6, 64, accent, 0.9, light, 1.4)
        box(x - 5, -3, 10, 9, accent, 1.1, white, 1.4)
        line(x, -3, x, 2, accent, 1)
    for d in (-1, 1):
        for h in [-18, 32]:
            line(d * 46, h, d * 40, h, accent, 0.7)
            dot(d * 43, h, 1)
    at(-6, 7, -13)
    box(-17, -12, 34, 24, accent, 1, white)
    poly([(-14, 8), (-4, -4), (1, 1), (6, -3), (14, 8)], accent, 0.9, light)
    circ(-9, -6, 2, gold, 0.8, gold)
    done()
    curve(11, -30, 27, -37, 29, -17, 33, -11, gold, 0.85)
    at(34, -12, -19)
    poly([(0, 0), (6, 5), (6, 23), (-6, 23), (-6, 5)], gold, 0.85, white)
    circ(0, 5, 1.3, gold)
    for j in range(3):
        line(-3, 12 + j * 3, 3, 12 + j * 3, gold, 0.7)
    done()
    done()
    at(43, 38, -8)
    box(-21, -3, 42, 8, accent, 1.1, white, 2)
    box(-18, 5, 36, 3, accent, 1, accent)
    poly([(-13, -3), (-4, -12), (-5, -19), (6, -19), (4, -12), (13, -3)], accent, 1.1, light)
    oval(0, -21, 10, 9, accent, 1.3, white)
    curve(-7, -22, -6, -26, -4, -27, -1, -27)
    line(-10, -6, 10, -6)
    done()
    sparkle(-49, -34)
    star(43, -33, 6, gold)
    star(55, -25, 3)


slugs = ["kartata-po-pamet", "tri-prognozi-za-denya", "mitnitsa-za-predmeti"]
names = [
    ["Картата по памет", "A map from memory"],
    ["Три прогнози за деня", "Three predictions for today"],
    ["Митница за предмети", "Anything to Declare?"],
]
paths = [["Взор", "Sight"], ["Оракул", "Oracle"], ["Кривите пътеки", "Detours"]]
times = [
    ["един следобед", "one afternoon"],
    ["един ден", "one day"],
    ["10-15 минути • 2+ играчи", "10-15 min • 2+ players"],
]
instructions = [
    [
        [
            "Без да надничаш навън или в телефона, нарисувай поне пет",
            "пресечки около дома си. Добави всичко, което помниш.",
            "После излез и поправи картата с химикал в друг цвят.",
        ],
        [
            "Without looking outside or at your phone, draw at least five",
            "blocks around your home. Add the landmarks you remember.",
            "Take your map for a walk and correct it in a different colour.",
        ],
    ],
    [
        [
            "Сутринта запиши три прогнози. Кой ще се обади пръв?",
            "Какво ще е времето в пет следобед? Сгъни листа и го запечатай",
            "в плик. Отвори го вечерта и провери какво позна.",
        ],
        [
            "Write three predictions this morning. Who will call first?",
            "What will the weather be like at five? Seal this sheet in an",
            "envelope. Open it tonight and see how close you came.",
        ],
    ],
    [
        [
            "Опънете връв през масата. Митничарят си намисля тайно",
            "правило и пропуска една вещ за пример. Носете предмети",
            "един по един. Чувате само „Минава“ или „Остава“.",
        ],
        [
            "Stretch a string across the table. The officer picks a secret rule",
            "and lets one object through as an example. Bring items one at",
            "a time. The officer can only say “Through” or “Stays here”.",
        ],
    ],
]
slugs.extend(["mnogolikata-duma", "sedem-zhalti-neshta", "kolko-minuti-do"])
names.extend(
    [
        ["Многоликата дума", "A word of many faces"],
        ["Седем жълти неща", "Seven yellow things"],
        ["Колко минути до…", "How many minutes until…"],
    ]
)
paths.append(["Слово", "Words"])
times.extend([times[1]] * 3)
instructions.extend(
    [
        [
            [
                "Избери дума с няколко значения. Опитай с ключ, лист или",
                "мишка. Записвай къде я срещаш и какво означава всеки път.",
                "Вечерта преброй различните значения и измисли още едно.",
            ],
            [
                "Pick a word with several meanings, like key, bank or spring.",
                "Note where you come across it and what it means each time.",
                "Tonight, count the different meanings and invent a new one.",
            ],
        ],
        [
            [
                "По познат път потърси седем жълти неща, които забелязваш",
                "за първи път. Нарисувай ги или ги опиши. Колите, такситата",
                "и светофарите не се броят. Твърде лесни са.",
            ],
            [
                "Walk a familiar route and find seven yellow things you’ve",
                "never noticed before. Sketch or describe each one. Cars,",
                "taxis and traffic lights don’t count. They’re too easy.",
            ],
        ],
        [
            [
                "Сутринта избери пет обичайни задачи. Преди всяка запиши",
                "колко минути ще ти отнеме. Засечи времето и го сравни",
                "с прогнозата си. Вечерта провери къде сбърка.",
            ],
            [
                "Pick five everyday tasks this morning. Before each one, guess",
                "how many minutes it will take. Time yourself and compare.",
                "Tonight, see where you went wrong.",
            ],
        ],
    ]
)


def quill(x, y, scale=1, k=white):
    at(x, y, 0, scale)
    curve(-5, 5, -4, -1, -1, -6, 7, -7, k, 1.3)
    curve(7, -7, 6, 0, 1, 5, -5, 5, k, 1.3)
    line(-7, 8, 2, -2, k, 1.1)
    line(0, 0, 4, 0.4, k, 0.85)
    done()


def words_art():
    # book with spines and fanned pages
    poly([(-60, 28), (-10, 37), (50, 22), (56, 31), (-8, 48), (-60, 36)], light, 0.65, light)
    for s in [-1, 1]:
        at(-7, 37, 0, 1)
        poly([(0, 2), (s * 51, -8), (s * 43, -39), (0, -30)], accent, 1.5, light)
        for j in [0, 2, 4]:
            p = c.beginPath()
            p.moveTo(0, H + j)
            p.curveTo(s * 13, H + 10 + j, s * 32, H + 5 + j, s * 49, H + 10 + j)
            p.lineTo(s * 41, H + 39 + j)
            p.curveTo(s * 33, H + 35 + j, s * 10, H + 44 + j, 0, H + 33 + j)
            p.close()
            pen(accent, 0.72, white)
            c.drawPath(p, fill=1)
        for j in range(5):
            y = -32 + 4.4 * j
            curve(s * 7, y, s * 13, y - 4, s * 30, y - 2, s * (34 + j), y - 4, accent, 0.58)
        done()
    at(10, 2, -17)
    poly(
        [
            (0, 0),
            (0, -18),
            (8, -29),
            (7, -23),
            (17, -38),
            (23, -39),
            (23, -32),
            (20, -23),
            (16, -19),
            (21, -21),
            (17, -11),
            (12, -9),
            (15, -8),
            (9, -3),
        ],
        accent,
        1,
        light,
    )
    line(-6, 11, 20, -32, accent, 1.3)
    for i in range(4):
        line(2 + i * 3, -5 - i * 5, 10 + i * 2, -8 - i * 6, accent, 0.65)
    done()
    at(-28, -28, -29)
    circ(0, 0, 9, gold, 1.4, white)
    circ(0, 0, 5, gold, 1.1)
    box(8, -1.7, 30, 3.4, gold, 1, white)
    for i in (27, 33):
        box(i, 2, 3, 5, gold, 0.8, gold)
    done()
    sparkle(-49, -6)
    star(0, -29, 4.4)
    star(46, -6, 4, gold)


def flower_art():
    yellow = "#EDB72A"
    at(-8, -5, 37)
    box(-3, 30, 6, 16, accent, 1, white, 1)
    box(-6, 40, 12, 39, accent, 1.25, light, 4)
    for j in [44, 47, 51, 73, 76]:
        line(-5, j, 5, j, accent, 0.8)
    circ(0, 0, 35, accent, 1.55, white)
    circ(0, 0, 31.5, accent, 0.82, light)
    done()
    curve(-6, 23, -7, 11, -14, 9, -10, -6, accent, 1.2)
    curve(-8, 17, -4, 4, 0, 3, 7, 3)
    curve(7, 3, 6, 10, 3, 15, -8, 17)
    curve(-10, 12, -24, 8, -23, 6, -25, 0)
    curve(-25, 0, -15, 2, -14, 5, -10, 12)
    for j in range(10):
        at(-10, -11, 36 * j)
        oval(0, -10, 4, 8, "#BB8019", 0.62, yellow)
        done()
    circ(-10, -11, 6, accent, 0.95, white)
    for j in range(6):
        dot(-10 + 3.1 * cos(j * pi / 3), -11 + 3.1 * sin(j * pi / 3), 0.75)
    dot(-10, -11, 1.2)
    for j in range(3):
        line(-57 - j * 2, 4 + j * 5, -52 - j * 2, 1 + j * 6, accent, 0.9)
    sparkle(-53, -23)
    star(27, -33, 6, yellow)
    star(39, -24, 3, gold)
    # A tiny striped visitor
    at(43, 5, -22)
    oval(-3, -8, 4, 7, accent, 0.9, white)
    oval(3, -7, 4, 6, accent, 0.9, white)
    oval(0, 0, 10, 6, accent, 1, yellow)
    circ(8, -1, 4, accent, 0.9, accent)
    for j in [-5, 0]:
        line(j, -5, j, 5, accent, 2)
    line(10, -2, 14, -7, accent, 0.9)
    dot(14, -7, 1)
    done()
    curve(31, 8, 35, 33, 12, 42, 10, 33)
    curve(10, 33, 9, 26, 28, 38, 38, 42)


def watch_art():
    at(5, 5, -12)
    circ(1, 4, 40, light, 0, light)
    box(-5, -46, 10, 10, accent, 0.8, light)
    box(-10, -52, 20, 7, accent, 1, white, 1.5)
    for j in range(-4, 5):
        line(j * 2, -51, j * 2, -46, accent, 0.6)
    at(0, 0, -42)
    box(-5, -47, 10, 9, accent, 0.9, light, 1.2)
    box(-7, -51, 14, 5, accent, 1.2, white, 1.2)
    done()
    circ(0, 0, 39.5, accent, 1.3, light)
    circ(0, 0, 36, accent, 0.95, white)
    for i in range(60):
        a = i * pi / 30
        u = cos(a)
        v = sin(a)
        b, w = (28, 1.1) if i % 5 == 0 else (31, 0.48)
        line(33 * u, 33 * v, b * u, b * v, accent, w)
    poly([(0, 0)] + [(26 * sin(n * pi / 30), -26 * cos(n * pi / 30)) for n in range(10)], light, 0.1, light)
    line(0, 0, -14, -13, accent, 2.1)
    line(-5, 5, 21, -16, gold, 1.35)
    circ(0, 0, 3, accent, 1.2, white)
    circ(0, 14, 7, accent, 0.68)
    line(0, 14, -3, 10, accent, 0.9)
    dot(0, 14, 0.9)
    done()
    for j in range(3):
        line(-44, 1 + j * 7, -55 - (j % 2) * 10, 1 + j * 7, accent, 1.1)
    sparkle(-48, -24)
    star(52, 26, 5, gold)
    star(-36, 38, 3)


def words_page():
    label(L, 238, tx("Моята дума", "My word"))
    ruled(L + 80, 240, 240)
    label(R - 172, 238, tx("Различни значения", "Meanings found"))
    ruled(R - 44, 240, 44)
    box(L, 260, R - L, 30, light, 0, light)
    line(L, 260, R, 260, accent, 0.85)
    x = L + 243
    label(L + 11, 279, tx("Къде я срещнах?", "Where did I find it?"))
    label(x + 12, 279, tx("Какво означаваше тук?", "What did it mean here?"))
    for i in range(7):
        y = 290 + 40 * i
        line(L, y, R, y, accent if i == 6 else hair, 0.72)
    line(x, 260, x, 530, hair, 0.68)
    at(L + 11, 561, -5)
    quill(0, 0, 1.25, accent)
    done()
    t(L + 30, 567, tx("Моето ново значение", "My new definition"), 18, "t")
    ruled(L, 595, R - L, 2, 25)
    prompt(tx("Кое лице на думата те изненада най-много?", "Which meaning surprised you most?"))


def yellow_page():
    label(L, 237, tx("Маршрут", "Route"))
    ruled(L + 68, 239, R - L - 68)
    w = (R - L - 20) / 3
    for i in range(7):
        x = L + i % 3 * (w + 10)
        y = 258 + i // 3 * 126
        box(x, y, w, 115, accent, 0.77, white, 4)
        circ(x + 16, y + 16, 10, "#F9D563", 0, "#F9D563")
        t(x + 16, y + 19.7, str(i + 1), 10, "b", ink, "c")
        ruled(x + 11, y + 95, w - 22)
    x = L + w + 17
    label(x, 535, tx("Вгледай се пак", "Take another look"))
    t(
        x,
        563,
        tx("Кое жълто нещо едва не пропусна?", "Which yellow thing did you almost miss?"),
        16.6,
        "t",
        limit=R - x,
    )
    ruled(x, 592, R - x, 2, 25)
    prompt(tx("Кое от седемте е там най-отдавна?", "Which of the seven has been there the longest?"))


def watch_page():
    label(L, 236, tx("Дневник на времето", "Time log"))
    t(R, 236, tx("Всички времена са в минути.", "Record all times in minutes."), 9.5, "b", gray, "r")
    w = (R - L - 205) / 3
    box(L, 251, R - L, 31, light, 0, light)
    line(L, 251, R, 251, accent, 0.85)
    label(L + 12, 270, tx("Задача", "Task"))
    for j, s in enumerate(tx(["Прогноза", "Реално", "Разлика"], ["Estimate", "Actual", "Difference"])):
        x = L + 205 + j * w
        label(x + w / 2, 270, s, "c")
        line(x, 251, x, 517, hair, 0.56)
    for j in range(6):
        y = 282 + j * 47
        line(L, y, R, y, accent if j == 5 else hair, 0.65)
        if j < 5:
            circ(L + 16, y + 23, 10, light, 0, light)
            t(L + 16, y + 27, str(j + 1), 11, "b", accent, "c")
    t(
        L,
        538,
        tx(
            "Запиши + за повече минути от очакваното и − за по-малко.",
            "Use + for longer than expected and − for shorter.",
        ),
        10.4,
        "r",
        gray,
    )
    t(L, 574, tx("Коя задача най-много те изненада?", "Which task surprised you the most?"), 17.4, "t")
    ruled(L, 601, R - L, 2, 24)
    prompt(tx("Оптимист ли си за времето, или песимист?", "Are you an optimist or a pessimist about time?"))


def head(i):
    global accent, light
    path_index = path_indices[i]
    accent, light = palettes[path_index]
    c.setLineCap(1)
    c.setLineJoin(1)
    # Header
    t(L, 48, tx("Занималник", "Zanimalnik"), 21, "t")
    label(M, 47, tx("Полеви бележки", "Field notes") + f"   /   {i + 1:02d}", "c", accent, 9.1, 1.35)
    label(R - 132, 47, tx("Дата", "Date"), k=gray)
    line(R - 95, 49, R, 49, gray, 0.6, [1, 2.1])
    line(L, 62, R, 62, ink, 0.92)
    seal(L + 13, 94, path_index)
    if path_index == 3:
        quill(L + 13, 94)
    n = label(L + 35, 97, paths[path_index][english])
    dot(L + 45 + n, 94, 1.5, gold)
    t(L + 55 + n, 97, times[i][english], 9.5, "b", gray)
    title = names[i][english]
    if i == 11:
        first, second = title.split(". ", 1)
        t(L - 1, 127, first + ".", 27, "t", limit=367)
        t(L - 1, 151, second, 27, "t", limit=367)
    else:
        ts = min(37.8, (355 if i == 5 else 380) / fm.stringWidth(title, "t", 1))
        t(L - 1, 143, title, ts, "t", limit=381)
    for j, s in enumerate(instructions[i][english]):
        t(L, 170 + 16 * j, s, 10.9, "r", ink, limit=367)
    at(486, 136, 0, 1.02)
    illustrations[i]()
    done()


def foot(i):
    line(L, 747, R, 747, ink, 0.82)
    t(L, 772, "zanimalnik.com", 12, "b", accent)
    t(
        L,
        794,
        asides[i][english],
        10.1,
        "r",
        gray,
        limit=435,
    )
    url = "https://zanimalnik.com/" + tx("kuest/", "en/quest/") + slugs[i]
    qr = qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_M, border=4)
    qr.add_data(url)
    qr.make(fit=True)
    m = qr.get_matrix()
    side = 65
    step = side / len(m)
    pen(ink)
    x = R - side + 5
    y = 750
    for a, row in enumerate(m):
        for b, v in enumerate(row):
            if v:
                c.rect(x + b * step, H - y - (a + 1) * step, step + 0.06, step + 0.06, stroke=0, fill=1)
    c.linkURL(url, (x, H - y - side, x + side, H - y), relative=0, thickness=0)
    c.linkURL(url, (L, H - 778, L + 100, H - 757), relative=0, thickness=0)


def ruled(x, y, width, count=1, dy=25):
    for n in range(count):
        line(x, y + n * dy, x + width, y + n * dy, hair, 0.56)


def prompt(s, y=662):
    t(L, y, s, 17.4, "t", ink, limit=R - L)
    ruled(L, y + 29, R - L, 2, 25)


def map_page():
    label(L, 236, tx("Моят квартал", "My neighbourhood"))
    line(L + tx(107, 131), 238, R, 238, hair, 0.6)
    x = L
    y = 261
    w = R - L
    h = 327
    gx = w / 36
    gy = h / 24
    box(x, y, w, h, accent, 0.88)
    for i in range(1, 36):
        for j in range(1, 24):
            dot(x + gx * i, y + gy * j, 0.6 if i % 6 or j % 6 else 1.05, "#A7BEBC")
    for i in range(6):
        t(x + gx * (6 * i + 3), y - 4.2, "ABCDEF"[i], 7.4, "b", accent, "c")
        if i:
            for j, d in [(y, 1), (y + h, -1)]:
                line(x + gx * i * 6, j, x + gx * i * 6, j + 4 * d, accent, 0.8)
    for i in range(4):
        t(x - 7, y + gy * (6 * i + 3) + 2.5, str(i + 1), 8.2, "b", accent, "c")
        if i:
            for j, d in [(x, 1), (R, -1)]:
                line(j, y + gy * i * 6, j + 4 * d, y + gy * i * 6, accent, 0.8)
    at(R - 34, y + 41)
    circ(0, 0, 18, white, 0, white)
    circ(0, 0, 15, accent, 0.7)
    for a in range(4):
        at(0, 0, 90 * a)
        poly([(0, 0), (-3, -3), (0, -20)], accent, 0.62, accent)
        poly([(0, 0), (3, -3), (0, -20)], accent, 0.62, white)
        done()
    circ(0, 0, 2.2, accent, 0.72, white)
    t(0, -24, tx("С", "N"), 8.8, "b", accent, "c")
    done()
    label(L, 616, tx("Легенда", "Key"))
    for j, (s, d) in enumerate(
        [
            (tx("Начало", "Start"), 0),
            (tx("По памет", "From memory"), 1),
            (tx("Добавено навън", "Added on the walk"), 2),
        ]
    ):
        X = [L + 106, L + 216, L + 354][j]
        if d == 0:
            circ(X, 612, 4.6)
            dot(X, 612, 1.5)
        if d == 1:
            line(X - 7, 612, X + 7, 612, ink, 1.6)
        if d == 2:
            line(X - 8, 612, X + 8, 612, gold, 1.85, [2, 2])
        t(X + 14, 616, s, 10.4, "r", gray)
    prompt(tx("Кое беше най-голямото бяло петно на картата ти?", "What was the biggest blank on your map?"))


def check(x, y, s, sz=9.6):
    box(x, y - 8.5, 10, 10, accent, 0.77, None, 1.2)
    t(x + 15, y, s, sz, "b", gray)


def predictions():
    line(L, 226, R, 226, accent, 1)
    x = L + 14
    y = 252
    for j in range(8):
        a = j * pi / 4
        line(x + 7.5 * cos(a), y + 7.5 * sin(a), x + 10 * cos(a), y + 10 * sin(a), gold, 0.95)
    circ(x, y, 5, gold, 1)
    label(x + 20, y + 3, tx("Сутрин  /  Предполагам", "Morning  /  My prediction"))
    moon(M + 22, y, 8)
    star(M + 26, y - 3, 3, gold)
    label(M + 40, y + 3, tx("Вечер  /  Какво стана", "Evening  /  What happened"))
    line(M, 278, M, 631, hair, 0.7, [1, 2.5])
    for j in range(3):
        y = 277 + j * 118
        line(L, y, R, y, accent, 0.75)
        circ(L + 16, y + 25, 12, light, 0, light)
        t(L + 16, y + 30, str(j + 1), 17, "t", accent, "c")
        ruled(L + 39, y + 28, M - L - 54, 3, 33)
        ruled(M + 16, y + 28, R - M - 16, 2, 33)
        for n, s in enumerate(tx(["Познах", "Почти", "Мимо"], ["Spot on", "Close", "Way off"])):
            check(M + 16 + n * 83, y + 96, s)
    line(L, 631, R, 631, accent, 0.75)
    prompt(
        tx("Кое беше предчувствие и кое успя да изчислиш?", "Which was a hunch and which did you work out?"),
        664,
    )


def customs():
    label(L, 237, tx("Митнически протокол", "Customs record"))
    t(R - 107, 237, tx("Пункт", "Checkpoint"), 9.5, "b", gray, "r")
    ruled(R - 97, 238, 97)
    # register
    a = L + 34
    b = L + 296
    d = (b + R) / 2
    box(L, 249, R - L, 27, light, 0, light)
    line(L, 249, R, 249, accent, 0.85)
    for X, s, align in [
        (L + 17, tx("№", "No."), "c"),
        (a + 10, tx("Предмет", "Item"), "l"),
        ((b + d) / 2, tx("Минава", "Through"), "c"),
        ((d + R) / 2, tx("Остава", "Stays here"), "c"),
    ]:
        label(X, 267, s, align, accent, 8.5, 0.85)
    for j in range(6):
        y = 276 + j * 31
        line(L, y, R, y, hair, 0.5)
        t(L + 17, y + 20, str(j + 1), 10, "b", gray, "c")
        for X in [(b + d) / 2, (d + R) / 2]:
            box(X - 5.5, y + 10, 11, 11, accent, 0.8, None, 1)
    for X in [a, b, d]:
        line(X, 249, X, 462, hair, 0.48)
    line(L, 462, R, 462, accent, 0.85)
    t(L, 492, tx("Какво е тайното правило?", "What’s the secret rule?"), 18.8, "t", ink)
    t(
        L,
        512,
        tx(
            "Запиши го скришом и го прошепни на митничаря.",
            "Write it down in secret and whisper it to the officer.",
        ),
        10.7,
    )
    ruled(L, 541, R - L)
    label(L, 574, tx("Последна проверка", "Final inspection"))
    for j, s in enumerate(
        tx(
            [
                "Митничарят ти дава две нови вещи. За всяка познай дали ще мине.",
                "Два верни отговора и границата е твоя.",
            ],
            [
                "The officer hands you two new objects. Predict which side each will end up on.",
                "Get both right and you take over the border.",
            ],
        )
    ):
        t(L, 596 + 16 * j, s, 10.7)
    for i in range(2):
        y = 655 + 44 * i
        t(L, y, tx("Вещ ", "Item ") + str(i + 1), 10.7, "b", accent)
        ruled(L + 39, y + 1, 174)
        check(L + 229, y, tx("Минава", "Through"))
        check(L + 310, y, tx("Остава", "Stays here"))
    at(R - 53, 672, 10)
    circ(0, 0, 42, accent, 1.2)
    circ(0, 0, 39, accent, 0.53)
    star(0, -26, 5)
    star(-14, -24, 2.8)
    star(14, -24, 2.8)
    line(-34, -13, 34, -13, accent, 0.85)
    line(-34, 13, 34, 13, accent, 0.85)
    t(0, 4, tx("МИТНИЦА", "CUSTOMS"), 11, "b", accent, "c", 0.75)
    t(0, 27, tx("ПЕЧАТ", "SEAL"), 7.8, "b", accent, "c", 1.45)
    done()


def sound_art():
    # A portable radio and its travelling signal.
    oval(0, 43, 53, 4, light, 0, light)
    at(-3, 4, 6)
    line(-31, -22, 27, -48, accent, 1.35)
    line(-31, -22, 5, -38, accent, 3)
    circ(27, -48, 2, gold, 1, white)
    for x in [-35, 24]:
        box(x, 32, 12, 5, accent, 0.9, white, 1)
    box(-44, -22, 88, 55, accent, 1.5, light, 6)
    box(-40, -18, 80, 47, accent, 0.8, white, 4)
    circ(-16, 5.5, 19, accent, 1.1, light)
    circ(-16, 5.5, 16, accent, 0.7, white)
    for j in range(-4, 5):
        for i in range(-4, 5):
            if i * i + j * j <= 18:
                dot(-16 + 3.3 * i, 5.5 + 3.3 * j, 0.7)
    box(9, -12, 25, 11, accent, 0.8, light, 1.5)
    for i in range(7):
        line(12 + i * 3, -11, 12 + i * 3, -8 + i % 2, accent, 0.58)
    line(24, -11, 24, -2, gold, 1.5)
    for x in [15, 29]:
        circ(x, 10, 5.2, accent, 0.9, light)
        line(x, 10, x + 1.4, 6.6, accent, 1)
    for j in range(2):
        line(10, 20 + j * 3, 34, 20 + j * 3, accent, 0.65)
    done()
    for x in [49, 55, 61]:
        curve(x, -16, x + 4, -13, x + 4, -7, x, -4, accent, 0.9)
    sparkle(-48, -34)
    star(44, 23, 4, gold)
    at(25, -25, 8)
    for x in [0, 11]:
        line(x, -10, x, 2, gold, 1.15)
        oval(x - 2, 2, 2.4, 1.7, gold, 1, gold)
    line(0, -10, 11, -10, gold, 2)
    done()


def bench_art():
    # Municipal seating inspection.
    oval(-3, 40, 59, 3.8, light, 0, light)
    for x in [-40, 8]:
        box(x, -7, 4, 40, accent, 1, light, 1.5)
        line(x - 1, 24, x - 5, 39, accent, 2)
        line(x - 8, 39, x - 3, 39, accent, 1.45)
    for y in [-7, 3]:
        box(-47, y, 67, 8, accent, 0.95, white, 1.4)
        for x in [-38, 10]:
            dot(x, y + 4, 1)
    poly([(-48, 15), (19, 15), (25, 23), (-54, 23)], accent, 1, light)
    line(-50, 19, 21, 19)
    box(-54, 23, 79, 4, accent, 0.95, white)
    at(33, 3, -12)
    box(-18, -31, 39, 57, accent, 1.25, light, 3)
    box(-15, -27, 33, 49, accent, 0.75, white, 1)
    box(-7, -34, 17, 9, accent, 1, white, 2)
    circ(1.5, -32, 1.7, gold, 0.8)
    for j in range(4):
        y = -18 + j * 10
        box(-11, y, 5, 5, accent, 0.7)
        if j < 3:
            poly([(-10, y + 2), (-8, y + 4), (-4, y - 2)], gold, 1.05, close=False)
        line(-1, y + 3, 14, y + 3, accent, 0.7)
    done()
    at(-21, -10)
    oval(2, -6, 9, 6, accent, 1, light)
    poly([(-4, -6), (-16, -9), (-9, -4)], accent, 0.9, white)
    circ(9, -12, 5, accent, 1, white)
    dot(10, -13, 0.8)
    poly([(14, -13), (19, -11), (14, -10)], gold, 0.8, gold)
    curve(4, -8, 3, -4, -1, -5, -5, -7)
    for j in [1, 5]:
        line(j, -1, j + 1, 3)
    done()
    sparkle(-43, -30)
    star(2, -42, 4)
    star(51, 32, 3.5, gold)


def story_art():
    # Manual typewriter.
    oval(0, 43, 51, 3.6, light, 0, light)
    box(-40, -19, 80, 12, accent, 1.3, light, 4)
    box(-29, -47, 58, 39, accent, 1, white)
    for j in range(4):
        line(-21, -39 + 6 * j, 21 if j < 3 else 4, -39 + 6 * j, accent, 0.7)
    for sign in (-1, 1):
        box(sign * 45 - 3, -18, 6, 10, accent, 1, white, 1)
        line(sign * 39, -13, sign * 42, -13, accent, 2)
    poly([(-35, -12), (35, -12), (45, 32), (-45, 32)], accent, 1.3, light)
    for x in [-20, 20]:
        circ(x, -3, 8, accent, 1, white)
        circ(x, -3, 5, accent, 0.8, light)
        dot(x, -3, 1.2)
    poly([(-8, 2), (0, -9), (8, 2)], accent, 0.95, white)
    line(-39, 6, 39, 6)
    for j in range(3):
        for i in range(9 + j):
            circ((i - 4 - j * 0.5) * 7.2, 11 + 6.6 * j, 2.4, accent, 0.72, white)
    box(-21, 28, 42, 4, accent, 0.9, white, 1)
    box(-45, 33, 90, 7, accent, 1.2, white, 2)
    line(-40, -11, -55, -19, accent, 1.4)
    line(-56, -22, -57, -16, accent, 3.0)
    sparkle(42, -30)
    star(-43, -36, 5, gold)
    star(-55, 9, 4)


def door_art():
    # A door opens into the night sky.
    poly([(-42, 37), (34, 37), (58, 48), (-16, 48)], light, 0, light)
    box(-30, -44, 58, 82, accent, 1.2, white)
    box(-26, -40, 50, 78, accent, 1, light)
    moon(10, -22, 9)
    star(14, -27, 2.3, gold)
    star(15, 1, 4.2, gold)
    for x, y in [(15, -7), (4, -4), (18, -34), (5, -33), (9, 17)]:
        dot(x, y, 0.9)
    poly([(-26, -40), (-1, -30), (-1, 46), (-26, 38)], accent, 1.4, white)
    for y in [-31, 6]:
        poly([(-22, y), (-5, y + 6), (-5, y + 31), (-22, y + 26)], accent, 0.75, light)
    circ(-6, 4, 2, gold, 0.9, gold)
    line(-36, 38, 38, 38, accent, 1.2)
    at(44, 35)
    poly([(-8, -12), (8, -12), (5, 3), (-5, 3)], accent, 0.9, white)
    for i in [-1, 0, 1]:
        at(0, -12, i * 30)
        curve(0, 0, -6, -5, -4, -12, 0, -18)
        curve(0, -18, 4, -12, 6, -5, 0, 0)
        line(0, 0, 0, -10, accent, 0.6)
        done()
    box(-9, -14, 18, 4, accent, 0.8, light, 1)
    done()
    sparkle(-50, -13)
    star(47, -24, 5.6)
    star(40, -13, 2.6, gold)
    for i in range(3):
        line(-43, 6 + 6 * i, -36, 6 + 5 * i, accent, 0.8)


def tea_art():
    # Teacup, pencil and a rather uncertain signature.
    oval(-10, 36, 49, 6, light, 0, light)
    oval(-10, 30, 44, 7, accent, 1, white)
    oval(-10, 29, 30, 3, accent, 0.7, light)
    curve(16, 0, 41, -14, 42, 18, 12, 20, accent, 1.5)
    curve(17, 4, 36, -7, 35, 13, 13, 16, accent, 0.78)
    p = c.beginPath()
    p.moveTo(-40, H + 7)
    p.curveTo(-40, H - 39, 15, H - 43, 19, H + 7)
    p.close()
    pen(accent, 1.35, white)
    c.drawPath(p, fill=1)
    oval(-10.5, -7, 29.5, 6.5, accent, 1.15, light)
    oval(-10.5, -6, 24, 3.8, gold, 0.75, white)
    for x in [-23, -11, 1]:
        star(x, 10, 3.8, gold)
    for j in range(2):
        x = -18 + j * 14
        curve(x, -18, x + 15, -28, x - 11, -33, x + 3, -44, accent, 1)
    line(-32, -6, -32, 9, accent, 0.64)
    box(-36, 9, 8, 10, accent, 0.68, light, 1)
    at(38, -6, -22)
    box(-4, -38, 8, 65, accent, 1, light, 1)
    box(-4, -39, 8, 7, gold, 0.85, white, 1)
    line(-4, -29, 4, -29)
    line(-1, -28, -1, 26, accent, 0.65)
    poly([(-4, 27), (4, 27), (0, 39)], accent, 0.82, white)
    poly([(-1, 35), (1, 35), (0, 39)], accent, 0.8, accent)
    done()
    curve(24, 30, 28, 42, 41, 23, 43, 35)
    curve(43, 35, 46, 43, 53, 29, 59, 34)
    sparkle(-49, -24)
    star(13, -26, 5, gold)


def cinema_art():
    # A clapperboard with its own cityscape.
    at(0, 0, 5)
    box(-45, -9, 90, 52, accent, 1.3, white, 3)
    for y, angle in [(-15, 0), (-18, 16)]:
        at(-45, y, angle)
        box(0, -5, 90, 10, accent, 1, white, 0.7)
        for j in range(5):
            x = 4 + j * 17
            poly([(x, -5), (x + 8, -5), (x + 14, 5), (x + 6, 5)], accent, 0.8, accent)
        done()
    poly([(-45, -24), (-45, -8), (-34, -8)], accent, 1, light)
    dot(-41, -13, 1.7)
    house(-31, 32, 16, 15)
    house(-11, 32, 15, 24)
    house(8, 32, 20, 13)
    line(-39, 32, 38, 32, accent, 0.88)
    circ(23, 5, 5, gold, 1, white)
    for j in range(3):
        line(-35 + j * 25, 37, -17 + j * 25, 37, accent, 0.62)
    done()
    sparkle(-32, -39)
    star(57, -8, 5.7, gold)
    star(-55, 14, 4.5)


def field(x, y, w, title):
    length = label(x, y, title)
    ruled(x + length + 10, y + 2, w - length - 10)


def sound_page():
    line(L, 225, R, 225, accent, 0.85)
    for i, x in enumerate((L, M + 14)):
        width = M - L - 14
        label(
            x,
            249,
            tx(["01   Обичайното място", "02   Новото място"], ["01   My usual spot", "02   My new spot"])[i],
        )
        field(x, 278, width, tx("Къде съм", "Where I am"))
        cx = x + width / 2
        for radius in [28, 54, 80]:
            circ(cx, 384, radius, hair, 0.5)
        for a in range(8):
            dx, dy = cos(a * pi / 4), sin(a * pi / 4)
            line(cx + 13 * dx, 384 + 13 * dy, cx + 83 * dx, 384 + 83 * dy, hair, 0.65, [1, 3])
        circ(cx, 384, 13, light, 0, light)
        t(cx, 387, tx("АЗ", "ME"), 8.5, "b", accent, "c")
        for a in range(4):
            at(cx, 384, a * 90)
            poly([(-2, -83), (0, -87), (2, -83)], accent, 0.7, accent)
            done()
        for j, s in enumerate(
            tx(
                [["Звук 1", "Звук 2", "Усещане"], ["Какво чувам сега", "Какво се промени", "Усещане"]],
                [["Sound 1", "Sound 2", "Feeling"], ["What I hear now", "What changed", "Feeling"]],
            )[i]
        ):
            field(x, 497 + 32 * j, width, s)
    line(M, 237, M, 574, hair, 0.65, [1, 3])
    t(
        L,
        601,
        tx(
            "Върни се на първото място. Още ли чуваш разликата?",
            "Go back to your first spot. Can you still hear the difference?",
        ),
        11,
        "b",
        accent,
    )
    ruled(L, 628, R - L)
    prompt(
        tx(
            "Кое се промени повече, звукът или усещането ти за стаята?",
            "What changed more, the sound or your sense of the room?",
        ),
        669,
    )


def job_page():
    line(L, 225, R, 225, accent, 0.9)
    field(L, 249, R - L, tx("Улица", "Street"))
    for i in range(3):
        y = 264 + 111 * i
        box(L, y, R - L, 23, light, 0, light)
        label(L + 9, y + 15, tx("Доклад", "Report") + f"  0{i + 1}")
        field(L + 114, y + 15, R - L - 124, tx("Длъжност", "Job title"))
        ruled(L, y + 47, R - L, 3, 25)
    t(
        L,
        619,
        tx("В кой от трите доклада позна улицата си?", "Which version sounds most like your street?"),
        16.6,
        "t",
        limit=430,
    )
    ruled(L, 648, R - L - 102)
    label(L, 682, tx("Дума от занаята", "A trade term"))
    t(
        L,
        701,
        tx(
            "Коя обикновена дума тук значи нещо друго?",
            "Which everyday word means something different on this job?",
        ),
        10.3,
    )
    ruled(L, 725, R - L - 102)
    at(R - 44, 668, -9)
    box(-39, -28, 78, 56, accent, 1.3, white, 3)
    box(-36, -25, 72, 50, accent, 0.5, white, 2)
    star(0, -14, 5, gold)
    t(0, 4, tx("ПРОВЕРЕНО", "INSPECTED"), 8.7, "b", accent, "c", 0.48)
    t(0, 17, tx("НА МЯСТО", "ON SITE"), 7.8, "b", accent, "c", 1)
    done()


def story_page():
    label(L, 232, tx("Моите думи", "My prompts"))
    label(M + 20, 232, tx("Отговори от партньора", "My partner’s replies"))
    for i in range(4):
        y = 257 + i * 24
        dot(L + 9, y - 3, 8.5, light)
        t(L + 9, y, str(i + 1), 8.8, "b", accent, "c")
        ruled(L + 27, y + 1, M - L - 49)
        line(M - 9, y - 3, M + 8, y - 3, gold, 1)
        poly([(M + 4, y - 7), (M + 8, y - 3), (M + 4, y + 1)], gold, 1, close=False)
        ruled(M + 20, y + 1, R - M - 20)
    field(L, 364, M - L + 48, tx("Заглавие", "Title"))
    field(M + 70, 364, R - M - 70, tx("Жанр", "Genre"))
    ruled(L, 392, R - L, 13, 20)
    t(
        L,
        673,
        tx(
            "Прочетете си разказите на глас. Няма победител.",
            "Read your stories to each other. There’s no winner.",
        ),
        10.7,
        "b",
        accent,
    )
    t(
        L,
        698,
        tx(
            "Коя дума отведе историята ти в неочаквана посока?",
            "Which word took your story somewhere unexpected?",
        ),
        16.6,
        "t",
    )
    ruled(L, 723, R - L)


def door_page():
    for i in range(3):
        y = 238 + i * 130
        field(L, y, R - L, tx("Място", "Place") + f"  0{i + 1}")
        box(L, y + 10, R - L, 22, light, 0, light)
        col = [L, L + 110, L + 285, R - 60]
        for x, s in zip(
            col,
            tx(
                ["Проверка", "Преди да вляза", "Какво открих", "Точно"],
                ["Clue", "Before I go in", "What I found", "Right"],
            ),
        ):
            label(x + 8, y + 25, s, sz=8.2, sp=0.7)
        for j, s in enumerate(
            tx(["Брой хора", "Основен цвят", "Миризма"], ["People inside", "Main colour", "Smell"])
        ):
            y2 = y + 32 + 25 * j
            t(L + 8, y2 + 16, s, 10.1, "b", gray)
            box(R - 36, y2 + 7, 10, 10, accent, 0.76, None, 1)
            line(L, y2 + 25, R, y2 + 25, hair, 0.54)
        for x in col[1:]:
            line(x, y + 10, x, y + 107, hair, 0.5)
    label(L, 642, tx("Верни предположения", "Correct guesses"))
    ruled(L + 167, 644, 40)
    t(L + 215, 642, tx("от 9", "out of 9"), 11, "b", accent)
    prompt(
        tx("Какво ти подсказа отговора още пред вратата?", "What gave it away before you opened the door?"), 676
    )


def hand_page():
    label(L, 235, tx("Днес пиша с", "Today I’m using"))
    check(L + 141, 235, tx("лявата ръка", "my left hand"))
    check(L + 287, 235, tx("дясната ръка", "my right hand"))
    for i in range(2):
        y = 258 + i * 144
        box(L, y, R - L, 129, accent, 0.75, white, 4)
        label(
            L + 13,
            y + 20,
            tx(
                ["Сутрин  /  Първи опит", "Вечер  /  Същото изречение"],
                ["Morning  /  First try", "Evening  /  The same sentence"],
            )[i],
        )
        for j in range(3):
            y1 = y + 51 + 31 * j
            line(L + 12, y1 - 12, R - 12, y1 - 12, hair, 0.5, [1, 2.4])
            ruled(L + 12, y1, R - L - 24)
    label(L, 561, tx("Какво още опитах?", "What else did I try?"))
    for i, s in enumerate(
        tx(
            ["Зъби", "Ключ", "Чай", "Врата"],
            ["Brushing my teeth", "Turning a key", "Stirring tea", "Opening a door"],
        )
    ):
        check(L + i * 131, 588, s)
    field(L, 619, R - L, tx("Друго", "Other"))
    for i, s in enumerate(tx(["Най-трудното", "Изненадващо лесното"], ["Hardest of all", "Surprisingly easy"])):
        x = L + i * (M - L + 11)
        t(x, 658, s, 17.4, "t")
        ruled(x, 687, M - L - 11, 2, 27)


def film_page():
    field(L, 236, R - L, tx("Филмът, който избрах", "My chosen film"))
    label(L, 266, tx("По какво ще го позная?", "What makes it recognisable?"))
    for i in range(2):
        x = L + i * (M - L + 10)
        dot(x + 10, 290, 10, light)
        t(x + 10, 294, str(i + 1), 11, "b", accent, "c")
        ruled(x + 28, 294, M - L - 38)
    t(
        L,
        326,
        tx(
            "Вечерта подреди точно три снимки. Скицирай ги или опиши какво се вижда.",
            "Tonight, put exactly three photos in order. Sketch or describe each shot.",
        ),
        10.8,
        limit=R - L,
    )
    for y in [344, 477]:
        box(L, y, R - L, 15, accent, 0, accent)
        for j in range(30):
            box(L + 4 + j * (R - L - 1) / 30, y + 4, 10, 7, white, 0, white, 1)
    for j in range(4):
        x = L + j * (R - L) / 3
        line(x, 359, x, 477, accent, 1.1)
        if j == 3:
            break
        label(x + 9, 376, tx("Кадър", "Shot") + f"  0{j + 1}", sz=8.1)
        t(x + 9, 515, tx("Място", "Place"), 9.6, "b", accent)
        ruled(x + 46, 517, (R - L) / 3 - 56)
    t(
        L,
        554,
        tx(
            "Кое познато място снима за първи път?",
            "Which familiar place did you photograph for the first time?",
        ),
        16,
        "t",
    )
    ruled(L, 581, R - L)
    field(L, 622, R - L, tx("Заглавие на моята версия", "My film title"))
    prompt(
        tx(
            "Кой кадър би пропуснал с друг филм наум?",
            "Which shot would you have missed with a different film in mind?",
        ),
        662,
    )


def bus_art():
    # The number on the bus is also the number on this sheet.
    oval(0, 39, 58, 5, light, 0, light)
    line(-59, 36, 53, 36)
    line(-43, -32, -43, 36, accent, 2)
    box(-48, -8, 11, 21, accent, 1, white, 1)
    for i in range(5):
        line(-45, -4 + i * 3, -40, -4 + i * 3, gold, 0.6)
    circ(-43, -29, 12, accent, 1.3, white)
    circ(-43, -29, 9, accent, 0.65, light)
    line(-43, -35, -43, -29)
    line(-43, -29, -38, -27)
    for x in [-12, 31]:
        box(x - 6, 21, 12, 15, accent, 1, accent, 3)
    for x in [-29, 48]:
        line(x, -19, x + (-6 if x < 0 else 6), -19)
        box(x + (-8 if x < 0 else 4), -19, 4, 11, accent, 0.9, light, 2)
    box(-25, -36, 69, 65, accent, 1.4, white, 9)
    box(-19, -32, 57, 11, accent, 0.8, accent, 2)
    t(9.5, -23, "13", 9, "b", white, "c", 1)
    box(-20, -17, 59, 28, accent, 1, light, 3)
    line(9.5, -17, 9.5, 11)
    for x in [-15, 15]:
        line(x, 9, x + 13, 1, accent, 1.4)
        line(x + 6, 3, x + 15, 0, accent, 0.85)
        line(x + 2, -7, x + 8, -13, white, 1.6)
        line(x + 8, -8, x + 11, -11, white, 1)
    for x in [-15, 34]:
        circ(x, 19, 4, gold, 1, white)
        circ(x, 19, 2, gold, 0.7, light)
    for i in range(3):
        line(-3, 16 + 3 * i, 22, 16 + 3 * i)
    box(-22, 26, 63, 4, accent, 0.9, light, 2)
    sparkle(50, -28)
    star(-57, 7, 4, gold)


def stamp_art():
    box(-14, -17, 28, 34, accent, 1, light)
    for i in (-1, 1):
        for j in range(5):
            circ(14 * i, 6 * j - 12, 1.65, white, 0, white)
        for j in range(4):
            circ(6 * j - 9, 17 * i, 1.65, white, 0, white)
    box(-10, -13, 20, 26, gold, 0.65, white)
    # A paper plane and its trail.
    poly([(-8, 0), (8, -8), (3, 7), (-1, 3), (-4, 6), (-4, 2)], accent, 0.8, light)
    line(-4, 2, 8, -8)
    line(-1, 3, 8, -8)
    for j in range(3):
        curve(-4, 5 + j * 3, -18, 0 + j * 3, -21, 14 + j * 3, -37, 6 + j * 3, accent, 0.8)


def wish_art():
    oval(0, 34, 52, 6, light, 0, light)
    at(-5, 5, 8)
    poly([(-46, -14), (0, -51), (46, -14), (46, 27), (-46, 27)], accent, 1.1, light)
    box(-36, -37, 72, 48, accent, 0.9, white, 2)
    for i in range(4):
        line(-27, -27 + i * 6, -7 + (i % 2) * 8, -27 + i * 6, accent, 0.75)
    at(23, -22, 0, 0.68)
    stamp_art()
    done()
    poly([(-46, -14), (0, 10), (46, -14), (46, 27), (-46, 27)], accent, 1.1, white)
    poly([(-46, 27), (-4, 1), (4, 1), (46, 27)], accent, 1, light)
    circ(0, 4, 8, gold, 1, white)
    star(0, 4, 5, gold)
    done()
    sparkle(44, -24)
    star(-53, -23, 5)
    star(48, 21, 4, gold)


def camera_art():
    oval(0, 35, 54, 6, light, 0, light)
    at(0, 2, -7)
    box(-42, -30, 18, 8, accent, 1, light, 2)
    for j in range(5):
        line(-39 + 3 * j, -29, -39 + 3 * j, -24, accent, 0.65)
    poly([(-19, -21), (-12, -37), (13, -37), (21, -21)], accent, 1.2, light)
    box(-8, -33, 17, 7, accent, 1, white, 1)
    box(-49, -24, 98, 51, accent, 1.35, white, 5)
    box(-49, -12, 98, 32, accent, 0.9, light)
    for i in range(8):
        line(-45 + i * 2, -8, -45 + i * 2, 16, accent, 0.55)
    for r, col in ((27, white), (24, light), (21, white), (17, accent), (12, light)):
        circ(1, 3, r, accent, 1, col)
    for j in range(6):
        at(1, 3, j * 60)
        poly([(0, -12), (6, -3), (3, 5)], accent, 0.65, None, False)
        done()
    circ(1, 3, 6, accent, 0.5, accent)
    circ(-3, -2, 2.1, white, 0, white)
    circ(37, 3, 5, gold, 0.9, white)
    dot(37, 3, 2, gold)
    box(28, -21, 14, 6, accent, 0.8, light, 1)
    done()
    sparkle(-49, -32)
    star(47, -24, 7, gold)
    star(55, -12, 3)


def crossroads_art():
    oval(0, 39, 51, 5, light, 0, light)
    box(-4, -39, 8, 78, accent, 1.1, light, 2)
    circ(0, -39, 5, accent, 1, white)
    for x, y, a in [(-14, -22, 5), (14, 3, -7)]:
        at(x, y, a)
        points = [(-35, 0), (-24, -10), (34, -10), (34, 10), (-24, 10)]
        poly([(u if x < 0 else -u, v) for u, v in points], accent, 1.1, white)
        dot(-x, 0, 1.7, gold)
        if x < 0:
            for i in [-2, 1, 4]:
                line(i, -6, i, 0)
            curve(-2, 0, -2, 3, 4, 3, 4, 0)
            line(1, 2, 1, 7)
            curve(-9, -7, -13, 2, -10, 2, -9, 2)
            line(-9, -7, -9, 7)
        else:
            for i in [3, 14]:
                oval(i, 4, 3, 2, accent, 1, accent)
                line(i + 2, 4, i + 2, -5)
            line(5, -4, 16, -6, accent, 1.8)
        done()
    for x in [-22, 22]:
        for a in [-36, 0, 36]:
            at(x, 38, a)
            curve(0, 0, -6, -5, -3, -9, 0, -13)
            curve(0, 0, 6, -5, 3, -9, 0, -13)
            done()
    sparkle(38, -26)
    star(-44, 7, 5, gold)


def gift_art():
    oval(0, 38, 53, 5, light, 0, light)
    at(-4, 0, 5)
    for side in (-1, 1):
        for k in (0, 5):
            curve(0, -17, side * 27, -61 + k, side * 50, -17 - k, 0, -17, accent, 1.1)
    box(-37, -10, 74, 45, accent, 1.3, white, 1)
    for j in range(3):
        for i in range(5):
            star(-29 + i * 14.5, 3 + j * 12, 2.8, gold)
    box(-41, -18, 82, 13, accent, 1.2, light, 1.5)
    box(-6, -18, 12, 53, accent, 0.9, light)
    line(2, -17, 2, 34, accent, 0.55)
    box(-6, -26, 12, 8, accent, 1.1, white, 3)
    done()
    curve(0, -20, 32, -31, 47, -15, 38, 0, gold, 1)
    at(38, -3, -22)
    poly([(-12, 10), (-5, 0), (5, 0), (12, 10), (12, 34), (-12, 34)], accent, 1.1, white)
    circ(0, 6, 2, gold, 0.85, light)
    t(0, 28, "?", 21, "t", accent, "c")
    done()
    sparkle(40, -29)
    star(-53, 7, 5, gold)


def waiting_page():
    line(L, 225, R, 225)
    field(L, 245, 194, tx("Място", "Place"))
    t(
        R,
        245,
        tx(
            "По три реда за всеки. Откъде идва? Какво носи?", "Three lines each. Where from? What’s in the bag?"
        ),
        10,
        "r",
        gray,
        "r",
    )
    for j in range(3):
        y = 257 + 105 * j
        box(L, y, R - L, 19, light, 0, light)
        field(L + 9, y + 13, R - L - 18, tx("Тип", "Type") + f"  0{j + 1}")
        ruled(L, y + 38, R - L, 3, 19)
        field(L, y + 94, R - L, tx("Тази година чака", "This year they’re waiting for"))
    t(L, 598, tx("Сцена  /  Автобусът не идва", "Scene  /  The bus never comes"), 18, "t")
    t(
        L,
        617,
        tx(
            "Кой тръгва пеша, кой заговаря другите, кой звъни и кой остава докрай?",
            "Who walks off, who starts a conversation, who makes a call and who stays to the end?",
        ),
        10.4,
        "b",
        accent,
    )
    ruled(L, 640, R - L, 4, 20)
    field(
        L,
        724,
        R - L,
        tx("Според човек, който ме е виждал да чакам, аз съм", "Someone who’s seen me wait says I’m the"),
    )


def wish_page():
    line(L, 225, R, 225)
    label(L, 248, tx("Днес тези шест думи почиват", "These six words have the day off"))
    t(R, 248, tx("Във всичките си форми.", "All forms, even “happy”."), 10, "r", gray, "r")
    words = tx(
        ["здраве", "щастие", "късмет", "любов", "успех", "мечти"],
        ["health", "happiness", "luck", "love", "success", "dreams"],
    )
    for j, s in enumerate(words):
        x = L + (j + 0.5) * (R - L) / 6
        w = t(x, 276, s, 15.2, "t", gray, "c")
        line(x - w / 2 - 3, 273, x + w / 2 + 3, 270, gold, 1)
    field(L, 309, R - L, tx("Нещо, което важи само за този човек", "One detail that could only be about them"))
    field(L, 343, 186, tx("Липсваше ми", "I missed"))
    field(L + 210, 343, R - L - 210, tx("Вместо това написах", "I wrote instead"))
    t(
        L,
        376,
        tx(
            "Кажи го като на маса. Опитай без „желая ти“ и „нека“.",
            "Say it as you would over dinner. Try leaving out “I wish you” and “May you”.",
        ),
        10.7,
        "b",
        accent,
    )
    field(L, 409, R - L, tx("Как реагира човекът", "How they reacted"))
    label(M, 447, tx("Изрежи по пунктира", "Cut along the dotted line"), "c", gray, 8)
    x = L + 14
    w = R - L - 28
    c.saveState()
    c.setDash([3, 3])
    box(x, 459, w, 262, hair, 0.75)
    c.restoreState()
    box(x + 9, 468, w - 18, 244, accent, 1.05)
    box(x + 13, 472, w - 26, 236, accent, 0.45)
    at(x + w - 56, 505, 7, 1.2)
    stamp_art()
    done()
    field(x + 34, 515, w - 162, tx("За", "To"))
    ruled(x + 34, 552, w - 68, 5, 24)
    field(x + w - 192, 685, 158, tx("От", "From"))
    for j in range(3):
        star(x + 41 + j * 14, 680, 5 if j == 1 else 3, gold if j == 1 else accent)


def closeup_page():
    line(L, 225, R, 225)
    t(
        L,
        249,
        tx(
            "Подскажи само веднъж с посока, например „по-ниско“. После сменете ролите.",
            "One hint per turn, just a direction from the seeker’s point of view. Then swap roles.",
        ),
        10.7,
        "b",
        accent,
    )
    t(
        L,
        271,
        tx(
            "По точка за верен детайл и за същия наклон на ръбовете. Скицирайте двата кадъра.",
            "One point for the detail, one for matching the angle of the edges. Sketch both shots.",
        ),
        10.4,
        "r",
        gray,
    )
    for i in range(2):
        y = 302 + i * 188
        field(L, y, 268, f"0{i + 1}  /  " + tx("Кой търси", "Seeker"))
        field(L + 292, y, R - L - 292, tx("Подсказка", "Hint"))
        for j, title in enumerate(tx(["Образец", "Втори кадър"], ["Original", "Second shot"])):
            x = L + j * (M - L + 9)
            w = M - L - 9
            box(x, y + 15, w, 105, hair, 0.6)
            for dx, sx in [(6, 1), (w - 6, -1)]:
                for dy, sy in [(21, 1), (114, -1)]:
                    line(x + dx, y + dy, x + dx + sx * 12, y + dy, accent, 1.2)
                    line(x + dx, y + dy, x + dx, y + dy + sy * 12, accent, 1.2)
            label(x + w / 2, y + 138, title, "c")
        check(L, y + 161, tx("Детайл  +1", "Detail  +1"))
        check(L + 133, y + 161, tx("Ъгъл  +1", "Angle  +1"))
        field(R - 112, y + 161, 78, tx("Точки", "Score"))
        t(R, y + 161, tx("от 2", "of 2"), 10, "b", accent, "r")
    prompt(tx("Коя дребна следа издаде мястото?", "Which tiny clue gave the spot away?"), 678)


def choice_page():
    line(L, 225, R, 225)
    label(L, 249, tx("Какво оставих на друг", "Decisions I handed over"))
    t(R, 249, tx("Храна, посока, песен…", "A meal, a turn, a song…"), 10, "r", gray, "r")
    box(L, 263, R - L, 25, light, 0, light)
    for x, s in zip(
        [L + 9, L + 155, L + 354],
        tx(["Въпросът", "Чуждият избор", "Моят избор"], ["My question", "Their choice", "I’d have picked"]),
    ):
        label(x, 279, s)
    for x in [L + 145, L + 344]:
        line(x, 263, x, 468, hair, 0.55)
    ruled(L, 318, R - L, 6, 30)
    label(L, 503, tx("Вечерна равносметка", "Looking back tonight"))
    t(L, 533, tx("Кое никога не би избрал сам?", "What would you never have picked yourself?"), 17.4, "t")
    ruled(L, 560, R - L, 2, 24)
    t(L, 617, tx("Как се оказа?", "How did it turn out?"), 11, "b", accent)
    for j, s in enumerate(
        tx(["По-добре", "По-интересно", "Веднъж ми стига"], ["Better", "More interesting", "Once was enough"])
    ):
        check(L + 148 + j * 123, 616, s)
    prompt(tx("Кое решение най-трудно остави на друг?", "Which decision was hardest to hand over?"), 666)


def recipient_page():
    line(L, 225, R, 225)
    field(L, 249, 307, tx("Подаръкът", "The gift"))
    field(L + 329, 249, R - L - 329, tx("Брой хора без покупка", "Left empty-handed"))
    label(L, 281, tx("01   Портрет в три изречения", "01   A portrait in three sentences"))
    t(
        L,
        302,
        tx(
            "На колко години е? Какъв е на купувача? Какво обича?",
            "How old are they? How do they know the shopper? What do they love?",
        ),
        10.5,
        "r",
        gray,
    )
    ruled(L, 328, R - L, 3, 23)
    label(L, 405, tx("02   Момент на колебание", "02   A moment’s hesitation"))
    field(L, 434, R - L, tx("Какво се върна на рафта", "Back on the shelf"))
    field(L, 462, R - L, tx("Защо не му подхожда", "Why it wasn’t quite right"))
    label(L, 493, tx("03   Първите думи при отварянето", "03   The first words as the wrapping comes off"))
    poly([(L, 507), (R - 29, 507), (R, 540), (R - 29, 573), (L, 573)], accent, 0.9, white)
    circ(R - 25, 540, 5, gold, 1, light)
    ruled(L + 14, 535, R - L - 65, 2, 23)
    t(L, 606, tx("Кое го издаде?", "What gave them away?"), 10.6, "b", accent)
    for j, s in enumerate(
        tx(["Подаръкът", "Цената", "Колебанието"], ["The gift", "The price", "The hesitation"])
    ):
        check(L + 154 + j * 128, 605, s)
    field(L, 638, R - L, tx("Кой да избере подарък за мен", "Who I’d like to pick my present"))
    prompt(
        tx(
            "Какво би отгатнал непознат по подаръка, който избираш ти?",
            "What could a stranger tell about someone from your gift to them?",
        ),
        673,
    )


def anchor_art():
    # A paper boat drifts away from a heavy anchor.
    for j in range(2):
        for i in range(5 - j):
            x = -54 + i * 22 + j * 11
            y = 34 + j * 7
            curve(x, y, x + 8, y + 7, x + 15, y - 7, x + 22, y, accent, 0.8)
    at(-23, -5, 9)
    circ(0, -29, 9, accent, 1.4, white)
    circ(0, -29, 5, gold, 1)
    box(-3, -20, 6, 47, accent, 1.1, light, 2)
    box(-19, -14, 38, 5, accent, 1.1, white, 2)
    for side in (-1, 1):
        curve(0, 29, side * 12, 22, side * 19, 29, side * 27, 6, accent, 2)
        curve(0, 23, side * 9, 19, side * 18, 23, side * 24, 5, accent, 1)
        poly([(side * 32, 12), (side * 27, -1), (side * 16, 9), (side * 25, 7)], accent, 1, light)
    done()
    at(33, 16, -7, 0.89)
    poly([(-30, -9), (-14, 12), (14, 12), (30, -9), (0, -2)], accent, 1.25, white)
    poly([(-14, 12), (0, -25), (14, 12)], accent, 1, light)
    line(0, -24, 0, 11)
    line(0, -24, 0, -36, accent, 1.1)
    poly([(0, -36), (14, -32), (0, -28)], gold, 0.7, gold)
    done()
    sparkle(9, -31)
    star(52, -24, 4)
    star(-53, -10, 3, gold)


def phonograph_art():
    oval(0, 39, 49, 5, light, 0, light)
    curve(15, 9, 37, 8, 47, 5, 37, -13, accent, 5)
    curve(15, 9, 37, 8, 47, 5, 37, -13, white, 2.4)
    for x in [-30, 18]:
        box(x, 31, 9, 7, accent, 1, light, 2)
    box(-38, 11, 72, 22, accent, 1.2, white, 1)
    box(-41, 9, 78, 5, accent, 1, light, 1)
    box(-33, 17, 62, 13, accent, 0.7, light, 1)
    box(-13, 19, 22, 9, gold, 0.75, white, 1)
    for x in [-26, 21]:
        dot(x, 23, 1.8, gold)
    oval(-7, 8, 28, 4, accent, 1, white)
    oval(-7, 7, 21, 2.6, accent, 0.8, light)
    dot(-7, 6, 2, gold)
    line(34, 22, 46, 22)
    line(46, 22, 46, 30)
    box(42, 29, 12, 4, accent, 1, light, 2)
    # Flared horn
    curve(40, -8, 32, -35, 7, -24, -10, -47, accent, 1.5)
    curve(34, -5, 21, -18, -9, 6, -27, -4, accent, 1.5)
    for j in range(3):
        curve(36, -9, 21, -25 + j * 5, 7, -14 + j * 3, -16, -35 + j * 13, accent, 0.7)
    at(-18, -25, 24)
    oval(0, 0, 19, 24, accent, 1.3, light)
    oval(0, 0, 15, 20, accent, 0.8, white)
    for i in range(8):
        a = i * pi / 4
        line(6, -1, 15 * cos(a), 20 * sin(a), accent, 0.55)
    oval(6, -1, 5, 8, accent, 1, light)
    done()
    for i in range(3):
        x = -41 - 6 * i
        curve(x, -21 - i * 4, x - 5 - i, -15, x - 3 - i, -10, x + 3, -6 + i * 3, gold, 1)
    sparkle(34, -32)
    star(51, -11, 4)


def conversation_art():
    oval(0, 36, 55, 6, light, 0, light)
    for x, side in [(-23, -1), (23, 1)]:
        at(x, 15, 0, 1 if side < 0 else 0.86)
        oval(0, 15, 23, 4, accent, 1, white)
        curve(16 * side, -8, 33 * side, -15, 29 * side, 7, 11 * side, 7, accent, 1.6)
        poly([(-17, -10), (17, -10), (11, 12), (-11, 12)], accent, 1.15, white)
        oval(0, -10, 17, 3.8, accent, 1, light)
        oval(0, -9, 13, 2, gold, 0.7, white)
        for k in range(3):
            star(-7 + k * 7, 2, 2.5, gold)
        done()
    for x, y, side in [(-20, -31, -1), (21, -24, 1)]:
        box(x - 20, y - 14, 40, 28, accent, 1.15, white, 9)
        poly(
            [(x + side * 3, y + 14), (x + side * 13, y + 23), (x + side * 11, y + 14)],
            accent,
            1.15,
            white,
            False,
        )
        line(x + side * 4, y + 14, x + side * 10, y + 14, white, 1.5)
        if side < 0:
            t(x, y + 8, "?", 24, "t", accent, "c")
        else:
            for i in [-1, 0, 1]:
                dot(x + i * 7, y, 1.8, gold)
    sparkle(44, -35)
    star(-49, -12, 5, gold)


def diary_art():
    oval(0, 40, 49, 5, light, 0, light)
    at(-5, 0, -10)
    box(-33, -39, 65, 75, accent, 1.2, light, 5)
    box(-32, -37, 63, 70, accent, 0.85, white, 4)
    line(-20, 30, 30, 30, accent, 0.6)
    box(-33, -42, 65, 69, accent, 1.35, white, 4)
    box(-33, -42, 10, 69, accent, 1, light, 4)
    for y in range(-35, 25, 6):
        line(-30, y, -26, y, gold, 0.8)
    box(-13, -30, 35, 19, accent, 0.8, light, 2)
    for x in [-3, 4, 11]:
        dot(x, -20, 1.35)
    poly([(-16, 31), (-16, 47), (-12, 43), (-8, 47), (-8, 31)], gold, 0.9, white)
    box(12, 1, 22, 9, accent, 1, light, 2)
    at(14, 6, 9)
    curve(-7, -3, -9, -24, 9, -24, 7, -3, gold, 2.6)
    box(-11, -5, 22, 19, accent, 1.15, white, 3)
    dot(0, 2, 2.2)
    line(0, 2, 0, 8, accent, 2)
    done()
    done()
    sparkle(-51, -17)
    star(45, -25, 5.5, gold)
    star(52, -14, 3)


def homeward_art():
    # A winding street, a pharmacy and the last house on the walk.
    curve(-52, 39, -50, 20, 47, 23, 0, 3, accent, 1.25)
    curve(-15, 39, -10, 27, 60, 21, 8, 3, accent, 1.25)
    for j in range(6):
        x = -31 + 8 * j
        line(x, 36 - 11 * sin(j * 0.26), x + 4, 36 - 11 * sin((j + 0.5) * 0.26), gold, 1.2)
    house(-10, 4, 32, 28)
    box(9, -37, 6, 9, accent, 0.9, white)
    curve(12, -40, 20, -42, 18, -48, 29, -46, accent, 0.8)
    for x, y in [(31, 2), (47, 15), (-20, 6)]:
        line(x, y, x, y - 13, accent, 1.2)
        oval(x, y - 17, 5, 10, accent, 0.85, light)
        line(x, y - 8, x, y - 18, accent, 0.7)
        line(x - 5, y, x + 5, y)
    box(-56, -6, 26, 24, accent, 1, white)
    box(-58, -10, 30, 5, accent, 1, light, 1)
    box(-49, 1, 12, 17, accent, 0.9, light)
    line(-43, 2, -43, 18)
    line(-43, -10, -43, -19)
    circ(-43, -25, 10, accent, 1, white)
    line(-43, -30, -43, -20, accent, 3.6)
    line(-48, -25, -38, -25, accent, 3.6)
    sparkle(41, -27)
    star(-23, -36, 4, gold)
    line(-57, 39, -9, 39)
    for j in range(3):
        line(29 + 6 * j, 35, 32 + 6 * j, 30 - j, accent, 0.9)


def anchor_page():
    line(L, 225, R, 225)
    for j, title in enumerate(tx(["Котвата", "Скитникът"], ["The anchor", "The wanderer"])):
        x = L if not j else M + 14
        w = M - L - 14
        t(x, 259, title, 21, "t", accent)
        t(
            x,
            281,
            tx(
                ["Една дума, пак и пак.", "Няколко имена за едно и също."],
                ["One word, over and over.", "Several names for the same thing."],
            )[j],
            10.6,
            "r",
            gray,
        )
        if not j:
            box(x, 302, w, 40, accent, 0.8, light, 4)
            field(x, 374, w, tx("Колко пъти я чух", "Times I heard it"))
        else:
            for n in range(3):
                y = 313 + n * 31
                circ(x + 9, y - 2, 9, light, 0, light)
                t(x + 9, y + 1, str(n + 1), 9, "b", accent, "c")
                ruled(x + 26, y + 1, w - 26)
        label(x, 414, tx("Какво значи според мен", "My guess at the meaning"))
        ruled(x, 441, w, 3, 24)
        label(x, 527, tx("Ако ти се отвори случай", "If you get the chance"))
        t(
            x,
            550,
            tx(
                ["Върни думата в свой въпрос.", "Попитай „Какво имаш предвид?“"],
                ["Use their word in a question.", "Ask “What do you mean by that?”"],
            )[j],
            11,
            "b",
            accent,
            limit=w,
        )
        label(x, 583, tx("Какво разбрах след това", "What I learnt afterwards"))
        ruled(x, 610, w, 2, 24)
    line(M, 242, M, 643, hair, 0.6, [2, 3])
    prompt(
        tx(
            "Кое ти каза повече за човека – котвата или скитникът?",
            "Which told you more about them, the anchor or the wanderer?",
        ),
        674,
    )


def sound_hunt_page():
    line(L, 225, R, 225)
    field(L, 254, 296, tx("Място", "Place"))
    field(M + 61, 254, R - M - 61, tx("Брой звуци", "Sound count"))
    label(L, 291, tx("01   Със затворени очи", "01   Eyes closed"))
    t(L, 318, tx("Как би го имитирал?", "What does your mystery sound like?"), 18, "t")
    t(
        L,
        339,
        tx(
            "Запомни ритъма му. Щом отвориш очи, запиши звука със срички или го нарисувай.",
            "Hold it in your head. Once you open your eyes, spell it out or draw it here.",
        ),
        10.6,
        "r",
        gray,
    )
    box(L, 354, R - L, 114, accent, 0.8, None, 5)
    for j in range(1, 4):
        line(L + 12, 354 + j * 28, R - 12, 354 + j * 28, hair, 0.5, [1, 3])
    for i, desc in enumerate(
        tx(
            ["Постоянен", "Повтаря се", "Само веднъж", "Друг ритъм"],
            ["Continuous", "Repeating", "Just once", "Another rhythm"],
        )
    ):
        check(L + i * 131, 492, desc)
    label(L, 532, tx("02   С отворени очи", "02   Eyes open"))
    field(L, 567, R - L, tx("Къде потърсих първо", "Where I looked first"))
    field(L, 603, R - L, tx("Какво открих", "What I found"))
    check(L, 635, tx("Открих източника", "Found the source"))
    check(M, 635, tx("Звукът си остана загадка", "Still a mystery"))
    prompt(tx("От колко време този звук е тук?", "How long has that sound been here?"), 675)


def questions_page():
    line(L, 225, R, 225)
    for j, (title, rule) in enumerate(
        tx(
            [
                ("Пет минути", "Задавай само въпроси. Запази разказите и съветите за после."),
                ("Нишката", "Във всеки въпрос включи дума от последното изречение на другия."),
                ("Без „защо“", "Задавай въпроси, на които „да“ или „не“ не стига за отговор."),
            ],
            [
                ("Five minutes", "Just ask questions. Save your stories and advice for later."),
                ("The thread", "Borrow a word from their last sentence for each new question."),
                ("No “why”", "Ask questions that need more than a yes or a no."),
            ],
        )
    ):
        y = 248 + j * 29
        label(L, y, f"0{j + 1}   " + title)
        t(L + 135, y, rule, 10.4, "r", ink, limit=R - L - 135)
    box(L, 325, R - L, 37, light, 0, light, 3)
    field(L + 12, 348, 280, tx("Брой въпроси преди „А ти?“", "Questions before “What about you?”"))
    check(L + 322, 348, tx("Не чух „А ти?“", "They never asked"))
    label(L, 395, tx("Кой въпрос отвори разговора", "The question that opened things up"))
    field(L, 427, 131, tx("Думата", "Word"))
    line(L + 145, 425, L + 166, 425)
    poly([(L + 161, 421), (L + 166, 425), (L + 161, 429)], close=False)
    field(L + 182, 427, R - L - 182, tx("Въпросът", "Question"))
    ruled(L, 455, R - L)
    t(
        L,
        491,
        tx(
            "Накрая обобщи чутото с едно изречение. Попитай дали си разбрал правилно.",
            "Sum up what you heard in one sentence, then ask if you got it right.",
        ),
        10.9,
        "b",
        accent,
    )
    ruled(L, 518, R - L, 2, 24)
    t(L, 583, tx("Какво научи за човека насреща?", "What did you learn about them?"), 17.4, "t")
    ruled(L, 611, R - L, 2, 24)
    prompt(
        tx("Кога най-много ти се прииска да кажеш „И аз!“?", "When were you most tempted to say “Me too!”?"),
        675,
    )


def unsaid_page():
    line(L, 225, R, 225)
    for j, y in enumerate([256, 461, 561]):
        for n in range(3):
            dot(L + 4 + n * 10, y - 4, 2.4, accent if j == n else hair)
        label(L + 40, y, tx("Момент", "Moment") + f"  0{j + 1}")
        field(M - 22, y, R - M + 22, tx("Моята догадка в една дума", "My one-word guess"))
        ruled(L, y + 29, R - L, 2, 25)
        if not j:
            t(
                L,
                347,
                tx(
                    "Пауза, смяна на темата, неочаквана усмивка…",
                    "A pause, a change of subject, a smile out of place…",
                ),
                16,
                "t",
                gray,
            )
            t(
                L,
                372,
                tx(
                    "Опиши какво забеляза. Запази тези бележки за себе си.",
                    "Write down what you noticed. Keep these notes to yourself.",
                ),
                10.7,
                "r",
                gray,
            )
    mid = H / 2
    for a, b in [(L, M - 100), (M + 100, R)]:
        line(a, mid, b, mid, hair, 0.65, [3, 3])
    label(M, mid + 3, tx("Сгъни с текста навътре", "Fold with the writing inside"), "c", gray, 8)
    prompt(tx("А ти остави ли нещо неизречено днес?", "Was there something you left unsaid today?"), 665)


def homeward_page():
    line(L, 225, R, 225)
    field(L, 253, R - L, tx("Непознатата улица", "The unfamiliar street"))
    label(
        L,
        289,
        tx("Три неща, които бих пропуснал по стария път", "Three things I’d have missed on my usual route"),
    )
    # Three stops on a winding route, each with a small sketch and a caption.
    for i in range(2):
        y = 354 + 103 * i
        dx = 27 if i == 0 else -27
        curve(L + 24, y + 12, L + 24 + dx, y + 38, L + 24 + dx, y + 65, L + 24, y + 91, accent, 1)
    for j in range(3):
        y = 354 + 103 * j
        circ(L + 24, y, 12, accent, 0.8, light)
        t(L + 24, y + 4, str(j + 1), 11, "b", accent, "c")
        box(L + 62, y - 40, 114, 80, hair, 0.75, None, 4)
        field(L + 196, y - 23, R - L - 196, tx("Къде", "Where"))
        ruled(L + 196, y + 7, R - L - 196, 2, 25)
    label(L, 638, tx("Как намерих пътя", "What helped me find my way"))
    for j, word in enumerate(
        tx(
            ["Слънцето", "Сграда", "Попитах някого", "Друго"],
            ["The sun", "A building", "I asked someone", "Something else"],
        )
    ):
        check(L + j * 132, 663, word)
    field(
        L,
        711,
        R - L,
        tx(
            "Колко пъти ми се прииска да се върна на стария път?",
            "How many times did I want to go back to my usual route?",
        ),
    )


# Each entry keeps both languages, the path and the two drawing functions together.
# The list order also sets the printed sheet number.
more = [
    (
        "akustichna-kartografia",
        0,
        ["Акустична картография", "A Map Made of Sound"],
        ["10 минути", "10 minutes"],
        [
            [
                "Седни на обичайното си място. Затвори очи за две минути.",
                "Отбележи в кръга откъде идват два звука. Смени мястото",
                "и още две минути се вслушвай в единия от тях.",
            ],
            [
                "Sit in your usual spot. Close your eyes for two minutes. Mark",
                "where two sounds come from on the first diagram. Move",
                "to a new spot and listen for one of them for two more minutes.",
            ],
        ],
        ["Хладилникът си тананика, когато си мисли, че е сам.", "The fridge hums when it thinks it’s alone."],
        sound_art,
        sound_page,
    ),
    (
        "chuzhdo-zanimanie",
        2,
        ["Чуждо занимание", "Somebody Else’s Job"],
        ["20-30 минути", "20-30 minutes"],
        [
            [
                "За 15 минути стани пощальон, брокер или инспектор по",
                "пейките. Огледай улицата си. Напиши доклад от 3 до 5",
                "изречения на езика на занаята. Повтори с още два занаята.",
            ],
            [
                "Spend 15 minutes as a postie, estate agent or park bench",
                "inspector. Walk down your street. Write a report in three to",
                "five sentences using the lingo of the job. Try two more jobs.",
            ],
        ],
        [
            "Пейката отказа коментар. Гълъбът поиска да остане анонимен.",
            "The bench declined to comment. The pigeon asked to remain anonymous.",
        ],
        bench_art,
        job_page,
    ),
    (
        "razkaz-v-chuzhdi-asotsiatsii",
        3,
        ["Разказ в чужди асоциации", "A Story in Borrowed Words"],
        ["15 минути • по двойки", "15 minutes • in pairs"],
        [
            [
                "Играйте четири рунда. Всеки казва дума и получава от",
                "другия една дума като асоциация. За пет минути напиши",
                "разказ от 150 до 200 думи с четирите получени отговора.",
            ],
            [
                "Play four rounds. Each of you says a word and gets a one-word",
                "association in reply. Take five minutes to write a story of",
                "150 to 200 words using all four replies you received.",
            ],
        ],
        [
            "Ако героите откажат да си тръгнат, обърни листа.",
            "If your characters refuse to leave, turn the page over.",
        ],
        story_art,
        story_page,
    ),
    (
        "predi-praga",
        1,
        ["Преди прага", "On the Threshold"],
        ["половин ден", "half a day"],
        [
            [
                "Спри пред вратата на непознато място. Колко души има",
                "вътре? Кой цвят преобладава? На какво мирише? Запиши",
                "догадките си и влез да провериш. Опитай на три места.",
            ],
            [
                "Stop at a door you’ve never walked through. How many people",
                "are inside? Which colour stands out? What does it smell like?",
                "Write down your guesses, then go in and check. Try three places.",
            ],
        ],
        [
            "Ако пише „Пекарна“, поне се постарай с цвета.",
            "If the sign says “Bakery”, at least make an effort with the colour.",
        ],
        door_art,
        door_page,
    ),
    (
        "den-na-lyavata-raka",
        2,
        ["Ден на лявата ръка", "Left-Hand Day"],
        ["един ден", "one day"],
        [
            [
                "Днес върши дребните неща с другата ръка. Напиши с нея",
                "едно изречение сутринта и същото вечерта. Сравни ги.",
                "При ножове, горещ котлон и колело действай както винаги.",
            ],
            [
                "Use your other hand for little things today. Write a sentence",
                "with it this morning and copy it tonight. Compare the two.",
                "Skip the experiment when cooking, cutting or cycling.",
            ],
        ],
        [
            "Ако не разчиташ сутрешния си почерк, прерисувай го.",
            "If you can’t read your morning handwriting, trace it.",
        ],
        tea_art,
        hand_page,
    ),
    (
        "gradat-igrae-vav-film-ti-si-rezhisyora",
        0,
        ["Градът играе във филм. Ти си режисьорът.", "Your City Stars in a Film. You Direct."],
        ["един ден • с камера", "one day • with a camera"],
        [
            [
                "Избери филм и запиши две негови отличителни черти.",
                "Потърси по пътя си нови сцени в същия дух. Снимай и",
                "поне едно място, което досега само си подминавал.",
            ],
            [
                "Pick a film and write down two things that give it its look.",
                "Find new scenes on your route that could belong in that film.",
                "Photograph at least one spot you usually walk straight past.",
            ],
        ],
        ["В надписите спомени и човека, който премести кофата.", "Remember to credit whoever moved the bin."],
        cinema_art,
        film_page,
    ),
    (
        "tipologia-na-chakaneto",
        0,
        ["Типология на чакането", "A Field Guide to Waiting"],
        ["20–30 минути", "20–30 minutes"],
        [
            [
                "За десет минути на спирка, на опашка или в чакалня",
                "открий три типа чакащи. Дай им имена, измисли им",
                "истории и реши какво чака всеки от тях тази година.",
            ],
            [
                "Spend ten minutes at a bus stop, in a queue or in a waiting",
                "room. Spot three types of people waiting. Name them, invent",
                "their stories and imagine what each is waiting for this year.",
            ],
        ],
        ["Автобусът дойде навреме и провали сцената.", "The bus turned up just as the plot was going places."],
        bus_art,
        waiting_page,
    ),
    (
        "pozhelanie-bez-klisheta",
        3,
        ["Пожелание без клишета", "A Wish Without the Clichés"],
        ["15–20 минути", "15–20 minutes"],
        [
            [
                "Избери един човек. Напиши му празнично пожелание",
                "в две-три изречения без шестте думи по-долу. Кажи му",
                "го още днес или му подари картичката.",
            ],
            [
                "Write someone a greeting in two or three sentences.",
                "Skip the six words below. Include something only they’d",
                "recognise. Say it today or give them the card.",
            ],
        ],
        ["„И всичко останало“ се води контрабанда.", "“And all the rest” counts as smuggling."],
        wish_art,
        wish_page,
    ),
    (
        "kadar-pod-prikritie",
        0,
        ["Кадър под прикритие", "Undercover Close-Up"],
        ["10–15 минути • двама", "10–15 minutes • two players"],
        [
            [
                "Докато другият не гледа, снимай отблизо детайл в стаята.",
                "Остави следа в кадъра. Не мести нищо. Покажи снимката.",
                "Другият има три минути да я повтори от същия ъгъл.",
            ],
            [
                "While your partner looks away, take a close-up of something",
                "in the room. Include a clue. Leave everything in place. Show",
                "the photo. They have three minutes to recreate the shot.",
            ],
        ],
        ["„По-наляво“ е подсказка. „Другото ляво“ е втора.", "“Left” is one hint. “Your other left” is two."],
        camera_art,
        closeup_page,
    ),
    (
        "chuzhd-izbor",
        2,
        ["Чужд избор", "You Choose for Me"],
        ["един ден", "one day"],
        [
            [
                "За всяко дребно решение днес попитай човека до теб.",
                "Ако предложението е разумно, опитай го. Без обяснения",
                "и пазарлъци. Вечерта сравни изборите ви.",
            ],
            [
                "Let the person beside you make today’s little decisions.",
                "If their suggestion is reasonable, go with it. No explanations,",
                "no bargaining. Compare your choices tonight.",
            ],
        ],
        [
            "При отговор „Все ми е едно“ решението се връща на подателя.",
            "“I don’t mind” sends the decision straight back to you.",
        ],
        crossroads_art,
        choice_page,
    ),
    (
        "nevidimiyat-poluchatel",
        0,
        ["Невидимият получател", "The Invisible Recipient"],
        ["20–30 минути", "20–30 minutes"],
        [
            [
                "Прекарай десет минути там, където се избират подаръци.",
                "Избери един купувач. По това, което държи в ръце,",
                "си представи човека, който ще го разопакова.",
            ],
            [
                "Spend ten minutes somewhere people are choosing presents.",
                "Pick one shopper. Look at what they’re holding and imagine",
                "the person who’ll unwrap it.",
            ],
        ],
        [
            "Ако догадката е грешна, пазиш ли касовата бележка?",
            "Keep the receipt for your theory, just in case.",
        ],
        gift_art,
        recipient_page,
    ),
    (
        "kotva-i-skitnik",
        3,
        ["Котва и скитник", "The Anchor and the Wanderer"],
        ["един разговор", "one conversation"],
        [
            [
                "Коя дума събеседникът ти повтаря най-често? Тя е",
                "котвата. А кое нещо нарича с две или три различни",
                "имена? Това е скитникът. Потърси и двете в един разговор.",
            ],
            [
                "In one conversation today, listen for the word the other",
                "person uses most. That’s the anchor. For the wanderer, find",
                "one thing they call by two or three different names.",
            ],
        ],
        [
            "Ако котвата е „такова“, очаква те дълго плаване.",
            "If the anchor is “you know”, you may be at sea for a while.",
        ],
        anchor_art,
        anchor_page,
    ),
    (
        "zvuk-bez-ime",
        0,
        ["Звук без име", "A Sound Without a Name"],
        ["10 минути", "10 minutes"],
        [
            [
                "Седни на познато място. Затвори очи за десет минути",
                "и брой различните звуци. Избери един, за който не знаеш",
                "откъде идва. Отвори очи и го потърси.",
            ],
            [
                "Sit somewhere familiar. Close your eyes for ten minutes",
                "and count the different sounds you hear. Pick one you can’t",
                "place. Open your eyes and track it down.",
            ],
        ],
        [
            "Ако скърцането те следва от стая в стая, провери чехлите.",
            "If the squeak follows you from room to room, check your slippers.",
        ],
        phonograph_art,
        sound_hunt_page,
    ),
    (
        "razgovor-bez-chernova",
        3,
        ["Разговор без чернова", "An Unscripted Conversation"],
        ["15–20 минути", "15–20 minutes"],
        [
            [
                "В един разговор днес остави другия да разказва.",
                "Всеки следващ въпрос се ражда от чутото. Прочети",
                "трите правила сега, а листа попълни след разговора.",
            ],
            [
                "Let someone else do the storytelling today. Build each",
                "question from what you hear. Read the three rules now",
                "and fill in the sheet after the conversation.",
            ],
        ],
        ["„И аз, ама при мен беше друго“ също се брои.", "“Me too, only mine was different” still counts."],
        conversation_art,
        questions_page,
    ),
    (
        "nekazanoto",
        1,
        ["Неказаното", "Left Unsaid"],
        ["един ден", "one day"],
        [
            [
                "Днес слушай внимателно, без да разпитваш. Запиши три",
                "момента, в които усети, че нещо остана неизречено.",
                "За всеки от тях предположи с една дума какво беше то.",
            ],
            [
                "Listen closely today without asking anyone to explain.",
                "Note three moments when you sensed something went",
                "unsaid. For each one, guess what it was in a single word.",
            ],
        ],
        ["И празният ред понякога казва достатъчно.", "Sometimes a blank line says enough."],
        diary_art,
        unsaid_page,
    ),
    (
        "nov-pat-kam-vkashti",
        2,
        ["Нов път към вкъщи", "A New Way Home"],
        ["един час", "one hour"],
        [
            [
                "Прибери се по улица, по която никога не си минавал.",
                "Не отваряй картата на телефона. Ориентирай се по",
                "слънцето, по сградите или попитай някого за посоката.",
            ],
            [
                "Head home along a street you’ve never taken before.",
                "Leave your map app closed. Use the sun, look",
                "for familiar buildings or ask someone for directions.",
            ],
        ],
        [
            "На третото минаване покрай аптеката вече можеш да поздравиш.",
            "The third time you pass the pharmacy, feel free to wave.",
        ],
        homeward_art,
        homeward_page,
    ),
]

palettes = [("#246769", "#E6F1EE"), ("#574283", "#F0ECF8"), ("#52632C", "#F0F2E6"), ("#8A3B12", "#FBEEE3")]
path_indices = [0, 1, 2, 3, 0, 1]
illustrations = [map_art, orb_art, customs_art, words_art, flower_art, watch_art]
layouts = [map_page, predictions, customs, words_page, yellow_page, watch_page]
asides = list(
    zip(
        [
            "Пейката може да се е преместила. Разпитай свидетели.",
            "При три точни прогнози запази плика като доказателство.",
            "Митницата не носи отговорност за задържаните лъжици.",
            "При липса на смисъл си измисли един.",
            "Бананът в чантата ти се брои само ако и той те е изненадал.",
            "„Идвам след пет минути“ вече подлежи на проверка.",
        ],
        [
            "The bench may have moved. Ask around.",
            "Three correct predictions? Keep the envelope as evidence.",
            "Customs accepts no liability for detained spoons.",
            "If you can’t find a meaning, make one up.",
            "The banana in your bag only counts if it surprised you too.",
            "“I’ll be there in five” is now a testable claim.",
        ],
    )
)
for slug, path_index, title, duration, rules, aside, illustration, layout in more:
    slugs.append(slug)
    path_indices.append(path_index)
    names.append(title)
    times.append(duration)
    instructions.append(rules)
    asides.append(aside)
    illustrations.append(illustration)
    layouts.append(layout)


def generate(lang, pages, dest):
    global c, english
    english = int(lang == "en")
    c = canvas.Canvas(str(dest), pagesize=A4, pageCompression=1, lang=lang, invariant=True)
    c.setTitle(tx("Полеви бележки", "Field notes") if len(pages) > 1 else names[pages[0]][english])
    c.setAuthor("Zanimalnik • zanimalnik.com")
    for i in pages:
        c.bookmarkPage(slugs[i])
        c.addOutlineEntry(names[i][english], slugs[i])
        head(i)
        layouts[i]()
        foot(i)
        c.showPage()
    c.save()


# Short invitations for the online edition. The printed sheets carry the full instructions.
blurbs = {
    "kartata-po-pamet": (
        "Нарисувай квартала си по памет. Излез навън и добави с друг цвят пропуснатото.",
        "Draw your neighbourhood from memory. Take a pen in another colour and walk the route to see what’s missing.",
    ),
    "tri-prognozi-za-denya": (
        "Запечатай три предчувствия в плик. Отвори го вечерта, когато денят вече е казал думата си.",
        "Seal three predictions in an envelope. Open it tonight, once the day has had its say.",
    ),
    "mitnitsa-za-predmeti": (
        "Една лъжица минава границата, а друга остава. Открий тайното правило на митничаря.",
        "One spoon crosses the border. Another stays behind. Can you crack the customs officer’s secret rule?",
    ),
    "mnogolikata-duma": (
        "Тръгни по следите на една дума и я улови в колкото можеш повече значения.",
        "Follow a word for a day and catch it in as many different meanings as you can.",
    ),
    "sedem-zhalti-neshta": (
        "Открий седем жълти неща по познат маршрут. Такситата отпадат още на старта.",
        "Spot seven yellow things on a familiar walk. Taxis are out of the running.",
    ),
    "kolko-minuti-do": (
        "Познай колко време ти отнемат пет обичайни задачи. После пусни хронометъра.",
        "Guess how long five everyday tasks will take. Then start the stopwatch.",
    ),
    "akustichna-kartografia": (
        "Смени мястото си в стаята и нарисувай как се местят звуците около теб.",
        "Change seats and map how the sounds in the room move around you.",
    ),
    "chuzhdo-zanimanie": (
        "Огледай една улица през очите на трима специалисти. Търси се и инспектор по пейките.",
        "See one street through three professionals’ eyes. There’s an opening for a bench inspector.",
    ),
    "razkaz-v-chuzhdi-asotsiatsii": (
        "Разменете по четири асоциации и от тях напишете два съвсем различни разказа.",
        "Trade four word associations each and turn them into two very different stories.",
    ),
    "predi-praga": (
        "Колко души има вътре? На какво мирише? Запиши догадките си, преди да отвориш вратата.",
        "How many people are inside? What does it smell like? Jot down your guesses before you open the door.",
    ),
    "den-na-lyavata-raka": (
        "Дай молива на другата си ръка. Сравни сутрешния и вечерния си почерк.",
        "Give your other hand a turn with the pencil. Compare your handwriting at breakfast and bedtime.",
    ),
    "gradat-igrae-vav-film-ti-si-rezhisyora": (
        "Избери филм и заснеми три кадъра от своя град, които биха намерили място в него.",
        "Pick a film and take three photos of your city that could belong in it.",
    ),
    "tipologia-na-chakaneto": (
        "Измисли истории за трима души на спирката. Какво ще стане, ако автобусът не дойде?",
        "Invent stories for three people at the bus stop. What if the bus never comes?",
    ),
    "pozhelanie-bez-klisheta": (
        "Шест думи излизат в почивка. Напиши нещо лично и изрежи картичката от листа.",
        "Six words take the day off. Write a personal greeting and cut out the card.",
    ),
    "kadar-pod-prikritie": (
        "Снимай детайл от стаята. Другият има три минути и една подсказка, за да повтори кадъра.",
        "Take a close-up. Your partner has three minutes and one hint to recreate your shot.",
    ),
    "chuzhd-izbor": (
        "Остави дребните решения на човека до теб. Вечерта виж кое си струва да повториш.",
        "Let someone else make the little decisions. Tonight, decide what you’d do again.",
    ),
    "nevidimiyat-poluchatel": (
        "По подаръка в ръцете на непознат си представи кой ще го отвори и какво ще каже.",
        "Look at the gift in a stranger’s hands. Imagine who will open it and what they’ll say.",
    ),
    "kotva-i-skitnik": (
        "Улови думата, която се връща в разговора, и онова, което всеки път има ново име.",
        "Catch the word that keeps coming back and the thing that keeps changing names.",
    ),
    "zvuk-bez-ime": (
        "Затвори очи на познато място. Можеш ли да откриеш откъде идва онзи странен звук?",
        "Close your eyes somewhere familiar. Can you trace that odd noise to its source?",
    ),
    "razgovor-bez-chernova": (
        "Задавай въпроси с думи от последния отговор. Колко ще успееш да зададеш преди „А ти?“",
        "Borrow words from each answer for your next question. How far can you get before “What about you?”",
    ),
    "nekazanoto": (
        "Забележи три паузи в разговорите си. По една дума за всяка, само за теб.",
        "Notice three pauses in conversation. Write one word for each, just for yourself.",
    ),
    "nov-pat-kam-vkashti": (
        "Прибери се по непозната улица и скицирай три неща, които иначе щеше да пропуснеш.",
        "Walk home down an unfamiliar street and sketch three things you’d otherwise have missed.",
    ),
}


def build():
    out.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(out / "zanimalnik-worksheets.zip", "w", zipfile.ZIP_DEFLATED) as archive:
        for lang in ["bg", "en"]:
            dest = public / lang
            dest.mkdir(parents=True, exist_ok=True)
            generate(lang, range(len(slugs)), out / f"zanimalnik-{lang}.pdf")
            shutil.copyfile(out / f"zanimalnik-{lang}.pdf", public / f"zanimalnik-{lang}.pdf")
            (dest / "thumb").mkdir(exist_ok=True)
            index = {}
            language = int(lang == "en")
            for i, slug in enumerate(slugs):
                index[slug] = {
                    "title": names[i][language],
                    "duration": times[i][language],
                    "path": ["vzor", "orakul", "krivite-pateki", "slovo"][path_indices[i]],
                    "intro": blurbs[slug][language],
                }
                pdf = dest / (slug + ".pdf")
                generate(lang, [i], pdf)
                subprocess.run(
                    ["pdftoppm", "-singlefile", "-scale-to", "1650", "-png", pdf, dest / slug], check=True
                )
                subprocess.run(
                    ["pdftoppm", "-singlefile", "-scale-to", "420", "-png", pdf, dest / "thumb" / slug],
                    check=True,
                )
                archive.write(pdf, f"{lang}/{slug}-{lang}.pdf")
            (root / "resources" / f"worksheets.{lang}.json").write_text(
                json.dumps(index, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
            )


if __name__ == "__main__":
    build()
