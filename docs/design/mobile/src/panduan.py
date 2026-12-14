"""Rancangan halaman Panduan (pusat bantuan) aplikasi mobile. Isi contoh, bukan data nyata. Jalankan: python3 panduan.py"""
import pathlib
import subprocess

import kit
import screens  # noqa: F401  (menambahkan gaya bersama ke kit.CSS)
from kit import phone

kit.CSS += r"""
.srch{display:flex;align-items:center;gap:10px;background:#fff;border-radius:18px;padding:0 16px;height:52px;box-shadow:inset 0 0 0 1.5px var(--s2);color:var(--s4);font-size:16px}
.chk{display:flex;align-items:center;gap:12px;padding:11px 0}
.chk+.chk{border-top:1px solid var(--s2)}
.chk .o{width:26px;height:26px;border-radius:50%;flex:none;display:flex;align-items:center;justify-content:center;box-shadow:inset 0 0 0 2px var(--s3);color:#fff}
.chk .o.d{background:#1f9d62;box-shadow:none}
.chk .t{flex:1;font-size:15.5px;font-weight:500}
.chk .t.d{color:var(--s5);text-decoration:line-through;text-decoration-color:var(--s3)}
.bar{height:7px;border-radius:4px;background:#f6cccd;overflow:hidden}
.bar i{display:block;height:100%;border-radius:4px;background:var(--red)}
.tg2{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.tg2 .c{display:flex;align-items:center;gap:11px;background:#fff;border-radius:18px;padding:12px;box-shadow:0 1px 0 rgba(28,25,23,.04),0 8px 20px -14px rgba(28,25,23,.2);font-weight:600;font-size:14.5px;line-height:1.2}
.faq{display:flex;align-items:center;gap:10px;padding:14px 0;font-size:15.5px;font-weight:500}
.faq+.faq{border-top:1px solid var(--s2)}
.diag{display:flex;align-items:center;gap:12px;padding:14px 0}
.diag+.diag{border-top:1px solid var(--s2)}
.num2{width:26px;height:26px;border-radius:50%;background:var(--red-100);color:var(--red-d);display:flex;align-items:center;justify-content:center;font-family:'BSC';font-weight:700;font-size:15px;flex:none}
.gif{position:relative;height:196px;border-radius:24px;overflow:hidden;background:linear-gradient(150deg,#3a3532,#1c1917);display:flex;align-items:center;justify-content:center}
.gif .pl{position:absolute;left:12px;bottom:12px;width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;color:#fff}
.gif .tm{position:absolute;right:12px;bottom:12px;background:rgba(0,0,0,.5);color:#fff;font-size:12px;font-weight:600;padding:3px 9px;border-radius:10px}
.bub{background:#f3f1ee;border-radius:18px 18px 18px 6px;padding:13px 14px;font-size:14.5px;line-height:1.45;color:var(--s7)}
.bub b{color:var(--ink)}
mark{background:var(--red-100);color:var(--red-d);border-radius:4px;padding:0 2px;font-weight:700}
"""

tile = lambda icon, tone: f'<div class="tile {tone}" style="width:38px;height:38px;border-radius:13px">[[{icon}:20]]</div>'
HDR = lambda title, sub: f'<div class="hdr"><div class="iconbtn">[[back:22]]</div><div class="mid"><div class="t-h3">{title}</div><div class="t-xs">{sub}</div></div><div style="width:44px"></div></div>'

