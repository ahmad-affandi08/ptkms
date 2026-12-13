"""Sembilan layar kelompok 1 (karyawan dan teknisi). Data di dalamnya contoh, bukan data nyata."""
import kit
from kit import phone, ic

kit.CSS += r"""
.hero{position:relative;border-radius:30px;padding:20px;color:#fff;overflow:hidden;
  background:linear-gradient(155deg,#c43c3f 0%,#a02e31 52%,#6c2225 100%);box-shadow:0 28px 40px -24px rgba(152,42,45,.85)}
.hero .rings{position:absolute;right:-96px;top:-110px;opacity:.28}
.hero .big{font-family:'BSC';font-weight:700;font-size:70px;line-height:1;letter-spacing:-1.5px;font-variant-numeric:tabular-nums}
.hero .chip{background:rgba(255,255,255,.18);color:#fff}
.qa{display:grid;grid-template-columns:repeat(4,1fr);gap:6px}
.qa .t{width:60px;height:60px;border-radius:22px;margin:0 auto 8px;display:flex;align-items:center;justify-content:center}
.qa>div{text-align:center;font-size:13.5px;font-weight:500}
.job{display:flex;gap:14px}
.job .tm{width:54px;flex:none}
.job .tm .num{font-size:23px;line-height:1}
.hdr{display:flex;align-items:center;justify-content:space-between;height:48px;margin-bottom:6px}
.hdr .mid{text-align:center}
.photo{width:109px;height:109px;border-radius:20px;position:relative;overflow:hidden;flex:none;display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,.85)}
.photo .ts{position:absolute;left:7px;bottom:7px;background:rgba(0,0,0,.45);color:#fff;font-size:11px;font-weight:600;padding:2px 7px;border-radius:9px}
.photo.add{background:#fff;box-shadow:inset 0 0 0 1.8px var(--s3);color:var(--s5);flex-direction:column;gap:4px;font-size:12.5px;font-weight:600}
.tg{display:flex;align-items:center;justify-content:space-between;height:46px}
.tg+.tg{border-top:1px solid var(--s2)}
.tg span{font-size:15.5px;font-weight:500}
.sheet{position:absolute;left:0;right:0;bottom:0;top:128px;background:#fff;border-radius:34px 34px 0 0;padding:10px 20px 34px;z-index:36;
  box-shadow:0 -20px 60px rgba(0,0,0,.25);display:flex;flex-direction:column}
.dim{position:absolute;inset:0;background:rgba(28,25,23,.5);z-index:35}
.grab{width:42px;height:5px;border-radius:3px;background:var(--s3);margin:0 auto 14px}
.day{flex:1;height:62px;border-radius:16px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;background:var(--s1);font-size:12px;color:var(--s5);font-weight:500}
.day b{font-family:'BSC';font-size:20px;font-weight:700;color:var(--ink)}
.day.on{background:var(--red);color:rgba(255,255,255,.85)}.day.on b{color:#fff}
.day.off{background:repeating-linear-gradient(135deg,#f1efed,#f1efed 5px,#e9e6e3 5px,#e9e6e3 10px)}
.st{display:flex;justify-content:space-between;position:relative}
.st::before{content:'';position:absolute;left:18px;right:18px;top:15px;height:3px;background:var(--s2);border-radius:2px}
.st .s{position:relative;display:flex;flex-direction:column;align-items:center;gap:7px;font-size:11.5px;font-weight:600;color:var(--s5);width:25%;text-align:center;line-height:1.15}
.st .s .c{width:32px;height:32px;border-radius:16px;background:#fff;box-shadow:inset 0 0 0 2.5px var(--s3);display:flex;align-items:center;justify-content:center;color:#fff}
.st .s.d .c{background:var(--red);box-shadow:none}.st .s.d{color:var(--ink)}
.st .s.n .c{box-shadow:inset 0 0 0 3px var(--red),0 0 0 5px var(--red-100);background:#fff}.st .s.n{color:var(--red)}
.ln{display:flex;justify-content:space-between;align-items:center;height:30px;font-size:15px}
.ln span:last-child{font-weight:600;font-variant-numeric:tabular-nums}
.ln.tot{border-top:1px dashed var(--s3);margin-top:4px;padding-top:2px;height:36px}
.nota{display:flex;align-items:center;gap:12px;height:52px}
.nota+.nota{border-top:1px solid var(--s2)}
"""


