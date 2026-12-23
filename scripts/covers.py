"""Draws the recitations' covers: img/covers/<id>.jpg, and mihrab.jpg for one without its own.

    mihrab quran catalog > catalog.json
    python3 scripts/covers.py catalog.json <Amiri.ttf> [chrome]

Drawn, and not photographs of the reciters: the arch, a star of each
reciter's own, and the names. The colour is the reading's, or the style's.
"""
import html, json, math, pathlib, sys
from playwright.sync_api import sync_playwright

catalog, font = json.load(open(sys.argv[1])), pathlib.Path(sys.argv[2]).resolve().as_uri()
out = pathlib.Path(__file__).parent.parent / 'img' / 'covers'
SIZE = 800
GROUND = {'Hafs': ('#1f6a51', '#0c3529'), "Shu'bah": ('#7a5a22', '#3c2a0d'), 'Warsh': ('#2a5583', '#112a47'), 'Qalun': ('#7a3550', '#3b1527'),
          'Mujawwad': ('#1d6474', '#0b303a'), 'Muallim': ('#566628', '#283011')}
GOLD = '#ecd9a8'
# Points, how deep, and how many turned over each other: one for each reciter.
STARS = [(8, .77, 1), (12, .72, 1), (6, .58, 2), (16, .82, 1), (8, .55, 2), (10, .62, 1), (5, .5, 2), (12, .5, 1), (7, .66, 1), (24, .86, 1), (5, .62, 1), (9, .6, 2)]
STARS += [(p, d, t) for t, d in ((1, .45), (2, .8), (1, .9), (2, .38)) for p in (6, 8, 10, 7, 12, 9, 5, 16, 11, 14)]


def star(cx, cy, r, points, depth, turns):
    shapes = []
    for t in range(turns):
        at = [(r if i % 2 == 0 else r * depth, math.pi * i / points - math.pi / 2 + t * math.pi / points) for i in range(points * 2)]
        shapes.append('<path d="M' + 'L'.join(f'{cx + q * math.cos(a):.1f} {cy + q * math.sin(a):.1f}' for q, a in at) + 'Z"/>')
    return f'<g fill="none" stroke="{GOLD}" stroke-width="5" stroke-linejoin="round">{"".join(shapes)}</g><circle cx="{cx}" cy="{cy}" r="{r * .2:.1f}" fill="{GOLD}"/>'


def arch(half, top, foot, width, alpha):
    c, spring = SIZE / 2, top + half * .98
    d = f'M{c - half} {foot}V{spring}C{c - half} {spring - half * .55} {c - half * .5} {top + half * .28} {c} {top}C{c + half * .5} {top + half * .28} {c + half} {spring - half * .55} {c + half} {spring}V{foot}'
    return f'<path d="{d}" fill="none" stroke="{GOLD}" stroke-opacity="{alpha}" stroke-width="{width}"/>'


def page(arabic, latin, reading, reading_arabic, ground, mark):
    size = 86 if len(arabic) <= 13 else 74 if len(arabic) <= 18 else 62
    latin_size = 44 if len(latin) <= 20 else 37 if len(latin) <= 25 else 32
    return f'''<!doctype html><meta charset="utf-8"><style>
@font-face{{font-family:A;src:url({font})}}
*{{margin:0;box-sizing:border-box}}body{{width:{SIZE}px;height:{SIZE}px;background:linear-gradient(160deg,{ground[0]},{ground[1]});color:#fff;position:relative;overflow:hidden;text-align:center}}
svg{{position:absolute;inset:0}}div{{position:absolute;left:0;right:0}}
.a{{font:{size}px/1.25 A;top:318px;height:230px;display:flex;align-items:center;justify-content:center;padding:0 178px;direction:rtl;text-wrap:balance}}
.r{{font:38px/1.3 A;top:556px;color:{GOLD};direction:rtl}}
.l{{font:600 {latin_size}px/1.2 A;top:668px}}.s{{font:30px/1.2 A;top:724px;color:{GOLD}}}
</style><svg viewBox="0 0 {SIZE} {SIZE}">{arch(290, 40, 640, 7, .95)}{arch(262, 74, 640, 2.5, .6)}<path d="M80 640H720" stroke="{GOLD}" stroke-width="7"/>{star(400, 232, 74, *mark)}</svg>
<div class="a"><span>{html.escape(arabic.replace("بن ", "بن\u00a0").replace("عبد ", "عبد\u00a0"))}</span></div><div class="r">{html.escape(reading_arabic)}</div><div class="l">{html.escape(latin)}</div><div class="s">{html.escape(reading)}</div>'''


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=sys.argv[3] if len(sys.argv) > 3 else None, args=['--no-sandbox', '--allow-file-access-from-files'])
    tab = browser.new_page(viewport={'width': SIZE, 'height': SIZE})
    out.mkdir(parents=True, exist_ok=True)
    work = out / 'page.html'
    marks, people = {}, {}
    covers = [('mihrab', page('القرآن الكريم', 'The Holy Quran', 'Mihrab', 'محراب', GROUND['Hafs'], STARS[0]))]
    for r in catalog['recitations']:
        person = r['reciter']['id']
        # The star is the reciter's, on every album of theirs.
        mark = people.setdefault(person, STARS[len(people) % len(STARS)])
        covers.append((r['id'], page(r['reciter']['arabicName'], r['reciter']['name'], ' · '.join(['Quran', r['riwayah']['fullName']] + ([r['style']['name']] if r['style'] else [])), r['riwayah']['arabicName'] + (' · ' + r['style']['arabicName'] if r['style'] else ''), GROUND[(r['style'] or r['riwayah'])['name']], mark)))
    for name, body in covers:
        work.write_text(body)
        tab.goto(work.as_uri())
        tab.evaluate('document.fonts.ready')
        tab.screenshot(path=str(out / f'{name}.jpg'), type='jpeg', quality=86)
    work.unlink()
    browser.close()
