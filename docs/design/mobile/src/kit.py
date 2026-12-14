"""Komponen bersama desain mobile: CSS, ikon, rangka ponsel, bilah navigasi bawah."""
import re

CSS = r"""
@font-face{font-family:'Barlow';font-weight:400;src:url(fonts/barlow-400.woff2) format('woff2')}
@font-face{font-family:'Barlow';font-weight:500;src:url(fonts/barlow-500.woff2) format('woff2')}
@font-face{font-family:'Barlow';font-weight:600;src:url(fonts/barlow-600.woff2) format('woff2')}
@font-face{font-family:'BSC';font-weight:500;src:url(fonts/bsc-500.woff2) format('woff2')}
@font-face{font-family:'BSC';font-weight:600;src:url(fonts/bsc-600.woff2) format('woff2')}
@font-face{font-family:'BSC';font-weight:700;src:url(fonts/bsc-700.woff2) format('woff2')}
:root{
  --red:#b83336;--red-d:#982a2d;--red-dd:#682427;--red-50:#fdf3f3;--red-100:#fbe6e6;
  --ink:#1c1917;--s7:#44403c;--s6:#57534e;--s5:#78716c;--s4:#a8a29e;--s3:#d6d3d1;--s2:#e7e5e4;--s1:#f5f5f4;
  --bg:#f7f5f3;--card:#fff;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Barlow',system-ui,sans-serif;color:var(--ink);background:#e9e5e1;-webkit-font-smoothing:antialiased}
.stage{width:560px;height:980px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:34px;
  background:radial-gradient(900px 600px at 50% 0%,#f3efeb 0%,#e6e1dc 100%)}
.cap{font-size:16px;font-weight:600;color:var(--s7);text-align:center;line-height:1.35}
.cap span{display:block;font-size:14px;font-weight:400;color:var(--s5)}
.phone{width:390px;height:844px;position:relative;border-radius:54px;background:var(--bg);overflow:hidden;flex:none;
  box-shadow:0 0 0 10px #1c1917,0 0 0 11.5px #57534e,0 50px 90px -24px rgba(28,25,23,.5)}
.island{position:absolute;top:11px;left:50%;transform:translateX(-50%);width:116px;height:34px;border-radius:20px;background:#0c0a09;z-index:30}
.status{position:absolute;top:0;left:0;right:0;height:56px;z-index:20;display:flex;align-items:center;justify-content:space-between;padding:6px 34px 0 36px;font-weight:600;font-size:16px}
.status .r{display:flex;gap:6px;align-items:center}
.status.light{color:#fff}
.homebar{position:absolute;bottom:8px;left:50%;transform:translateX(-50%);width:136px;height:5px;border-radius:3px;background:var(--ink);z-index:40}
.body{position:absolute;top:56px;left:0;right:0;bottom:92px;padding:6px 20px 0;overflow:hidden}
.body.nonav{bottom:0}
svg.i{display:block;flex:none}
/* kartu */
.card{background:var(--card);border-radius:22px;padding:16px;box-shadow:0 1px 0 rgba(28,25,23,.04),0 10px 26px -14px rgba(28,25,23,.18)}
.row{display:flex;align-items:center}
.between{justify-content:space-between}
.gap4{gap:4px}.gap6{gap:6px}.gap8{gap:8px}.gap10{gap:10px}.gap12{gap:12px}.gap14{gap:14px}
.col{display:flex;flex-direction:column}
.t-h1{font-family:'BSC';font-weight:700;font-size:30px;line-height:1.1;letter-spacing:-.2px}
.t-h2{font-family:'BSC';font-weight:600;font-size:21px;line-height:1.15}
.t-h3{font-weight:600;font-size:16px;line-height:1.25}
.t-s{font-size:13.5px;color:var(--s5);line-height:1.3}
.t-xs{font-size:12px;color:var(--s5)}
.num{font-family:'BSC';font-weight:700;font-variant-numeric:tabular-nums}
.mt4{margin-top:4px}.mt6{margin-top:6px}.mt8{margin-top:8px}.mt10{margin-top:10px}.mt12{margin-top:12px}.mt14{margin-top:14px}.mt16{margin-top:16px}.mt20{margin-top:20px}.mt24{margin-top:24px}
.sec{display:flex;justify-content:space-between;align-items:baseline;margin:22px 0 10px}
.sec a{font-size:13.5px;font-weight:600;color:var(--red)}
.chip{display:inline-flex;align-items:center;gap:5px;height:24px;padding:0 10px;border-radius:12px;font-size:12.5px;font-weight:600;white-space:nowrap}
.chip.amber{background:#fcefd0;color:#855000}.chip.green{background:#dcf2e6;color:#116140}
.chip.blue{background:#e0ecf9;color:#1d5594}.chip.red{background:var(--red-100);color:var(--red-d)}.chip.gray{background:#eeecea;color:var(--s6)}
.btn{height:56px;border-radius:28px;background:var(--red);color:#fff;font-weight:600;font-size:17px;display:flex;align-items:center;justify-content:center;gap:9px;
  box-shadow:0 14px 24px -12px rgba(184,51,54,.7)}
.btn.sm{height:42px;border-radius:21px;font-size:14.5px;padding:0 18px;box-shadow:none}
.btn.light{background:#fff;color:var(--red-d);box-shadow:none}
.btn.line{background:#fff;color:var(--ink);box-shadow:inset 0 0 0 1.5px var(--s3)}
.btn.soft{background:var(--red-100);color:var(--red-d);box-shadow:none}
.tile{width:44px;height:44px;border-radius:15px;display:flex;align-items:center;justify-content:center;flex:none}
.tile.r{background:var(--red-100);color:var(--red)}.tile.g{background:#dcf2e6;color:#146c43}.tile.a{background:#fcefd0;color:#8a5200}.tile.b{background:#e0ecf9;color:#1f5a99}.tile.s{background:#eeecea;color:var(--s6)}
.avatar{width:46px;height:46px;border-radius:23px;background:var(--red-100);color:var(--red-d);display:flex;align-items:center;justify-content:center;font-family:'BSC';font-weight:700;font-size:18px}
.iconbtn{width:44px;height:44px;border-radius:22px;background:#fff;display:flex;align-items:center;justify-content:center;position:relative;box-shadow:0 1px 0 rgba(28,25,23,.05),0 8px 18px -10px rgba(28,25,23,.25)}
.dot{position:absolute;top:10px;right:11px;width:9px;height:9px;border-radius:5px;background:var(--red);border:2px solid #fff}
.seg{display:flex;background:#ece9e6;border-radius:16px;padding:4px;gap:2px}
.seg div{flex:1;height:36px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:600;color:var(--s5)}
.seg div.on{background:#fff;color:var(--ink);box-shadow:0 2px 6px rgba(28,25,23,.1)}
/* navigasi bawah */
.nav{position:absolute;left:0;right:0;bottom:0;height:92px;background:rgba(255,255,255,.94);backdrop-filter:blur(14px);border-top:1px solid var(--s2);
  display:grid;grid-template-columns:repeat(5,1fr);padding:10px 8px 0;z-index:25}
.ni{display:flex;flex-direction:column;align-items:center;gap:4px;font-size:11.5px;font-weight:500;color:var(--s5)}
.ni.on{color:var(--red);font-weight:600}
.ni.fab .c{width:60px;height:60px;border-radius:30px;background:var(--red);color:#fff;display:flex;align-items:center;justify-content:center;margin-top:-26px;
  border:5px solid #fff;box-shadow:0 12px 22px -8px rgba(184,51,54,.75)}
.ni.fab{color:var(--s6);font-weight:600}
.ni.fab.on{color:var(--red)}
/* bar bawah untuk form */
.dock{position:absolute;left:0;right:0;bottom:0;padding:14px 20px 34px;background:linear-gradient(to top,var(--bg) 70%,rgba(247,245,243,0));z-index:25}
.steps{display:flex;gap:6px}
.steps i{flex:1;height:5px;border-radius:3px;background:var(--s2)}
.steps i.on{background:var(--red)}
.field{background:#fff;border-radius:16px;padding:10px 14px;box-shadow:inset 0 0 0 1.5px var(--s2)}
.field .l{font-size:12px;color:var(--s5);font-weight:500}
.field .v{font-size:16px;font-weight:600;margin-top:1px}
.sw{width:46px;height:28px;border-radius:14px;background:var(--s3);position:relative;flex:none}
.sw::after{content:'';position:absolute;top:3px;left:3px;width:22px;height:22px;border-radius:11px;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.25)}
.sw.on{background:var(--red)}.sw.on::after{left:21px}
.hr{height:1px;background:var(--s2);margin:12px 0}
"""