# 1. Beranda Panduan
home = phone(HDR('Panduan', 'Untuk peran Anda: Teknisi') + '''
<div class="srch">[[search:21:#a8a29e]]<span>Cari: absen, cuti, nomor seri…</span></div>
<div class="card mt12" style="padding:14px 16px">
  <div class="row between"><div class="t-h3">Mulai dari sini</div><span class="chip green">1 dari 3</span></div>
  <div class="bar mt10"><i style="width:34%"></i></div>
  <div class="chk mt6"><span class="o d">[[check:15:#fff]]</span><span class="t d">Pasang di layar utama</span></div>
  <div class="chk"><span class="o"></span><span class="t">Izinkan lokasi dan kamera</span><span class="chip red">Atur</span></div>
  <div class="chk"><span class="o"></span><span class="t">Coba absen pertama</span>[[chev:18:#a8a29e]]</div>
</div>
<div class="card mt12 row gap12" style="padding:13px 14px">
  <div class="tile g">[[phone:23]]</div>
  <div class="col" style="flex:1"><div class="t-h3">Cek HP saya</div><div class="t-xs mt4">Lokasi, kamera, internet, pemasangan</div></div>
  <div class="btn soft sm" style="height:38px">Periksa</div>
</div>
<div class="sec" style="margin:18px 0 10px"><span class="t-h2">Tugas umum</span></div>
<div class="tg2">
  <div class="c">''' + tile('clock', 'r') + '''Absen masuk dan pulang</div>
  <div class="c">''' + tile('wrench', 'b') + '''Isi laporan servis</div>
  <div class="c">''' + tile('camera', 'a') + '''Foto dan tanda tangan</div>
  <div class="c">''' + tile('calendar', 'r') + '''Ajukan cuti atau lembur</div>
  <div class="c">''' + tile('wallet', 'g') + '''Baca slip gaji</div>
  <div class="c">''' + tile('plane', 's') + '''Perjalanan dinas</div>
</div>
''', active='saya')

# 2. Cek HP
cek = phone(HDR('Cek HP saya', 'Diperiksa baru saja') + '''
<div class="m-note" style="display:flex;gap:9px;align-items:center;background:#fff5dd;color:#855000;border-radius:16px;padding:12px 14px;font-weight:600;font-size:14.5px">[[alert:20:#855000]] 2 hal perlu diperbaiki sebelum absen</div>
<div class="card mt12" style="padding:2px 16px">
  <div class="diag">''' + tile('wifi', 'g') + '''<div class="col" style="flex:1"><div class="t-h3" style="font-size:15.5px">Internet</div><div class="t-xs">Tersambung, sinyal baik</div></div><span class="chip green">[[check:13]] Baik</span></div>
  <div class="diag">''' + tile('target', 'g') + '''<div class="col" style="flex:1"><div class="t-h3" style="font-size:15.5px">Lokasi</div><div class="t-xs">Diizinkan · akurasi ±8 m</div></div><span class="chip green">[[check:13]] Baik</span></div>
  <div class="diag">''' + tile('camera', 'r') + '''<div class="col" style="flex:1"><div class="t-h3" style="font-size:15.5px">Kamera</div><div class="t-xs">Izin kamera ditolak</div></div><span class="chip red">Perbaiki</span></div>
  <div class="diag"><div class="tile a" style="width:38px;height:38px;border-radius:13px">[[down:20]]</div><div class="col" style="flex:1"><div class="t-h3" style="font-size:15.5px">Aplikasi</div><div class="t-xs">Belum dipasang di layar utama</div></div><span class="chip amber">Disarankan</span></div>
</div>
<div class="card mt12" style="padding:14px 16px;box-shadow:inset 0 0 0 2px var(--red-100)">
  <div class="t-h3">Cara memperbaiki kamera</div>
  <div class="row gap12 mt10" style="align-items:flex-start"><span class="num2">1</span><span style="font-size:15px;line-height:1.4">Ketuk ikon gembok di kiri alamat situs.</span></div>
  <div class="row gap12 mt8" style="align-items:flex-start"><span class="num2">2</span><span style="font-size:15px;line-height:1.4">Pilih <b>Izin</b>, lalu <b>Kamera</b>.</span></div>
  <div class="row gap12 mt8" style="align-items:flex-start"><span class="num2">3</span><span style="font-size:15px;line-height:1.4">Pilih <b>Izinkan</b> dan kembali ke aplikasi.</span></div>
</div>
''', dock='<div class="dock"><div class="btn">Periksa ulang</div></div>')

