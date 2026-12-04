@php($rp = fn ($v) => \App\Support\Money::rp($v))
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>Slip Gaji {{ $slip['employee_name'] }} {{ $slip['period'] }}</title>@include('pdf.partials.head')
<style>
    .cols { display: flex; gap: 18px; align-items: flex-start; }
    .cols > div { flex: 1; }
    .cols h3 { font-size: 10px; text-transform: uppercase; letter-spacing: .1em; color: #777; padding: 5px 7px; background: #f3f1ee; border-top: 1px solid #ddd; border-bottom: 1px solid #ddd; }
    .cols td { padding: 5px 7px; border-bottom: 1px solid #eee; }
    .cols .sum td { font-weight: 700; border-top: 1px solid #111; border-bottom: 0; }
    .net { margin-top: 12px; border: 2px solid #111; padding: 8px 10px; display: flex; justify-content: space-between; align-items: baseline; font-weight: 800; font-size: 14px; }
    .secret { margin-top: 18px; font-size: 10px; color: #777; text-align: center; }
</style></head>
<body>
@include('pdf.partials.letterhead')
<div class="parties">
    <div>
        <div class="label">Karyawan</div>
        <strong>{{ $slip['employee_name'] }}</strong><br>
        {{ $slip['employee_no'] ? 'No. induk '.$slip['employee_no'] : '' }}
    </div>
    <div>
        <div class="label">Departemen / jabatan</div>
        {{ collect([$slip['department'], $slip['job_title']])->filter()->implode(' / ') ?: '—' }}
    </div>
    <div>
        <div class="label">Status pajak</div>
        {{ $slip['tax_status'] }}@if ($slip['tax_category']) (kategori TER {{ $slip['tax_category'] }})@endif
    </div>
</div>
<div class="cols">
    <div>
        <table>
            <tr><th colspan="2" style="text-align:left"><h3>Penghasilan</h3></th></tr>
            @foreach ($slip['earnings'] as $line)
                <tr><td>{{ $line['label'] }}</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
            @endforeach
            <tr class="sum"><td>Total penghasilan</td><td class="num">{{ $rp($slip['total_earnings']) }}</td></tr>
        </table>
    </div>
    <div>
        <table>
            <tr><th colspan="2" style="text-align:left"><h3>Potongan</h3></th></tr>
            @forelse ($slip['deductions'] as $line)
                <tr><td>{{ $line['label'] }}</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
            @empty
                <tr><td class="muted" colspan="2">Tidak ada potongan.</td></tr>
            @endforelse
            <tr class="sum"><td>Total potongan</td><td class="num">{{ $rp($slip['total_deductions']) }}</td></tr>
        </table>
    </div>
</div>
@if ($slip['rounding'] != 0)<div class="muted" style="margin-top:6px;text-align:right">Pembulatan: {{ $rp(-$slip['rounding']) }}</div>@endif
<div class="net"><span>GAJI BERSIH</span><span>{{ $rp($slip['net_pay']) }}</span></div>
@if ($slip['net_words'])<div class="words">Terbilang: {{ $slip['net_words'] }}</div>@endif
@if (count($slip['employer']))
    <div class="box">
        <h4>Iuran perusahaan (bukan potongan gaji)</h4>
        <p>{{ collect($slip['employer'])->map(fn ($l) => $l['label'].' '.$rp($l['amount']))->implode(' · ') }}</p>
    </div>
@endif
<div class="secret">Dokumen ini rahasia dan hanya untuk karyawan yang bersangkutan. Dicetak {{ now()->translatedFormat('d F Y') }}.</div>
</body></html>