def ring(pct, size=76, stroke=9, color='#b83336', track='#f6cccd'):
    r = (size - stroke) / 2
    c = 2 * 3.14159 * r
    return (f'<svg width="{size}" height="{size}" viewBox="0 0 {size} {size}" style="transform:rotate(-90deg)"><circle cx="{size/2}" cy="{size/2}" r="{r}" fill="none" stroke="{track}" stroke-width="{stroke}"/>'
            f'<circle cx="{size/2}" cy="{size/2}" r="{r}" fill="none" stroke="{color}" stroke-width="{stroke}" stroke-linecap="round" stroke-dasharray="{c*pct:.1f} {c:.1f}"/></svg>')


def photo(a, b, label, icon='pulse'):
    return (f'<div class="photo" style="background:linear-gradient(150deg,{a},{b})">[[{icon}:34:rgba(255,255,255,.8)]]<span class="ts">{label}</span></div>')


# 1. Beranda ---------------------------------------------------------------
beranda = phone('''
<div class="row between">
  <div class="row gap12"><div class="avatar">RP</div><div><div class="t-s">Selamat pagi</div><div class="t-h2">Rizky Pratama</div></div></div>
  <div class="iconbtn">[[bell:22]]<span class="dot"></span></div>
</div>
<div class="hero mt16">
  <svg class="rings" width="260" height="260" viewBox="0 0 260 260" fill="none" stroke="#fff"><circle cx="130" cy="130" r="40" stroke-width="1.5"/><circle cx="130" cy="130" r="72" stroke-width="1.5"/><circle cx="130" cy="130" r="104" stroke-width="1.5"/><circle cx="130" cy="130" r="128" stroke-width="1.5"/></svg>
  <div class="row between" style="position:relative"><span style="font-size:14.5px;opacity:.9">Senin, 14 Desember</span><span class="chip">Shift 08.00 – 17.00</span></div>
  <div class="big mt16" style="position:relative">07:52</div>
  <div class="mt6" style="font-size:15px;opacity:.88;position:relative">Belum absen masuk</div>
  <div class="btn light mt16" style="position:relative">[[login:22]] Absen masuk</div>
  <div class="row gap8 mt12" style="font-size:13px;opacity:.9;position:relative"><span style="width:8px;height:8px;border-radius:4px;background:#7ee2a8"></span>Kantor Pusat, 18 m dari titik absen</div>
</div>
<div class="qa mt20">
  <div><div class="t" style="background:#fbe6e6;color:#b83336">[[calendar:27]]</div>Cuti</div>
  <div><div class="t" style="background:#e0ecf9;color:#1f5a99">[[moon:27]]</div>Lembur</div>
  <div><div class="t" style="background:#fcefd0;color:#8a5200">[[plane:27]]</div>Dinas</div>
  <div><div class="t" style="background:#dcf2e6;color:#146c43">[[wallet:27]]</div>Slip gaji</div>
</div>
<div class="sec"><span class="t-h2">Servis hari ini</span><a>Lihat semua</a></div>
<div class="card" style="padding:6px 16px">
  <div class="row gap12" style="height:70px"><div class="tile r">[[pulse:24]]</div><div class="col" style="flex:1"><div class="t-h3">Servis berkala patient monitor</div><div class="t-s">RSU Mitra Sehat · ICU</div></div><span class="chip gray">09.30</span></div>
  <div style="height:1px;background:var(--s2)"></div>
  <div class="row gap12" style="height:70px"><div class="tile b">[[pulse:24]]</div><div class="col" style="flex:1"><div class="t-h3">Kalibrasi USG 4D</div><div class="t-s">Klinik Pratama Sentosa</div></div><span class="chip gray">13.00</span></div>
</div>
''', active='home')

