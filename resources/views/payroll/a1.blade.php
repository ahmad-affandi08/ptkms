@php($rp = fn ($v) => \App\Support\Money::rp($v))
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>Ringkasan Bukti Potong PPh 21 {{ $person['name'] }} {{ $year }}</title>@include('pdf.partials.head')
<style>
    body { font-size: 10.5px; line-height: 1.35; }
    .id { border: 1px solid #000; margin-bottom: 8px; }
    .id h3, .calc h3 { font-size: 9.5px; text-transform: uppercase; letter-spacing: .1em; padding: 3px 7px; border-bottom: 1px solid #000; }
    .id table td { padding: 2px 7px; vertical-align: top; }
    .id table td:first-child { width: 26%; color: #333; }
    .calc { width: 100%; border: 1px solid #000; }
    .calc td { padding: 3px 7px; border-bottom: .5px solid #000; vertical-align: top; }
    .calc td.no { width: 8%; color: #333; white-space: nowrap; }
    .calc tr.head td { font-weight: 800; text-transform: uppercase; font-size: 9.5px; letter-spacing: .06em; border-top: 1px solid #000; border-bottom: 1px solid #000; }
    .calc tr.sum td { font-weight: 700; }
    .calc .na { color: #333; font-style: italic; }
    .estimate { border: 2px solid #000; padding: 6px 9px; margin-bottom: 8px; font-weight: 700; }
    .estimate span { font-weight: 400; }
    .notes { margin-top: 10px; border-top: 1px solid #000; padding-top: 6px; font-size: 9.5px; color: #333; }
    .notes p + p { margin-top: 3px; }
</style></head>
<body>
@include('pdf.partials.letterhead')
@if ($estimate)
    <div class="estimate">PERKIRAAN <span>Masa pajak terakhir (Desember, atau bulan karyawan berhenti) tahun {{ $year }} belum dihitung di sistem. Angka di bawah dihitung ulang dari penghasilan dan PPh 21 sampai masa {{ sprintf('%02d', $row['last_month']) }}, memakai aturan yang sama dengan masa pajak terakhir, dan akan berubah setelah periode terakhir dihitung dan disetujui.</span></div>
@endif

<div class="id">
    <h3>Pemotong pajak</h3>
    <table>
        <tr><td>Nama pemotong</td><td><strong>{{ $company['company_name'] ?? 'PT Kanda Medical Solutions Indonesia' }}</strong></td></tr>
        <tr><td>NPWP pemotong</td><td>{{ filled($company['company_npwp'] ?? null) ? $company['company_npwp'] : 'Belum diisi (Pengaturan Situs)' }}</td></tr>
    </table>
</div>
<div class="id">
    <h3>Identitas penerima penghasilan</h3>
    <table>
        <tr><td>NPWP</td><td>{{ $person['npwp'] }}</td></tr>
        <tr><td>NIK</td><td>{{ $person['nik'] }}</td></tr>
        <tr><td>Nama</td><td><strong>{{ $person['name'] }}</strong>@if ($row['employee_no']) (No. induk {{ $row['employee_no'] }})@endif</td></tr>
        <tr><td>Alamat</td><td style="white-space:pre-line">{{ filled($person['address']) ? $person['address'] : 'Belum diisi' }}</td></tr>
        <tr><td>Jenis kelamin</td><td>{{ $person['gender'] ?? 'Belum diisi' }}</td></tr>
        <tr><td>Status / tanggungan (PTKP)</td><td>{{ $person['status'] }}</td></tr>
        <tr><td>Nama jabatan</td><td>{{ filled($person['job_title']) ? $person['job_title'] : 'Belum diisi' }}</td></tr>
        <tr><td>Kode objek pajak</td><td>21-100-01 (pegawai tetap)</td></tr>
    </table>
</div>

<table class="calc">
    <tr class="head"><td colspan="2">Rincian penghasilan dan penghitungan PPh Pasal 21</td><td class="num">Jumlah (Rp)</td></tr>
    <tr class="head"><td colspan="3" style="border-top:0">Penghasilan bruto</td></tr>
    <tr class="sum"><td class="no">8</td><td>Jumlah penghasilan bruto <span class="muted">(baris 1 s.d. 7 tidak dirinci di sistem ini)</span></td><td class="num">{{ $rp($f['gross']) }}</td></tr>
    <tr class="head"><td colspan="3">Pengurangan</td></tr>
    <tr><td class="no">9</td><td>Biaya jabatan</td><td class="num">{{ $rp($f['job_cost']) }}</td></tr>
    <tr><td class="no">10</td><td>Iuran terkait pensiun atau hari tua (JHT dan JP bagian pegawai)</td><td class="num">{{ $rp($f['deductions']) }}</td></tr>
    <tr><td class="no">11</td><td>Zakat/sumbangan keagamaan wajib yang dibayarkan melalui pemberi kerja</td><td class="num na">tidak didukung sistem</td></tr>
    <tr class="sum"><td class="no">12</td><td>Jumlah pengurangan (9 s.d. 11)</td><td class="num">{{ $rp($f['job_cost'] + $f['deductions']) }}</td></tr>
    <tr class="head"><td colspan="3">Penghitungan PPh Pasal 21</td></tr>
    <tr class="sum"><td class="no">13</td><td>Jumlah penghasilan neto (8 - 12)</td><td class="num">{{ $rp($f['net']) }}</td></tr>
    <tr><td class="no">14</td><td>Penghasilan neto masa pajak sebelumnya (pegawai pindahan)</td><td class="num na">tidak dihitung</td></tr>
    <tr><td class="no">15</td><td>Penghasilan neto untuk penghitungan PPh Pasal 21 (setahun/disetahunkan)</td><td class="num">{{ $rp($f['net']) }}</td></tr>
    <tr><td class="no">16</td><td>Penghasilan tidak kena pajak (PTKP)</td><td class="num">{{ $rp($f['ptkp']) }}</td></tr>
    <tr class="sum"><td class="no">17</td><td>Penghasilan kena pajak setahun (15 - 16, dibulatkan ke bawah ribuan penuh)</td><td class="num">{{ $rp($f['taxable']) }}</td></tr>
    <tr><td class="no">18</td><td>PPh Pasal 21 atas penghasilan kena pajak setahun</td><td class="num">{{ $rp($f['annual_tax']) }}</td></tr>
    <tr><td class="no">19</td><td>PPh Pasal 21 yang telah dipotong pemberi kerja sebelumnya (pegawai pindahan)</td><td class="num na">tidak dihitung</td></tr>
    <tr class="sum"><td class="no">21</td><td>PPh Pasal 21 terutang (18 - 19 - 20)</td><td class="num">{{ $rp($f['annual_tax']) }}</td></tr>
    <tr><td class="no">22a</td><td>PPh Pasal 21 yang telah dipotong pada selain masa pajak terakhir</td><td class="num">{{ $rp($f['withheld']) }}</td></tr>
    <tr class="sum"><td class="no">23a</td><td>PPh Pasal 21 kurang (lebih) dipotong pada masa pajak terakhir{{ $estimate ? ' (perkiraan)' : '' }}</td><td class="num">{{ $f['due'] < 0 ? '('.$rp(-$f['due']).')' : $rp($f['due']) }}</td></tr>
</table>

<div class="notes">
    <p><strong>Catatan.</strong> Nomor baris mengikuti Formulir 1721-A1 (PER-2/PJ/2024), kecuali baris 20, 22b, dan 23b (PPh 21 ditanggung pemerintah) yang tidak dipakai perusahaan ini. Penghasilan bruto memuat premi JKK, JKM, dan BPJS Kesehatan yang dibayar perusahaan. Tanpa NPWP/NIK, PPh 21 dikenakan tarif 20% lebih tinggi.</p>
    <p><strong>Dokumen ini ringkasan dari sistem penggajian, bukan Bukti Pemotongan PPh Pasal 21.</strong> Bukti pemotongan resmi (formulir BPA1 menggantikan 1721-A1 untuk masa pajak 2025 dan sesudahnya menurut PER-11/PJ/2025) berbentuk dokumen elektronik yang dibuat lewat modul eBupot di Coretax, dan harus diserahkan kepada penerima paling lama 1 bulan setelah masa pajak terakhir. Susunan kolom BPA1 di Coretax belum terverifikasi di sini; cocokkan dengan Coretax atau konsultan pajak sebelum menerbitkan.</p>
    <p>Dicetak {{ now()->translatedFormat('d F Y') }}.</p>
</div>
</body></html>
