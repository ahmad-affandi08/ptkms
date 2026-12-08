<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }} {{ $doc->number }}</title>@include('pdf.partials.head')</head>
<body>
@include('pdf.partials.letterhead')
<div class="parties">
    <div>
        <div class="label">Kepada</div>
        <strong>{{ $doc->customer->name }}</strong><br>
        {{ $doc->customer->billing_address ?: $doc->customer->address }}@if ($doc->customer->npwp)<br>NPWP: {{ $doc->customer->npwp }}@endif
    </div>
    <div>
        <div class="label">Atas faktur</div>
        <strong>{{ $doc->invoice->number }}</strong><br>
        <span class="muted">Tanggal {{ $doc->invoice->invoice_date->translatedFormat('d F Y') }}</span>
        @if ($doc->invoice->tax_invoice_no)<br><span class="muted">Faktur pajak {{ $doc->invoice->tax_invoice_no }}</span>@endif
    </div>
</div>
<table class="lines">
    <thead><tr><th style="width:4%">No</th><th>Deskripsi</th><th class="num" style="width:8%">Jml</th><th style="width:8%">Sat.</th><th class="num" style="width:16%">Harga</th><th class="num" style="width:8%">Disk.</th><th class="num" style="width:16%">Jumlah</th></tr></thead>
    <tbody>
        @foreach ($doc->lines as $i => $line)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $line->description }}@if ($line->serials)<br><span class="muted">No. seri: {{ collect($line->serials)->pluck('no')->implode(', ') }}</span>@endif</td>
                <td class="num">{{ rtrim(rtrim(number_format($line->qty, 2, ',', '.'), '0'), ',') }}</td><td>{{ $line->unit }}</td>
                <td class="num">{{ \App\Support\Money::in($line->unit_price, $doc->currency) }}</td>
                <td class="num">{{ $line->discount_pct > 0 ? rtrim(rtrim(number_format($line->discount_pct, 2, ',', '.'), '0'), ',').'%' : '—' }}</td>
                <td class="num">{{ \App\Support\Money::in($line->line_total, $doc->currency) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@include('pdf.partials.totals')
<div class="box"><h4>Alasan retur</h4><p>{{ $doc->reason }}</p></div>
<div class="box"><h4>Perlakuan nilai</h4><p>Mengurangi tagihan faktur {{ $doc->invoice->number }} sebesar {{ \App\Support\Money::in($doc->applied_total, $doc->currency) }}.@if ($doc->deposit_total > 0) Sisa {{ \App\Support\Money::in($doc->deposit_total, $doc->currency) }} menjadi saldo kredit pelanggan yang dapat dipakai pada tagihan berikutnya atau dikembalikan.@endif</p></div>
@if ($doc->status === 'void')<div class="box" style="border:1.5px solid #000;padding:6px 8px"><strong>NOTA KREDIT DIBATALKAN</strong>: {{ $doc->void_reason }}</div>@endif
<div class="sign"><div></div><div></div><div><div>Hormat kami,</div><div class="space"></div><div class="who">{{ $company['company_name'] ?? '' }}</div></div></div>
</body></html>
