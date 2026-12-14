"""Rancangan Pusat Bantuan untuk back office (desktop). Isi contoh. Jalankan: python3 panduan_desktop.py"""
import pathlib
import subprocess

import kit

HERE = pathlib.Path(__file__).parent
OUT = HERE.parent / 'panduan'

CSS = kit.CSS.split('.stage{')[0] + r"""
body{background:#f6f6f4;font-size:14px}
.app{width:1440px;height:900px;display:flex;flex-direction:column;position:relative;overflow:hidden}
.top{height:60px;background:#fff;border-bottom:1px solid #e7e5e4;display:flex;align-items:center;gap:14px;padding:0 20px;position:relative;flex:none}
.top::before{content:'';position:absolute;left:0;right:0;top:0;height:3px;background:linear-gradient(90deg,#b83336 55%,#e06a6d 55% 80%,#4a8c9c 80%)}
.top img{height:34px}
.top .sp{flex:1}
.tbtn{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--s6);position:relative}
.tbtn.on{background:var(--red-100);color:var(--red)}
.av{width:30px;height:30px;border-radius:50%;background:var(--red);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:12px}
.mid{flex:1;display:flex;min-height:0}
.side{width:244px;background:rgba(245,245,244,.7);border-right:1px solid #e7e5e4;padding:14px 10px;flex:none;overflow:hidden}
.side .g{font-size:11px;font-weight:600;color:var(--s5);margin:14px 10px 6px}
.side .ni{display:flex;align-items:center;gap:10px;height:34px;padding:0 10px;border-radius:8px;color:var(--s7);font-size:14px;font-weight:500}
.side .ni.on{background:var(--red-100);color:var(--red-d);font-weight:600}
.main{flex:1;padding:26px 32px;overflow:hidden;position:relative;min-width:0}
.h1{font-family:'BSC';font-weight:700;font-size:26px;letter-spacing:-.2px}
.sub{color:var(--s5);margin-top:4px;font-size:14px}
.search{display:flex;align-items:center;gap:12px;height:54px;border-radius:14px;background:#fff;box-shadow:inset 0 0 0 1.5px var(--s2);padding:0 18px;color:var(--s4);font-size:16px;margin-top:18px}
.search kbd{margin-left:auto;font:600 12px 'Barlow';background:var(--s1);border-radius:6px;padding:3px 8px;color:var(--s5)}
.chips{display:flex;gap:8px;margin-top:14px}
.chp{height:32px;padding:0 14px;border-radius:16px;background:#fff;box-shadow:inset 0 0 0 1.5px var(--s2);display:flex;align-items:center;font-weight:600;font-size:13px;color:var(--s6)}
.chp.on{background:var(--ink);color:#fff;box-shadow:none}
.cols{display:grid;grid-template-columns:1fr 1fr 330px;gap:18px;margin-top:20px}
.pnl{background:#fff;border-radius:14px;box-shadow:0 0 0 1px var(--s2);padding:16px 18px}
.pnl h3{font-family:'BSC';font-weight:600;font-size:16px;margin-bottom:6px}
.art{display:flex;align-items:center;gap:12px;padding:11px 0;font-weight:500;font-size:14px}
.art+.art{border-top:1px solid var(--s2)}
.art small{display:block;color:var(--s5);font-weight:400;font-size:12px;margin-top:2px}
.art .tl{width:32px;height:32px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex:none}
.new{display:flex;gap:10px;padding:10px 0;font-size:13.5px}
.new+.new{border-top:1px solid var(--s2)}
.new b{display:block;font-weight:600}
.new span{color:var(--s5);font-size:12.5px}
.pill{display:inline-flex;align-items:center;height:20px;padding:0 8px;border-radius:10px;font-size:11px;font-weight:700;background:var(--red);color:#fff}
.btnd{display:inline-flex;align-items:center;gap:8px;height:38px;padding:0 16px;border-radius:10px;background:var(--red);color:#fff;font-weight:600;font-size:14px}
.btnd.o{background:#fff;color:var(--ink);box-shadow:inset 0 0 0 1.5px var(--s3)}
.tbl{width:100%;border-collapse:collapse;background:#fff;border-radius:12px;box-shadow:0 0 0 1px var(--s2);overflow:hidden}
.tbl th{font-size:12px;color:var(--s5);font-weight:600;text-align:left;padding:10px 14px;background:#fafaf9;border-bottom:1px solid var(--s2)}
.tbl td{padding:11px 14px;border-bottom:1px solid var(--s2);font-size:13.5px}
.tbl td.r,.tbl th.r{text-align:right;font-variant-numeric:tabular-nums}
.drawer{position:absolute;right:0;top:0;bottom:0;width:410px;background:#fff;box-shadow:-24px 0 50px -20px rgba(28,25,23,.35);border-left:1px solid var(--s2);padding:20px 22px;z-index:5}
.scrim{position:absolute;inset:0;background:rgba(28,25,23,.12)}
.st{display:flex;gap:12px;margin-top:12px;font-size:14px;line-height:1.45}
.stn{width:24px;height:24px;border-radius:50%;background:var(--red-100);color:var(--red-d);font:700 13px 'BSC';display:flex;align-items:center;justify-content:center;flex:none}
.warn{background:#fff5dd;color:#855000;border-radius:10px;padding:10px 12px;font-size:13.5px;font-weight:500;display:flex;gap:8px;line-height:1.4;margin-top:14px}
.coach{position:absolute;background:var(--ink);color:#fff;border-radius:12px;padding:11px 14px;font-size:13px;line-height:1.4;width:250px;z-index:9;box-shadow:0 14px 30px -10px rgba(0,0,0,.5)}
.coach::before{content:'';position:absolute;top:-6px;right:20px;width:12px;height:12px;background:var(--ink);transform:rotate(45deg)}
"""

