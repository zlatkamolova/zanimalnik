"""Build the bilingual A4 sheets locally. Drawing coordinates are in points from the top left.
Each game has its own illustration and handwriting layout, with shared typography, footer and QR.
"""

from pathlib import Path
import math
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
paths.extend([["Слово", "Words"], paths[0], paths[1]])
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
    accent, light = [
        ("#246769", "#E6F1EE"),
        ("#574283", "#F0ECF8"),
        ("#52632C", "#F0F2E6"),
        ("#8A3B12", "#FBEEE3"),
        ("#246769", "#E6F1EE"),
        ("#574283", "#F0ECF8"),
    ][i]
    c.setLineCap(1)
    c.setLineJoin(1)
    # Header
    t(L, 48, tx("Занималник", "Zanimalnik"), 21, "t")
    label(M, 47, tx("Полеви бележки", "Field notes") + "   /   0" + str(i + 1), "c", accent, 9.1, 1.35)
    label(R - 132, 47, tx("Дата", "Date"), k=gray)
    line(R - 95, 49, R, 49, gray, 0.6, [1, 2.1])
    line(L, 62, R, 62, ink, 0.92)
    seal(L + 13, 94, [0, 1, 2, 3, 0, 1][i])
    if i == 3:
        quill(L + 13, 94)
    n = label(L + 35, 97, paths[i][english])
    dot(L + 45 + n, 94, 1.5, gold)
    t(L + 55 + n, 97, times[i][english], 9.5, "b", gray)
    title = names[i][english]
    ts = min(37.8, (355 if i == 5 else 380) / fm.stringWidth(title, "t", 1))
    t(L - 1, 143, title, ts, "t", limit=381)
    for j, s in enumerate(instructions[i][english]):
        t(L, 170 + 16 * j, s, 10.9, "r", ink, limit=367)
    at(486, 136, 0, 1.02)
    [map_art, orb_art, customs_art, words_art, flower_art, watch_art][i]()
    done()


def foot(i):
    line(L, 747, R, 747, ink, 0.82)
    t(L, 772, "zanimalnik.com", 12, "b", accent)
    t(
        L,
        794,
        tx(
            [
                "Пейката може да се е преместила. Разпитай свидетели.",
                "При три точни прогнози запази плика като доказателство.",
                "Митницата не носи отговорност за задържаните лъжици.",
                "При липса на смисъл си измисли един.",
                "Бананът в чантата ти се брои само ако и той те е изненадал.",
                "„Идвам след пет минути“ вече подлежи на проверка.",
            ][i],
            [
                "The bench may have moved. Ask around.",
                "Three correct predictions? Keep the envelope as evidence.",
                "Customs accepts no liability for detained spoons.",
                "If you can’t find a meaning, make one up.",
                "The banana in your bag only counts if it surprised you too.",
                "“I’ll be there in five” is now a testable claim.",
            ][i],
        ),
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
        [map_page, predictions, customs, words_page, yellow_page, watch_page][i]()
        foot(i)
        c.showPage()
    c.save()


def build():
    out.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(out / "zanimalnik-worksheets.zip", "w", zipfile.ZIP_DEFLATED) as archive:
        for lang in ["bg", "en"]:
            dest = public / lang
            dest.mkdir(parents=True, exist_ok=True)
            generate(lang, range(len(slugs)), out / f"zanimalnik-{lang}.pdf")
            for i, slug in enumerate(slugs):
                pdf = dest / (slug + ".pdf")
                generate(lang, [i], pdf)
                subprocess.run(
                    ["pdftoppm", "-singlefile", "-scale-to", "1650", "-png", pdf, dest / slug], check=True
                )
                archive.write(pdf, f"{lang}/{slug}-{lang}.pdf")


if __name__ == "__main__":
    build()