PATHS = {
    'home': '<path d="M3 10.2 12 3l9 7.2V20a1 1 0 0 1-1 1h-5v-6.2H9V21H4a1 1 0 0 1-1-1z"/>',
    'clock': '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.4 2"/>',
    'wrench': '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
    'file': '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
    'user': '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'calendar': '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'moon': '<path d="M20 14.6A8 8 0 0 1 9.4 4a8 8 0 1 0 10.6 10.6z"/>',
    'plane': '<path d="M3 11.5 21 4l-5.5 16-3.6-6.6z"/><path d="m11.9 13.4 4-4"/>',
    'wallet': '<path d="M4 7a2 2 0 0 1 2-2h11v3"/><rect x="3" y="7" width="18" height="13" rx="3"/><path d="M16.5 13.5h1.5"/>',
    'pin': '<path d="M12 21s-7-6-7-11.2a7 7 0 0 1 14 0C19 15 12 21 12 21z"/><circle cx="12" cy="9.8" r="2.4"/>',
    'camera': '<path d="M4 8h3l1.6-2.5h6.8L17 8h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.6"/>',
    'bell': '<path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.8 1.8H4.2z"/><path d="M10 21h4"/>',
    'chev': '<path d="m9 6 6 6-6 6"/>',
    'back': '<path d="m15 6-6 6 6 6"/>',
    'check': '<path d="m5 12.5 4.6 4.6L19 7.6"/>',
    'down': '<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
    'plus': '<path d="M12 5v14M5 12h14"/>',
    'edit': '<path d="M4 20h4L19.5 8.5a2.1 2.1 0 0 0-3-3L5 17z"/><path d="m14.5 7.5 3 3"/>',
    'pulse': '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
    'nav': '<path d="m4 11.5 16-7.5-7.5 16-2-6.5z"/>',
    'login': '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4M10 8l-4 4 4 4M6 12h11"/>',
    'eye': '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
    'pen': '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
    'x': '<path d="M6 6l12 12M18 6 6 18"/>',
    'clip': '<path d="m20 11-8.5 8.5a5 5 0 0 1-7-7L13 4a3.3 3.3 0 0 1 4.7 4.7l-8.6 8.5a1.7 1.7 0 0 1-2.4-2.4L14 7"/>',
    'receipt': '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'train': '<rect x="5" y="3" width="14" height="14" rx="3"/><path d="M5 11h14M8.5 21l2-4M15.5 21l-2-4"/><circle cx="9" cy="14" r=".6"/><circle cx="15" cy="14" r=".6"/>',
    'bed': '<path d="M3 18V6M3 14h18v4M21 14v-2a3 3 0 0 0-3-3h-7v5"/><circle cx="7" cy="11" r="1.6"/>',
    'car': '<path d="M5 16V11l1.8-4.6A2 2 0 0 1 8.7 5h6.6a2 2 0 0 1 1.9 1.4L19 11v5M3.5 16h17v2.5h-3V17h-11v1.5h-3z"/><circle cx="7.5" cy="13" r=".6"/><circle cx="16.5" cy="13" r=".6"/>',
    'fork': '<path d="M7 3v8a2 2 0 0 0 2 2v8M7 3v6M11 3v6a2 2 0 0 1-2 2M17 21V3c-2.2 1.2-3 3.6-3 7 0 1.4.6 2.5 3 3z"/>',
    'grid': '<rect x="4" y="4" width="7" height="7" rx="2"/><rect x="13" y="4" width="7" height="7" rx="2"/><rect x="4" y="13" width="7" height="7" rx="2"/><rect x="13" y="13" width="7" height="7" rx="2"/>',
    'shield': '<path d="M12 3 5 6v5.5c0 4.3 3 7.7 7 9.5 4-1.8 7-5.2 7-9.5V6z"/><path d="m9 12 2.2 2.2L15.2 10"/>',
    'sun': '<circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M18.4 5.6 17 7M7 17l-1.4 1.4"/>',
    'filter': '<path d="M4 6h16M7 12h10M10 18h4"/>',
    'search': '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
    'help': '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.4a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1.1.9-1.1 1.7M12 17h.01"/>',
    'chat': '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/>',
    'alert': '<path d="M12 4 3 20h18z"/><path d="M12 10v4M12 17h.01"/>',
    'wifi': '<path d="M2.5 9a14 14 0 0 1 19 0M5.5 12.5a9.5 9.5 0 0 1 13 0M8.8 16a5 5 0 0 1 6.4 0M12 19.5h.01"/>',
    'target': '<circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
    'play': '<path d="m8 5 11 7-11 7z"/>',
    'thumb': '<path d="M7 11v9H4v-9zM7 11l4-7c1.6 0 2.6 1.1 2.1 3.1L12.6 10H19a1.6 1.6 0 0 1 1.6 1.9l-1.4 7A2 2 0 0 1 17.2 20H7"/>',
    'bulb': '<path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.5.4.5 1 .5 1.6V16h6v-.5c0-.6 0-1.2.5-1.6A6 6 0 0 0 12 3z"/>',
    'phone': '<rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/>',
    'coin': '<circle cx="12" cy="12" r="9"/><path d="M14.5 9.2A2.6 2.6 0 0 0 12 7.8c-1.4 0-2.5.8-2.5 2s1 1.7 2.5 2 2.5.8 2.5 2-1.1 2-2.5 2a2.6 2.6 0 0 1-2.5-1.4M12 6v1.8M12 16.2V18"/>',
    'sig': '<path d="M3 17c3-6 4-9 5-9s-1 6 0 6 2-4 3-4 0 3 1 3 2-2 3-2 1 1 2 1 2-1 3-1"/>',
}