# 2. Absen -----------------------------------------------------------------
MAP = '''
<svg width="390" height="300" viewBox="0 0 390 300" style="position:absolute;top:0;left:0" xmlns="http://www.w3.org/2000/svg">
<rect width="390" height="300" fill="#ebe7e1"/>
<g fill="#f7f4ef"><rect x="-10" y="70" width="110" height="64" rx="8"/><rect x="118" y="60" width="90" height="80" rx="8"/><rect x="230" y="78" width="170" height="56" rx="8"/>
<rect x="-10" y="168" width="84" height="80" rx="8"/><rect x="92" y="170" width="106" height="70" rx="8"/><rect x="218" y="162" width="84" height="90" rx="8"/><rect x="318" y="160" width="90" height="100" rx="8"/></g>
<path d="M230 40c40 6 90 -4 170 20v-60h-170z" fill="#d7e5d0"/><path d="M-10 268c60-14 100 2 150 14l-8 30h-142z" fill="#d7e5d0"/>
<g stroke="#fff" stroke-width="16" fill="none"><path d="M-10 150H400"/><path d="M108 40V310"/><path d="M212 40V310"/></g>
<g stroke="#fff" stroke-width="8" fill="none"><path d="M-10 54H400"/><path d="M-10 254H400"/><path d="M308 40V310"/></g>
<g stroke="#dcd6cd" stroke-width="1" fill="none" stroke-dasharray="7 7"><path d="M-10 150H400"/><path d="M108 40V310"/><path d="M212 40V310"/></g>
<circle cx="160" cy="150" r="92" fill="rgba(184,51,54,.13)" stroke="#b83336" stroke-width="2" stroke-dasharray="7 6"/>
<circle cx="160" cy="150" r="9" fill="#fff"/><circle cx="160" cy="150" r="6" fill="#b83336"/>
<circle cx="204" cy="176" r="26" fill="rgba(47,111,181,.16)"/><circle cx="204" cy="176" r="9" fill="#2f6fb5" stroke="#fff" stroke-width="3.5"/>
</svg>
<div style="position:absolute;left:96px;top:112px;background:#1c1917;color:#fff;font-size:12.5px;font-weight:600;padding:5px 10px;border-radius:10px;white-space:nowrap">Kantor Pusat KMS</div>
'''
RING = '''
<div style="position:absolute;left:50%;top:214px;width:236px;height:236px;margin-left:-118px;z-index:6">
  <div style="position:absolute;inset:0;border-radius:50%;background:rgba(184,51,54,.08)"></div>
  <div style="position:absolute;inset:20px;border-radius:50%;background:rgba(184,51,54,.13)"></div>
  <div style="position:absolute;inset:40px;border-radius:50%;background:#fff;box-shadow:0 20px 40px -14px rgba(28,25,23,.35)"></div>
  <div style="position:absolute;inset:50px;border-radius:50%;background:linear-gradient(160deg,#c93f42,#a02e31);display:flex;flex-direction:column;align-items:center;justify-content:center;color:#fff;gap:6px;box-shadow:0 12px 24px -8px rgba(184,51,54,.8)">
    [[login:38:#fff]]<span style="font-size:20px;font-weight:600">Masuk</span></div>
</div>'''
absen = phone('''
<div style="height:392px"></div>
<div class="col" style="align-items:center;text-align:center"><div class="num" style="font-size:30px;line-height:1">07:52</div><div class="t-s mt4">Ketuk tombol untuk absen masuk</div></div>
<div class="row gap10 mt16">
  <div class="card row gap10" style="flex:1;padding:12px"><div class="tile g" style="width:40px;height:40px;border-radius:14px">[[check:22]]</div><div class="col"><div class="t-h3" style="font-size:15px">Lokasi</div><div class="t-xs">Dalam radius 18 m</div></div></div>
  <div class="card row gap10" style="flex:1;padding:12px"><div class="tile r" style="width:40px;height:40px;border-radius:14px">[[camera:22]]</div><div class="col"><div class="t-h3" style="font-size:15px">Selfie</div><div class="t-xs">Saat absen</div></div></div>
</div>
<div class="card mt12 row between" style="padding:14px 8px">
  <div class="col" style="flex:1;align-items:center"><span class="t-xs">Masuk</span><span class="num" style="font-size:23px">--:--</span></div>
  <div style="width:1px;height:34px;background:var(--s2)"></div>
  <div class="col" style="flex:1;align-items:center"><span class="t-xs">Pulang</span><span class="num" style="font-size:23px">--:--</span></div>
  <div style="width:1px;height:34px;background:var(--s2)"></div>
  <div class="col" style="flex:1;align-items:center"><span class="t-xs">Jam kerja</span><span class="num" style="font-size:23px">0j 00m</span></div>
</div>
''', active='absen', raw_top=MAP + '''
<div class="row between" style="position:absolute;top:62px;left:20px;right:20px;z-index:6">
  <div class="chip" style="height:34px;padding:0 14px;background:rgba(255,255,255,.92);color:var(--ink);font-size:14px;box-shadow:0 6px 16px -8px rgba(0,0,0,.3)">Senin, 14 Desember</div>
  <div class="chip green" style="height:34px;padding:0 14px;font-size:14px;box-shadow:0 6px 16px -8px rgba(0,0,0,.25)"><span style="width:8px;height:8px;border-radius:4px;background:#1f9d62"></span>GPS akurat ±6 m</div>
</div>''' + RING)