SIDE = """
<div class="side">
  <div class="ni">[[home:18]] Dasbor</div>
  <div class="g">Penjualan</div>
  <div class="ni">[[file:18]] Penawaran</div><div class="ni">[[file:18]] Pesanan Penjualan</div><div class="ni {fk}">[[receipt:18]] Faktur Penjualan</div>
  <div class="g">Pembelian</div>
  <div class="ni">[[file:18]] Pesanan Pembelian</div><div class="ni">[[receipt:18]] Tagihan Pemasok</div>
  <div class="g">Keuangan & Akuntansi</div>
  <div class="ni">[[file:18]] Jurnal</div><div class="ni">[[coin:18]] Mata Uang & Kurs</div><div class="ni">[[file:18]] Rekonsiliasi Bank</div>
  <div class="g">SDM</div>
  <div class="ni">[[user:18]] Karyawan</div><div class="ni">[[wallet:18]] Penggajian</div>
  <div class="g">Sistem</div>
  <div class="ni {bn}">[[help:18]] Pusat Bantuan</div>
</div>"""


def top(help_on=False, extra=''):
    return f"""<div class="top"><img src="../../../../public/images/logo-medical.png" alt="">
  <div class="sp"></div>
  <div class="tbtn" style="width:auto;padding:0 12px;gap:8px;background:var(--s1);font-size:13px;color:var(--s5)">[[search:16]] Cari menu atau data <span style="font-weight:600;font-size:11px;margin-left:10px">Ctrl K</span></div>
  <div class="tbtn {'on' if help_on else ''}">[[help:21]]</div><div class="tbtn">[[bell:20]]</div><div class="av">UD</div>{extra}</div>"""


def page(body, side_fk='', side_bn=''):
    side = SIDE.replace('{fk}', side_fk).replace('{bn}', side_bn)
    return body.replace('@@SIDE@@', side)


