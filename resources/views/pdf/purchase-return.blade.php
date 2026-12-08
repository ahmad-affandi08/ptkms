<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }} {{ $doc->number }}</title>@include('pdf.partials.head')</head>
<body>
@include('pdf.partials.letterhead')
<div class="parties">
    <div>
        <div class="label">Kepada</div>
        <strong>{{ $doc->supplier->name }}</strong><br>
        {{ $doc->supplier->address }}@if ($doc->supplier->npwp)<br>NPWP: {{ $doc->supplier->npwp }}@endif
    </div>
    <div>
        <div class="label">Atas tagihan</div>
        <strong>{{ $doc->bill->supplier_invoice_no }}</strong><br>
        <span class="muted">Dicatat {{ $doc->bill->number }}, tanggal {{ $doc->bill->bill_date->translatedFormat('d F Y') }}</span>
        @if ($doc->bill->tax_invoice_no)<br><span class="muted">Faktur pajak {{ $doc->bill->tax_invoice_no }}</span>@endif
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
<div class="box"><h4>Perlakuan nilai</h4><p>Mengurangi tagihan {{ $doc->bill->supplier_invoice_no }} sebesar {{ \App\Support\Money::in($doc->applied_total, $doc->currency) }}.@if ($doc->receivable_total > 0) Sisa {{ \App\Support\Money::in($doc->receivable_total, $doc->currency) }} menjadi piutang kepada pemasok yang dikurangkan dari tagihan berikutnya atau dikembalikan.@endif</p></div>
@if ($doc->status === 'void')<div class="box" style="border:1.5px solid #000;padding:6px 8px"><strong>NOTA DEBIT DIBATALKAN</strong>: {{ $doc->void_reason }}</div>@endif
<div class="sign"><div></div><div></div><div><div>Hormat kami,</div><div class="space"></div><div class="who">{{ $company['company_name'] ?? '' }}</div></div></div>
</body></html>