# 3. Servis: daftar --------------------------------------------------------
servis = phone('''
<div class="row between"><div><div class="t-h1">Servis</div><div class="t-s mt4">3 tugas hari ini</div></div><div class="iconbtn">[[filter:22]]</div></div>
<div class="seg mt16"><div class="on">Hari ini</div><div>Mendatang</div><div>Selesai</div></div>
<div class="card mt16" style="box-shadow:inset 0 0 0 2px var(--red),0 14px 28px -14px rgba(184,51,54,.5)">
  <div class="job"><div class="tm"><div class="num">09.30</div><div class="t-xs mt4">WIB</div></div>
    <div class="col" style="flex:1"><div class="t-h3">Servis berkala patient monitor</div><div class="t-s mt4">RSU Mitra Sehat · ICU lantai 3</div>
      <div class="row gap6 mt10"><span class="chip blue">[[nav:13]] Dalam perjalanan · 12 mnt</span><span class="chip gray">Preventif</span></div></div></div>
  <div class="row gap10 mt14"><div class="btn soft sm" style="flex:1">[[nav:18]] Navigasi</div><div class="btn sm" style="flex:1.3">Mulai servis</div></div>
</div>
<div class="card mt12"><div class="job"><div class="tm"><div class="num">13.00</div><div class="t-xs mt4">WIB</div></div>
  <div class="col" style="flex:1"><div class="t-h3">Kalibrasi USG 4D</div><div class="t-s mt4">Klinik Pratama Sentosa · Poli kandungan</div>
  <div class="row gap6 mt10"><span class="chip gray">Dijadwalkan</span><span class="chip gray">Preventif</span></div></div></div></div>
<div class="card mt12"><div class="job"><div class="tm"><div class="num">15.30</div><div class="t-xs mt4">WIB</div></div>
  <div class="col" style="flex:1"><div class="t-h3">Ventilator, alarm tekanan sering bunyi</div><div class="t-s mt4">RS Bhakti Husada · IGD</div>
  <div class="row gap6 mt10"><span class="chip red">Mendesak</span><span class="chip gray">Korektif</span></div></div></div></div>
<div class="card mt12 row between" style="padding:14px 16px"><div class="row gap12"><div class="tile g">[[check:23]]</div><div class="col"><div class="t-h3">2 laporan terkirim kemarin</div><div class="t-s">Menunggu tinjauan kantor</div></div></div>[[chev:20:#a8a29e]]</div>
''', active='servis')

