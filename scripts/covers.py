"""Draws the recitations' covers: img/covers/<id>.jpg, and mihrab.jpg for one without its own.

    mihrab quran catalog > catalog.json
    python3 scripts/covers.py catalog.json <Amiri.ttf> [chrome]

Drawn, and not photographs of the reciters: the arch, Mihrab's mark in it, and
the names. Every recitation has a colour that is no other's.
"""
import html, json, pathlib, sys
from playwright.sync_api import sync_playwright

catalog, font = json.load(open(sys.argv[1])), pathlib.Path(sys.argv[2]).resolve().as_uri()
out = pathlib.Path(__file__).parent.parent / 'img' / 'covers'
SIZE = 800
GOLD = '#ecd9a8'
# As far apart as sixty colours can be that white and gold are read on, and those next to each other in the app's list
# the most. A new recitation is given one that is not here yet.
COLOURS = {
    'abdulbasit': '#4f6241', 'abdulbasit-mujawwad': '#50255d', 'zahrani': '#3f508f', 'buaijan': '#893a91',
    'juhany': '#4e0212', 'matrood': '#86393f', 'basfar': '#593700', 'sudais': '#1e282b', 'shatri': '#006036',
    'maasaraawi': '#114a6b', 'ajmi': '#565779', 'neana': '#482487', 'alaqimy': '#702843', 'warsh-koshi': '#88520a',
    'hudhaify': '#371b31', 'qalun-hudhaify': '#3e6901', 'shubah-hudhaify': '#0b3b4a', 'suesy': '#474c44',
    'jaber': '#1657af', 'sowaid': '#64399d', 'alili': '#2b167a', 'balilah': '#420049', 'abbad': '#811559',
    'dukhain': '#003614', 'rifai': '#4f2104', 'akhdar': '#653e3f', 'warsh-dosari': '#921c11',
    'dosari-hafs': '#0d2f89', 'mansoori': '#00274c', 'qahtani': '#9b3170', 'tunaiji': '#6f4f8f', 'maher': '#12695c',
    'banna': '#373f1c', 'husary': '#5c0035', 'husary-muallim': '#722b18', 'husary-mujawwad': '#383a9c',
    'husary-qalun': '#a52e49', 'husary-warsh': '#343150', 'salemi': '#2f5c6b', 'alafasy': '#775469',
    'minshawi': '#651d79', 'minshawi-mujawwad': '#001470', 'tablawi': '#564fb4', 'abdulkareem': '#5d4f11',
    'ayyub': '#2e2600', 'jibreel': '#56212f', 'qasim': '#83012e', 'nabil-rifai': '#783c6b', 'qatami': '#44046c',
    'ghamdi': '#323876', 'yassin': '#07618f', 'budair': '#1f4c0a', 'salah-hashim': '#3d3331', 'bukhatir': '#690410',
    'shuraym': '#9b411a', 'wadee-yamani': '#6b5648', 'dosari': '#670058', 'salamah': '#553e6d',
    'warsh-jazaery': '#2b1653',
}
MIHRAB = '#0f4d44'
assert len({*COLOURS.values(), MIHRAB}) == len(COLOURS) + 1, 'two covers of one colour'


def mark(cx, cy, height):
    """Mihrab's mark, as in branding/01_mihrab.svg of the Mihrab app: the niche, and the eight-pointed star in it."""
    scale = height / 600
    square = '<rect x="-72" y="-72" width="144" height="144"'
    return (f'<g fill="{GOLD}" transform="translate({cx} {cy}) scale({scale:.4f}) translate(-512 -512)">'
            '<path fill-rule="evenodd" d="M312 812V460Q312 356 408 292L512 212L616 292Q712 356 712 460V812Z'
            'M360 780V468Q360 380 444 328L512 276L580 328Q664 380 664 468V780Z"/>'
            f'<g transform="translate(512 560)">{square}/>{square} transform="rotate(45)"/></g></g>')


def arch(half, top, foot, width, alpha):
    c, spring = SIZE / 2, top + half * .98
    d = f'M{c - half} {foot}V{spring}C{c - half} {spring - half * .55} {c - half * .5} {top + half * .28} {c} {top}C{c + half * .5} {top + half * .28} {c + half} {spring - half * .55} {c + half} {spring}V{foot}'
    return f'<path d="{d}" fill="none" stroke="{GOLD}" stroke-opacity="{alpha}" stroke-width="{width}"/>'


def page(arabic, latin, reading, reading_arabic, colour):
    size = 86 if len(arabic) <= 13 else 74 if len(arabic) <= 18 else 62
    latin_size = 44 if len(latin) <= 20 else 37 if len(latin) <= 25 else 32
    return f'''<!doctype html><meta charset="utf-8"><style>
@font-face{{font-family:A;src:url({font})}}
*{{margin:0;box-sizing:border-box}}body{{width:{SIZE}px;height:{SIZE}px;background:linear-gradient(160deg,{colour},color-mix(in oklab,{colour},#000 45%));color:#fff;position:relative;overflow:hidden;text-align:center}}
svg{{position:absolute;inset:0}}div{{position:absolute;left:0;right:0}}
.a{{font:{size}px/1.25 A;top:318px;height:230px;display:flex;align-items:center;justify-content:center;padding:0 178px;direction:rtl;text-wrap:balance}}
.r{{font:38px/1.3 A;top:556px;color:{GOLD};direction:rtl}}
.l{{font:600 {latin_size}px/1.2 A;top:668px}}.s{{font:30px/1.2 A;top:724px;color:{GOLD}}}
</style><svg viewBox="0 0 {SIZE} {SIZE}">{arch(290, 40, 640, 7, .95)}{arch(262, 74, 640, 2.5, .6)}<path d="M80 640H720" stroke="{GOLD}" stroke-width="7"/>{mark(400, 226, 172)}</svg>
<div class="a"><span>{html.escape(arabic.replace("بن ", "بن\u00a0").replace("عبد ", "عبد\u00a0"))}</span></div><div class="r">{html.escape(reading_arabic)}</div><div class="l">{html.escape(latin)}</div><div class="s">{html.escape(reading)}</div>'''


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=sys.argv[3] if len(sys.argv) > 3 else None, args=['--no-sandbox', '--allow-file-access-from-files'])
    tab = browser.new_page(viewport={'width': SIZE, 'height': SIZE})
    out.mkdir(parents=True, exist_ok=True)
    work = out / 'page.html'
    covers = [('mihrab', page('القرآن الكريم', 'The Holy Quran', 'Mihrab', 'محراب', MIHRAB))]
    for r in catalog['recitations']:
        covers.append((r['id'], page(r['reciter']['arabicName'], r['reciter']['name'], ' · '.join(['Quran', r['riwayah']['fullName']] + ([r['style']['name']] if r['style'] else [])), r['riwayah']['arabicName'] + (' · ' + r['style']['arabicName'] if r['style'] else ''), COLOURS[r['id']])))
    for name, body in covers:
        work.write_text(body)
        tab.goto(work.as_uri())
        tab.evaluate('document.fonts.ready')
        tab.screenshot(path=str(out / f'{name}.jpg'), type='jpeg', quality=86)
    work.unlink()
    browser.close()