home = """<div class="app">""" + top() + """<div class="mid">@@SIDE@@
<div class="main">
  <div class="h1">Pusat Bantuan</div><div class="sub">Jawaban singkat untuk pekerjaan sehari-hari. Dipilih menurut peran Anda: <b>Keuangan</b>.</div>
  <div class="search">[[search:22:#a8a29e]] Cari: faktur valas, rekonsiliasi, tutup buku, retur… <kbd>/</kbd></div>
  <div class="chips"><span class="chp on">Semua</span><span class="chp">Penjualan</span><span class="chp">Pembelian</span><span class="chp">Stok</span><span class="chp">Akuntansi</span><span class="chp">SDM dan gaji</span><span class="chp">Sistem</span></div>
  <div class="cols">
    <div class="pnl"><h3>Mulai dari sini</h3>
      <div class="art"><span class="tl" style="background:#dcf2e6;color:#146c43">[[check:17]]</span><div style="flex:1">Mengatur aturan akuntansi dan tanggal mulai<small>3 langkah · 4 menit</small></div>[[chev:16:#a8a29e]]</div>
      <div class="art"><span class="tl" style="background:#fcefd0;color:#8a5200">[[receipt:17]]</span><div style="flex:1">Dari pesanan sampai faktur dan pembayaran<small>5 langkah · 6 menit</small></div>[[chev:16:#a8a29e]]</div>
      <div class="art"><span class="tl" style="background:var(--red-100);color:var(--red)">[[file:17]]</span><div style="flex:1">Memeriksa jurnal otomatis yang terbentuk<small>4 langkah · 5 menit</small></div>[[chev:16:#a8a29e]]</div>
    </div>
    <div class="pnl"><h3>Paling sering dicari</h3>
      <div class="art"><span class="tl" style="background:#e0ecf9;color:#1f5a99">[[coin:17]]</span><div style="flex:1">Mencatat faktur dolar dan revaluasi kurs<small>Akuntansi</small></div>[[chev:16:#a8a29e]]</div>
      <div class="art"><span class="tl" style="background:#e0ecf9;color:#1f5a99">[[file:17]]</span><div style="flex:1">Rekonsiliasi bank dari mutasi CSV<small>Akuntansi</small></div>[[chev:16:#a8a29e]]</div>
      <div class="art"><span class="tl" style="background:#e0ecf9;color:#1f5a99">[[file:17]]</span><div style="flex:1">Retur penjualan dan nota kredit<small>Penjualan</small></div>[[chev:16:#a8a29e]]</div>
      <div class="art"><span class="tl" style="background:#e0ecf9;color:#1f5a99">[[wallet:17]]</span><div style="flex:1">Menutup periode dengan kunci tanggal<small>Akuntansi</small></div>[[chev:16:#a8a29e]]</div>
    </div>
    <div style="display:flex;flex-direction:column;gap:18px">
      <div class="pnl"><h3>Yang baru <span class="pill" style="margin-left:6px">3</span></h3>
        <div class="new"><span class="tl" style="width:8px;height:8px;border-radius:50%;background:var(--red);margin-top:6px;flex:none"></span><div><b>Aplikasi mobile</b><span>Absen, servis, persetujuan, gudang di HP · 13 Des</span></div></div>
        <div class="new"><span style="width:8px;height:8px;border-radius:50%;background:var(--red);margin-top:6px;flex:none"></span><div><b>Mata uang asing</b><span>Kurs harian dan revaluasi · 8 Des</span></div></div>
        <div class="new"><span style="width:8px;height:8px;border-radius:50%;background:var(--s3);margin-top:6px;flex:none"></span><div><b>Aset tetap dan rekap PPN</b><span>Penyusutan bulanan · 2 Des</span></div></div>
      </div>
      <div class="pnl" style="background:var(--red-50);box-shadow:none"><h3>Belum ketemu?</h3><div style="color:var(--s6);font-size:13.5px;line-height:1.4">Kirim ke admin lewat WhatsApp. Halaman dan peran Anda ikut terkirim.</div><div style="margin-top:12px"><span class="btnd" style="background:#1f9d62">[[chat:17:#fff]] Tanya admin</span></div></div>
    </div>
  </div>
</div></div></div>"""

