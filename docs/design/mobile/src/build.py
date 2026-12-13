"""Membuat HTML tiap layar dan ringkasannya, lalu memotretnya dengan Chrome tanpa kepala menjadi PNG (2x)."""
import pathlib
import subprocess
import sys

import kit
import screens

HERE = pathlib.Path(__file__).parent
OUT = HERE.parent
CHROME = 'google-chrome'


def shot(html_file, png, w, h):
    subprocess.run([CHROME, '--headless=new', '--no-sandbox', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=2',
                    f'--window-size={w},{h}', '--virtual-time-budget=4000', f'--screenshot={png}', f'file://{html_file}'],
                   check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


only = sys.argv[1:]
for slug, title, sub, ph in screens.SCREENS:
    if only and slug not in only:
        continue
    f = HERE / f'{slug}.html'
    f.write_text(kit.page(title, title, ph, sub))
    shot(f, OUT / f'{slug}.png', 560, 980)
    print('ok', slug)

if not only:
    cells = ''.join(
        f'<div class="cell"><div class="sc">{kit.icons(ph)}</div><div class="cap">{t}<span>{s}</span></div></div>' for _, t, s, ph in screens.SCREENS)
    css = kit.CSS + '''
    body{background:#ece8e4}
    .sheet-all{width:1860px;padding:70px 80px 60px;background:radial-gradient(1200px 700px at 20% 0%,#f6f3ef,#e4dfd9)}
    .ttl{display:flex;align-items:center;gap:18px;margin-bottom:46px}
    .ttl img{width:52px}.ttl b{font-family:BSC;font-size:40px;font-weight:700}.ttl span{font-size:20px;color:#78716c}
    .grid{display:grid;grid-template-columns:repeat(5,1fr);gap:56px 40px}
    .cell{display:flex;flex-direction:column;align-items:center;gap:22px}
    .sc{width:234px;height:508px}.sc .phone{transform:scale(.6);transform-origin:top left}
    '''
    html = (f'<!doctype html><html lang="id"><head><meta charset="utf-8"><style>{css}</style></head><body><div class="sheet-all">'
            f'<div class="ttl"><img src="logo-mark.png"><div><b>KMS Mobile</b><br><span>Rancangan kelompok 1: karyawan dan teknisi · sembilan layar</span></div></div>'
            f'<div class="grid">{cells}</div></div></body></html>')
    f = HERE / 'ringkasan.html'
    f.write_text(html)
    shot(f, OUT / '00-ringkasan.png', 1860, 1450)
    print('ok ringkasan')