def ic(name, size=24, color='currentColor', sw=1.8, fill='none'):
    return (f'<svg class="i" width="{size}" height="{size}" viewBox="0 0 24 24" fill="{fill}" stroke="{color}" '
            f'stroke-width="{sw}" stroke-linecap="round" stroke-linejoin="round">{PATHS[name]}</svg>')


def icons(html):
    """[[nama]] / [[nama:ukuran]] / [[nama:ukuran:warna]] -> svg."""
    def sub(m):
        parts = m.group(1).split(':')
        size = int(parts[1]) if len(parts) > 1 and parts[1] else 24
        color = parts[2] if len(parts) > 2 else 'currentColor'
        return ic(parts[0], size, color)
    return re.sub(r'\[\[([a-z]+(?::\d*)?(?::[#\w(),.]+)?)\]\]', sub, html)


STATUS_ICONS = (
    '<svg width="18" height="12" viewBox="0 0 18 12" fill="currentColor"><rect x="0" y="8" width="3" height="4" rx="1"/><rect x="5" y="5.5" width="3" height="6.5" rx="1"/>'
    '<rect x="10" y="3" width="3" height="9" rx="1"/><rect x="15" y="0" width="3" height="12" rx="1"/></svg>'
    '<svg width="17" height="12" viewBox="0 0 17 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M1.5 4.2a10 10 0 0 1 14 0"/>'
    '<path d="M4 7a6.5 6.5 0 0 1 9 0"/><circle cx="8.5" cy="10" r="1" fill="currentColor"/></svg>'
    '<svg width="27" height="13" viewBox="0 0 27 13" fill="none"><rect x=".6" y=".6" width="22" height="11.8" rx="3.4" stroke="currentColor" opacity=".5"/>'
    '<rect x="2.2" y="2.2" width="17" height="8.6" rx="2" fill="currentColor"/><path d="M24.5 4.5v4c.9-.3 1.5-1.1 1.5-2s-.6-1.7-1.5-2z" fill="currentColor" opacity=".5"/></svg>'
)