# 4. Laporan servis: foto dan temuan ---------------------------------------
STEPS4 = '<div class="steps mt4"><i class="on"></i><i class="on"></i><i class="on"></i><i></i></div>'
laporan = phone(f'''
<div class="hdr"><div class="iconbtn">[[back:22]]</div><div class="mid"><div class="t-h3">Laporan servis</div><div class="t-xs">SRV-2026-0412</div></div><span class="chip green">[[check:13]] Tersimpan</span></div>
{STEPS4}
<div class="row between mt6" style="font-size:12px;color:var(--s5);font-weight:500"><span>Info</span><span>Pemeriksaan</span><span style="color:var(--red);font-weight:600">Foto dan temuan</span><span>Tanda tangan</span></div>
<div class="card row gap12 mt14"><div class="tile r">[[pulse:24]]</div><div class="col"><div class="t-h3">Patient monitor</div><div class="t-s">SN PM-20418 · RSU Mitra Sehat</div></div></div>
<div class="sec" style="margin-top:18px"><span class="t-h2">Hasil pemeriksaan</span></div>
<div class="card" style="padding:4px 16px">
  <div class="tg"><span>Kondisi fisik baik</span><div class="sw on"></div></div>
  <div class="tg"><span>Kalibrasi sesuai standar</span><div class="sw on"></div></div>
  <div class="tg"><span>Perlu ganti suku cadang</span><div class="sw"></div></div>
</div>
<div class="sec" style="margin-top:18px"><span class="t-h2">Foto</span><a>3 dari 6</a></div>
<div class="row gap10">{photo('#8a8f98','#4f565f','09.41')}{photo('#a89a8c','#6b5f55','09.52','wrench')}<div class="photo add">[[camera:26]]Tambah</div></div>
<div class="field mt14"><div class="l">Catatan teknisi</div><div class="v" style="font-weight:500;font-size:15px;color:var(--s6)">Filter debu dibersihkan, kabel EKG diganti.</div></div>
''', dock='<div class="dock"><div class="btn">Lanjut ke tanda tangan [[chev:20:#fff]]</div></div>')

# 5. Tanda tangan pelanggan ------------------------------------------------
STEPS5 = '<div class="steps mt4"><i class="on"></i><i class="on"></i><i class="on"></i><i class="on"></i></div>'
ttd = phone(f'''
<div class="hdr"><div class="iconbtn">[[back:22]]</div><div class="mid"><div class="t-h3">Tanda tangan</div><div class="t-xs">SRV-2026-0412</div></div><div style="width:44px"></div></div>
{STEPS5}
<div class="t-s mt12">Pelanggan menandatangani sebagai bukti pekerjaan selesai dan alat berfungsi.</div>
<div class="card mt12" style="padding:0;height:318px;position:relative;overflow:hidden">
  <div style="position:absolute;left:22px;right:22px;bottom:78px;border-top:1.5px dashed var(--s3)"></div>
  <div style="position:absolute;left:22px;bottom:50px;font-size:13px;color:var(--s4)">Tanda tangan di sini</div>
  <svg width="350" height="232" viewBox="0 0 350 232" fill="none" stroke="#1c1917" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round" style="position:absolute;left:0;top:40px">
    <path d="M52 150c18-52 34-94 52-92 22 2-6 74-2 82 6 12 30-60 46-62 14-2-2 46 8 52 12 6 32-40 48-38 12 2 4 30 16 32 14 2 32-18 44-22"/><path d="M72 160c60 8 130 2 214-12" stroke-width="2.2"/></svg>
  <div class="chip gray" style="position:absolute;right:12px;top:12px;height:30px">[[x:14]] Hapus</div>
</div>
<div class="row gap10 mt12"><div class="field" style="flex:1.2"><div class="l">Nama</div><div class="v" style="font-size:15px">Ns. Dewi Lestari</div></div><div class="field" style="flex:1"><div class="l">Jabatan</div><div class="v" style="font-size:15px">Kepala ruang ICU</div></div></div>
<div class="card mt12 row between" style="padding:14px 8px">
  <div class="col" style="flex:1;align-items:center"><span class="t-xs">Tiba</span><span class="num" style="font-size:21px">09.34</span></div>
  <div style="width:1px;height:32px;background:var(--s2)"></div>
  <div class="col" style="flex:1;align-items:center"><span class="t-xs">Selesai</span><span class="num" style="font-size:21px">11.10</span></div>
  <div style="width:1px;height:32px;background:var(--s2)"></div>
  <div class="col" style="flex:1;align-items:center"><span class="t-xs">Durasi</span><span class="num" style="font-size:21px">1j 36m</span></div>
</div>
''', dock='<div class="dock"><div class="btn">[[check:22:#fff]] Selesaikan laporan</div></div>')