# 3. Artikel
artikel = phone(HDR('Absen', 'Panduan') + '''
<div class="t-h1" style="font-size:26px">Cara absen masuk</div>
<div class="row gap8 mt8"><span class="chip gray">Tugas umum</span><span class="chip gray">1 menit baca</span></div>
<div class="gif mt14"><div style="position:absolute;inset:0;opacity:.5;background:repeating-linear-gradient(90deg,transparent 0 38px,rgba(255,255,255,.04) 38px 39px)"></div>
  <div style="width:86px;height:150px;border-radius:18px;background:#f7f5f3;box-shadow:0 0 0 4px #57534e;display:flex;align-items:center;justify-content:center"><div style="width:46px;height:46px;border-radius:50%;background:var(--red);display:flex;align-items:center;justify-content:center;color:#fff">[[login:22:#fff]]</div></div>
  <div class="pl">[[play:18:#fff]]</div><span class="tm">8 dtk</span></div>
<div class="row gap12 mt16" style="align-items:flex-start"><span class="num2">1</span><div style="font-size:15.5px;line-height:1.4">Buka tab <b>Absen</b> di tengah bilah bawah.</div></div>
<div class="row gap12 mt10" style="align-items:flex-start"><span class="num2">2</span><div style="font-size:15.5px;line-height:1.4">Tunggu tulisan <b>GPS ±… m</b> berwarna hijau di peta.</div></div>
<div class="row gap12 mt10" style="align-items:flex-start"><span class="num2">3</span><div style="font-size:15.5px;line-height:1.4">Ketuk tombol merah <b>Masuk</b>. Bila diminta, ambil foto selfie.</div></div>
<div class="m-note mt14" style="display:flex;gap:9px;align-items:flex-start;background:#fff5dd;color:#855000;border-radius:14px;padding:11px 13px;font-weight:600;font-size:14px;line-height:1.35">[[bulb:19:#855000]] Absen hanya bisa dalam radius 150 m dari kantor.</div>
<div class="card mt14 row between" style="padding:12px 14px"><span class="t-h3" style="font-size:15px">Apakah ini membantu?</span><div class="row gap8"><span class="chip green" style="height:34px;padding:0 14px">[[thumb:16:#116140]] Ya</span><span class="chip gray" style="height:34px;padding:0 14px"><span style="transform:rotate(180deg);display:flex">[[thumb:16:#57534e]]</span> Tidak</span></div></div>
''', dock='<div class="dock"><div class="btn line">[[chat:21]] Masih bingung? Tanya admin</div></div>')

# 4. Pencarian
cari = phone(HDR('Panduan', 'Untuk peran Anda: Teknisi') + '''
<div class="srch" style="color:var(--ink);box-shadow:inset 0 0 0 2px var(--red)">[[search:21:#b83336]]<span style="font-weight:600">absen</span><span style="margin-left:auto;color:var(--s4)">[[x:18:#a8a29e]]</span></div>
<div class="t-s mt12">5 hasil untuk "absen"</div>
<div class="card mt8" style="padding:2px 16px">
  <div class="faq"><div class="col" style="flex:1"><span><mark>Absen</mark> masuk dan pulang</span><span class="t-xs mt4">Tugas umum · 1 menit</span></div>[[chev:18:#a8a29e]]</div>
  <div class="faq"><div class="col" style="flex:1"><span>Kenapa <mark>absen</mark> bilang "di luar radius"?</span><span class="t-xs mt4">Masalah yang sering</span></div>[[chev:18:#a8a29e]]</div>
  <div class="faq"><div class="col" style="flex:1"><span>Lupa <mark>absen</mark> pulang, bagaimana?</span><span class="t-xs mt4">Masalah yang sering</span></div>[[chev:18:#a8a29e]]</div>
  <div class="faq"><div class="col" style="flex:1"><span>Izinkan lokasi untuk <mark>absen</mark></span><span class="t-xs mt4">Mulai dari sini</span></div>[[chev:18:#a8a29e]]</div>
  <div class="faq"><div class="col" style="flex:1"><span>Ajukan koreksi <mark>absen</mark></span><span class="t-xs mt4">Pengajuan</span></div>[[chev:18:#a8a29e]]</div>
</div>
<div class="card mt16 row gap12" style="padding:14px 16px;background:var(--red-50);box-shadow:none">
  <div class="tile r">[[chat:23]]</div><div class="col" style="flex:1"><div class="t-h3">Tidak ketemu?</div><div class="t-xs mt4">Tanya admin lewat WhatsApp</div></div>[[chev:18:#b83336]]
</div>
''', active='saya')