def nav(active, servis=True):
    items = [('home', 'Beranda', 'home'), ('wrench', 'Servis', 'servis'), ('clock', 'Absen', 'absen'), ('file', 'Pengajuan', 'ajuan'), ('user', 'Saya', 'saya')]
    out = '<div class="nav">'
    for icon, label, key in items:
        on = ' on' if key == active else ''
        if key == 'absen':
            out += f'<div class="ni fab{on}"><div class="c">{ic("clock", 26, "#fff", 2)}</div><span>{label}</span></div>'
        else:
            out += f'<div class="ni{on}">{ic(icon, 25, sw=2 if key == active else 1.7)}<span>{label}</span></div>'
    return out + '</div>'


def phone(body, active=None, time='07:52', light=False, dock=None, overlay='', raw_top=''):
    cls = 'body' if active else 'body nonav'
    nv = nav(active) if active else ''
    return (f'<div class="phone"><div class="island"></div>'
            f'<div class="status{" light" if light else ""}"><span>{time}</span><span class="r">{STATUS_ICONS}</span></div>'
            f'{raw_top}<div class="{cls}">{body}</div>{nv}{dock or ""}{overlay}<div class="homebar"></div></div>')


def page(title, caption, phone_html, sub=''):
    cap = f'<div class="cap">{caption}<span>{sub}</span></div>' if sub else f'<div class="cap">{caption}</div>'
    return (f'<!doctype html><html lang="id"><head><meta charset="utf-8"><title>{title}</title><style>{CSS}</style></head>'
            f'<body><div class="stage">{icons(phone_html)}{cap}</div></body></html>')