# 6. Pengajuan -------------------------------------------------------------
def item(tile, icon, title, sub, chip):
    return (f'<div class="card row gap12" style="padding:13px 14px"><div class="tile {tile}">[[{icon}:23]]</div><div class="col" style="flex:1"><div class="t-h3">{title}</div>'
            f'<div class="t-s mt4">{sub}</div></div>{chip}</div>')


LIST6 = '''
<div class="row between"><div class="t-h1">Pengajuan</div><div class="iconbtn">[[filter:22]]</div></div>
<div class="card row gap14 mt14" style="padding:14px 16px">
  <div style="position:relative;width:76px;height:76px;flex:none">''' + ring(8 / 12) + '''<div class="col" style="position:absolute;inset:0;align-items:center;justify-content:center"><span class="num" style="font-size:25px;line-height:1">8</span><span class="t-xs" style="font-size:11px">hari</span></div></div>
  <div class="col"><div class="t-h3">Sisa cuti tahunan</div><div class="t-s mt4">8 dari 12 hari, berlaku sampai 31 Des</div></div>
</div>
<div class="seg mt14"><div class="on">Semua</div><div>Cuti</div><div>Lembur</div><div>Koreksi</div></div>
<div class="col gap10 mt14">''' + item('r', 'calendar', 'Cuti tahunan', '22 – 24 Des · 3 hari', '<span class="chip amber">Menunggu</span>') \
    + item('b', 'moon', 'Lembur', 'Sab 12 Des · 3 jam', '<span class="chip green">Disetujui</span>') \
    + item('s', 'edit', 'Koreksi absensi', 'Kam 10 Des · lupa absen pulang', '<span class="chip green">Disetujui</span>') \
    + item('a', 'plane', 'Dinas ke Surabaya', '16 – 18 Des · 3 hari', '<span class="chip blue">Berjalan</span>') \
    + item('r', 'calendar', 'Cuti sakit', '2 Nov · 1 hari', '<span class="chip green">Disetujui</span>') + '</div>'

FAB = '<div class="btn sm" style="position:absolute;right:20px;bottom:108px;height:52px;border-radius:26px;padding:0 22px;z-index:26;box-shadow:0 16px 26px -10px rgba(184,51,54,.75);font-size:15.5px">[[plus:20:#fff]] Buat pengajuan</div>'
pengajuan = phone(LIST6, active='ajuan', overlay=FAB)

# 7. Form cuti (lembar bawah) ----------------------------------------------
sheet = '''
<div class="dim"></div>
<div class="sheet">
  <div class="grab"></div>
  <div class="row between"><div class="t-h1" style="font-size:26px">Ajukan cuti</div><div class="iconbtn" style="width:38px;height:38px;box-shadow:none;background:var(--s1)">[[x:19]]</div></div>
  <div class="seg mt12"><div class="on">Cuti</div><div>Lembur</div><div>Koreksi</div></div>
  <div class="field mt12 row between"><div><div class="l">Jenis cuti</div><div class="v">Cuti tahunan</div></div>[[chev:20:#a8a29e]]</div>
  <div class="row gap10 mt10"><div class="field" style="flex:1"><div class="l">Mulai</div><div class="v">Sel, 22 Des</div></div><div class="field" style="flex:1"><div class="l">Selesai</div><div class="v">Kam, 24 Des</div></div></div>
  <div class="row gap6 mt10"><div class="day on">Sel<b>22</b></div><div class="day on">Rab<b>23</b></div><div class="day on">Kam<b>24</b></div><div class="day off">Jum<b>25</b></div><div class="day off">Sab<b>26</b></div></div>
  <div class="row gap8 mt10" style="font-size:14px;color:#116140;font-weight:600;background:#e9f6ef;border-radius:14px;padding:10px 12px">[[check:18:#116140]] 3 hari kerja · sisa cuti jadi 5 hari</div>
  <div class="field mt10"><div class="l">Alasan</div><div class="v" style="font-weight:500">Acara keluarga di luar kota</div></div>
  <div class="row gap10 mt14" style="font-size:13.5px;color:var(--s5)"><div class="avatar" style="width:34px;height:34px;font-size:13px">BS</div>Diteruskan ke Budi Santoso, atasan langsung</div>
  <div class="btn" style="margin-top:auto">Kirim pengajuan</div>
</div>'''
form_cuti = phone(LIST6, active='ajuan', overlay=sheet)