invoice = """<div class="app">""" + top(help_on=True) + """<div class="mid">@@SIDE@@
<div class="main">
  <div class="row between" style="display:flex;justify-content:space-between;align-items:flex-start"><div><div class="h1">Faktur Penjualan</div><div class="sub">Tagihan ke pelanggan, pembayaran, dan retur.</div></div><span class="btnd">[[plus:17:#fff]] Buat faktur</span></div>
  <table class="tbl" style="margin-top:20px"><thead><tr><th>No. faktur</th><th>Pelanggan</th><th>Tanggal</th><th class="r">Total</th><th class="r">Sisa</th><th>Status</th></tr></thead><tbody>
  <tr><td><b>INV-2026-0142</b></td><td>RSU Mitra Sehat</td><td>10 Des 2026</td><td class="r">Rp 48.840.000</td><td class="r">Rp 48.840.000</td><td><span class="chip amber">Belum dibayar</span></td></tr>
  <tr><td><b>INV-2026-0141</b></td><td>Klinik Pratama Sentosa</td><td>09 Des 2026</td><td class="r">Rp 12.210.000</td><td class="r">Rp 0</td><td><span class="chip green">Lunas</span></td></tr>
  <tr><td><b>INV-2026-0140</b></td><td>Overseas Clinic</td><td>05 Des 2026</td><td class="r">USD 222,00</td><td class="r">USD 122,00</td><td><span class="chip blue">Sebagian</span></td></tr>
  <tr><td><b>INV-2026-0139</b></td><td>RS Bhakti Husada</td><td>02 Des 2026</td><td class="r">Rp 96.300.000</td><td class="r">Rp 96.300.000</td><td><span class="chip red">Lewat tempo</span></td></tr>
  <tr><td><b>INV-2026-0138</b></td><td>RSU Mitra Sehat</td><td>28 Nov 2026</td><td class="r">Rp 7.770.000</td><td class="r">Rp 0</td><td><span class="chip green">Lunas</span></td></tr>
  </tbody></table>
  <div class="scrim"></div>
  <div class="drawer">
    <div style="display:flex;justify-content:space-between;align-items:center"><div class="chip gray">Bantuan halaman ini</div><span style="color:var(--s5)">[[x:20]]</span></div>
    <div class="h1" style="font-size:22px;margin-top:12px">Membuat faktur dari pesanan</div>
    <div class="sub" style="margin-top:4px">4 langkah · 3 menit</div>
    <div class="st"><span class="stn">1</span><div>Buka <b>Pesanan Penjualan</b> yang sudah dikirim, lalu pilih <b>Buat faktur</b>.</div></div>
    <div class="st"><span class="stn">2</span><div>Periksa baris dan jumlah. Bila pelanggan memakai dolar, mata uang dan kurs terbawa dari pesanan.</div></div>
    <div class="st"><span class="stn">3</span><div>Isi tanggal dan jatuh tempo, lalu <b>Terbitkan</b>. Jurnal piutang dan pendapatan terbentuk otomatis.</div></div>
    <div class="st"><span class="stn">4</span><div>Catat pembayaran lewat <b>Catat pembayaran</b> pada faktur yang sama.</div></div>
    <div class="warn">[[alert:18:#855000]]<span>Yang sering salah: faktur terbit untuk periode yang sudah dikunci. Ubah tanggal buku atau minta kunci dibuka di Aturan Akuntansi.</span></div>
    <div style="display:flex;gap:10px;margin-top:18px"><span class="btnd">Buka artikel lengkap</span><span class="btnd o">[[thumb:16]] Membantu</span></div>
    <div style="margin-top:22px;font-size:12.5px;color:var(--s5);font-weight:600">Artikel terkait</div>
    <div class="art" style="padding:9px 0">Retur penjualan dan nota kredit[[chev:16:#a8a29e]]</div>
    <div class="art" style="padding:9px 0">Mencatat pembayaran sebagian[[chev:16:#a8a29e]]</div>
  </div>
</div></div></div>"""

PAGES = [
    ('06-backoffice-pusat-bantuan', 'Pusat Bantuan', page(home, side_bn='on')),
    ('07-backoffice-bantuan-halaman', 'Bantuan di halaman', page(invoice, side_fk='on')),
]
for slug, title, body in PAGES:
    html = f'<!doctype html><html lang="id"><head><meta charset="utf-8"><title>{title}</title><style>{CSS}</style></head><body>{kit.icons(body)}</body></html>'
    f = HERE / f'd-{slug}.html'
    f.write_text(html)
    subprocess.run(['google-chrome', '--headless=new', '--no-sandbox', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=1.5',
                    '--window-size=1440,900', '--virtual-time-budget=4000', f'--screenshot={OUT / (slug + ".png")}', f'file://{f}'],
                   check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    f.unlink()
    print('ok', slug)