# 5. Tanya admin (lembar bawah)
sheet = '''
<div class="dim"></div>
<div class="sheet" style="top:118px">
  <div class="grab"></div>
  <div class="row between"><div class="t-h1" style="font-size:26px">Tanya admin</div><div class="iconbtn" style="width:38px;height:38px;box-shadow:none;background:var(--s1)">[[x:19]]</div></div>
  <div class="t-s mt6">Pesan dikirim lewat WhatsApp ke SDM. Data teknis ikut terkirim supaya Anda cepat dibantu.</div>
  <div class="field mt14"><div class="l">Tulis masalah Anda</div><div class="v" style="font-weight:500;font-size:15.5px;line-height:1.35">Kamera tidak bisa dibuka saat absen, selfie tidak muncul.</div></div>
  <div class="t-xs mt14" style="font-weight:600;color:var(--s6)">Yang ikut terkirim</div>
  <div class="bub mt6">Halo admin, saya <b>Rizky Pratama</b> (Teknisi) butuh bantuan.<br><b>Halaman:</b> Absen<br><b>Cek HP:</b> lokasi baik · kamera <b style="color:var(--red-d)">ditolak</b> · internet baik · belum dipasang<br><b>Perangkat:</b> Android 14, Chrome 126 · versi 2026.12</div>
  <div class="btn" style="margin-top:auto;background:#1f9d62;box-shadow:0 14px 24px -12px rgba(31,157,98,.7)">[[chat:22:#fff]] Kirim lewat WhatsApp</div>
</div>'''
tanya = phone(HDR('Panduan', 'Untuk peran Anda: Teknisi') + '''
<div class="srch">[[search:21:#a8a29e]]<span>Cari: absen, cuti, nomor seri…</span></div>
<div class="card mt12" style="padding:14px 16px"><div class="t-h3">Mulai dari sini</div><div class="chk mt6"><span class="o d">[[check:15:#fff]]</span><span class="t d">Pasang di layar utama</span></div></div>
''', active='saya', overlay=sheet)

SCREENS = [
    ('01-panduan', 'Halaman Panduan', 'mulai dari sini, cek HP, tugas umum', home),
    ('02-cek-hp', 'Cek HP saya', 'memeriksa sendiri, lengkap dengan cara memperbaiki', cek),
    ('03-artikel', 'Satu artikel', 'langkah bernomor, GIF singkat, umpan balik', artikel),
    ('04-cari', 'Pencarian', 'hasil bersorot, jalur ke admin', cari),
    ('05-tanya-admin', 'Tanya admin', 'WhatsApp dengan data teknis terisi otomatis', tanya),
]

HERE = pathlib.Path(__file__).parent
OUT = HERE.parent / 'panduan'
OUT.mkdir(exist_ok=True)


def shot(html_file, png, w, h):
    subprocess.run(['google-chrome', '--headless=new', '--no-sandbox', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=2',
                    f'--window-size={w},{h}', '--virtual-time-budget=4000', f'--screenshot={png}', f'file://{html_file}'],
                   check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


for slug, title, sub, ph in SCREENS:
    f = HERE / f'p-{slug}.html'
    f.write_text(kit.page(title, title, ph, sub))
    shot(f, OUT / f'{slug}.png', 560, 980)
    print('ok', slug)

cells = ''.join(f'<div class="cell"><div class="sc">{kit.icons(ph)}</div><div class="cap">{t}<span>{s}</span></div></div>' for _, t, s, ph in SCREENS)
css = kit.CSS + '''
body{background:#ece8e4}
.sheet-all{width:1830px;padding:70px 70px 60px;background:radial-gradient(1200px 700px at 20% 0%,#f6f3ef,#e4dfd9)}
.ttl{display:flex;align-items:center;gap:18px;margin-bottom:46px}
.ttl img{width:52px}.ttl b{font-family:BSC;font-size:40px;font-weight:700}.ttl span{font-size:20px;color:#78716c}
.grid{display:grid;grid-template-columns:repeat(5,1fr);gap:40px}
.cell{display:flex;flex-direction:column;align-items:center;gap:22px}
.sc{width:234px;height:508px}.sc .phone{transform:scale(.6);transform-origin:top left}
.cap{max-width:300px}
'''
html = (f'<!doctype html><html lang="id"><head><meta charset="utf-8"><style>{css}</style></head><body><div class="sheet-all">'
        f'<div class="ttl"><img src="logo-mark.png"><div><b>Panduan pengguna</b><br><span>Rancangan pusat bantuan di layar Saya · lima layar</span></div></div>'
        f'<div class="grid">{cells}</div></div></body></html>')
f = HERE / 'p-ringkasan.html'
f.write_text(html)
shot(f, OUT / '00-ringkasan.png', 1830, 880)
print('ok ringkasan')