# 8. Perjalanan dinas ------------------------------------------------------
dinas = phone('''
<div class="hdr"><div class="iconbtn">[[back:22]]</div><div class="mid"><div class="t-h3">Perjalanan dinas</div><div class="t-xs">DNS-2026-0087</div></div><span class="chip blue">Berjalan</span></div>
<div class="card mt6">
  <div class="row between"><div><div class="t-h1" style="font-size:28px">Surabaya</div><div class="t-s mt4">Instalasi alat · RS Bhakti Husada</div></div><div class="col" style="text-align:right"><span class="t-h3">16 – 18 Des</span><span class="t-xs">3 hari</span></div></div>
  <div class="st mt16">
    <div class="s d"><div class="c">[[check:17]]</div>Diajukan</div><div class="s d"><div class="c">[[check:17]]</div>Disetujui</div>
    <div class="s n"><div class="c"><span style="width:10px;height:10px;border-radius:5px;background:var(--red)"></span></div>Berjalan</div><div class="s"><div class="c"></div>Pertanggung-jawaban</div>
  </div>
</div>
<div class="card mt12">
  <div class="row between"><span class="t-s">Uang muka</span><span class="t-xs">Terpakai 84%</span></div>
  <div class="num mt4" style="font-size:34px;line-height:1">Rp 3.500.000</div>
  <div style="height:9px;border-radius:5px;background:#f6cccd;margin-top:12px;overflow:hidden"><div style="width:84%;height:100%;border-radius:5px;background:var(--red)"></div></div>
  <div class="row between mt8" style="font-size:13.5px"><span style="color:var(--s5)">Terpakai Rp 2.955.000</span><span style="font-weight:600">Sisa Rp 545.000</span></div>
</div>
<div class="sec" style="margin-top:18px"><span class="t-h2">Nota</span><a class="row gap4" style="display:flex">[[camera:17:#b83336]] Foto nota</a></div>
<div class="card" style="padding:2px 14px">
  <div class="nota"><div class="tile s" style="width:38px;height:38px;border-radius:13px">[[train:20]]</div><div class="col" style="flex:1"><div class="t-h3" style="font-size:15px">Tiket kereta pergi-pulang</div><div class="t-xs">16 Des</div></div><span style="font-weight:600">1.150.000</span></div>
  <div class="nota"><div class="tile s" style="width:38px;height:38px;border-radius:13px">[[bed:20]]</div><div class="col" style="flex:1"><div class="t-h3" style="font-size:15px">Hotel 2 malam</div><div class="t-xs">16 – 18 Des</div></div><span style="font-weight:600">1.200.000</span></div>
  <div class="nota"><div class="tile s" style="width:38px;height:38px;border-radius:13px">[[car:20]]</div><div class="col" style="flex:1"><div class="t-h3" style="font-size:15px">Taksi dari dan ke stasiun</div><div class="t-xs">16 dan 18 Des</div></div><span style="font-weight:600">185.000</span></div>
  <div class="nota"><div class="tile s" style="width:38px;height:38px;border-radius:13px">[[fork:20]]</div><div class="col" style="flex:1"><div class="t-h3" style="font-size:15px">Makan</div><div class="t-xs">16 – 18 Des</div></div><span style="font-weight:600">420.000</span></div>
</div>
''', dock='<div class="dock"><div class="btn">Kirim pertanggungjawaban</div></div>')

# 9. Slip gaji -------------------------------------------------------------
slip = phone('''
<div class="hdr"><div class="iconbtn">[[back:22]]</div><div class="t-h3">Slip gaji</div><div class="iconbtn">[[down:22]]</div></div>
<div class="row gap8 mt4"><span class="chip gray" style="height:34px;padding:0 16px;font-size:14px">Sep</span><span class="chip gray" style="height:34px;padding:0 16px;font-size:14px">Okt</span>
 <span class="chip" style="height:34px;padding:0 16px;font-size:14px;background:var(--ink);color:#fff">Nov 2026</span><span class="chip gray" style="height:34px;padding:0 16px;font-size:14px;opacity:.55">Des</span></div>
<div class="mt14" style="border-radius:30px;padding:20px;color:#fff;background:linear-gradient(160deg,#2b2623,#14110f);position:relative;overflow:hidden;box-shadow:0 26px 40px -26px rgba(0,0,0,.8)">
  <svg width="220" height="220" viewBox="0 0 220 220" fill="none" stroke="#fff" style="position:absolute;right:-70px;top:-80px;opacity:.1"><circle cx="110" cy="110" r="40" stroke-width="1.5"/><circle cx="110" cy="110" r="72" stroke-width="1.5"/><circle cx="110" cy="110" r="104" stroke-width="1.5"/></svg>
  <div class="row between" style="position:relative"><span style="font-size:14.5px;opacity:.75">Gaji bersih November</span><span class="chip" style="background:rgba(126,226,168,.18);color:#8ee9b5">Dibayar 25 Nov</span></div>
  <div class="row gap10 mt8" style="position:relative"><div class="num" style="font-size:44px;line-height:1.05;letter-spacing:-.5px">Rp 8.480.000</div><span style="opacity:.6">[[eye:22]]</span></div>
  <div style="display:flex;height:8px;border-radius:4px;overflow:hidden;margin-top:16px;gap:3px;position:relative"><div style="flex:93;background:#e05a5d;border-radius:4px"></div><div style="flex:7;background:#7a746f;border-radius:4px"></div></div>
  <div class="row between mt8" style="font-size:13px;opacity:.8;position:relative"><span>Pendapatan 9.104.000</span><span>Potongan 624.000</span></div>
</div>
<div class="card mt12" style="padding:12px 16px"><div class="t-h3" style="margin-bottom:2px">Pendapatan</div>
  <div class="ln"><span>Gaji pokok</span><span>6.500.000</span></div><div class="ln"><span>Tunjangan transport</span><span>800.000</span></div>
  <div class="ln"><span>Tunjangan makan, 22 hari</span><span>704.000</span></div><div class="ln"><span>Lembur, 11 jam</span><span>1.100.000</span></div>
  <div class="ln tot"><span style="font-weight:600">Total</span><span>9.104.000</span></div></div>
<div class="card mt12" style="padding:12px 16px"><div class="t-h3" style="margin-bottom:2px">Potongan</div>
  <div class="ln"><span>BPJS Kesehatan 1%</span><span>65.000</span></div><div class="ln"><span>BPJS JHT 2%</span><span>130.000</span></div>
  <div class="ln"><span>BPJS JP 1%</span><span>65.000</span></div><div class="ln"><span>PPh 21</span><span>364.000</span></div></div>
''', dock='<div class="dock" style="padding-top:10px"><div class="btn">[[down:22:#fff]] Unduh slip PDF</div></div>')

SCREENS = [
    ('01-beranda', 'Beranda', 'absen masuk dan jalan pintas', beranda),
    ('02-absen', 'Absen', 'lokasi, selfie, satu ketukan', absen),
    ('03-servis-daftar', 'Servis', 'tugas teknisi hari ini', servis),
    ('04-laporan-servis', 'Laporan servis', 'foto dan temuan', laporan),
    ('05-tanda-tangan', 'Tanda tangan pelanggan', 'menutup laporan', ttd),
    ('06-pengajuan', 'Pengajuan', 'cuti, lembur, koreksi, dinas', pengajuan),
    ('07-ajukan-cuti', 'Ajukan cuti', 'lembar bawah', form_cuti),
    ('08-perjalanan-dinas', 'Perjalanan dinas', 'uang muka dan nota', dinas),
    ('09-slip-gaji', 'Slip gaji', 'rincian per bulan', slip),
]
