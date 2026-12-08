<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }} {{ $doc->number }}</title>@include('pdf.partials.head')</head>
<body>
@include('pdf.partials.letterhead')
<div class="parties">
    <div>
        <div class="label">Ditagihkan kepada</div>
        <strong>{{ $doc->customer->name }}</strong><br>
        {{ $doc->customer->billing_address ?: $doc->customer->address }}@if ($doc->customer->npwp)<br>NPWP: {{ $doc->customer->npwp }}@endif
    </div>
    <div>
        @if ($doc->order?->customer_po_no)<div class="label">No. PO pelanggan</div><strong>{{ $doc->order->customer_po_no }}</strong><br>@endif
        @if ($doc->order)<span class="muted">Pesanan {{ $doc->order->number }}</span>@endif
        @if ($doc->delivery)<br><span class="muted">Surat jalan {{ $doc->delivery->number }}</span>@endif
    </div>
</div>
<table class="lines">
    <thead><tr><th style="width:4%">No</th><th>Deskripsi</th><th class="num" style="width:8%">Jml</th><th style="width:8%">Sat.</th><th class="num" style="width:16%">Harga</th><th class="num" style="width:8%">Disk.</th><th class="num" style="width:16%">Jumlah</th></tr></thead>
    <tbody>
        @foreach ($doc->lines as $i => $line)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $line->description }}</td>
                <td class="num">{{ rtrim(rtrim(number_format($line->qty, 2, ',', '.'), '0'), ',') }}</td><td>{{ $line->unit }}</td>
                <td class="num">{{ \App\Support\Money::in($line->unit_price, $doc->currency) }}</td>
                <td class="num">{{ $line->discount_pct > 0 ? rtrim(rtrim(number_format($line->discount_pct, 2, ',', '.'), '0'), ',').'%' : '—' }}</td>
                <td class="num">{{ \App\Support\Money::in($line->line_total, $doc->currency) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@include('pdf.partials.totals')
@if ($payment)<div class="box"><h4>Pembayaran</h4><p>{{ $payment }}</p></div>@endif
@if ($doc->notes)<div class="box"><h4>Catatan</h4><p>{{ $doc->notes }}</p></div>@endif
@if ($doc->status === 'void')<div class="box" style="border:1.5px solid #000;padding:6px 8px"><strong>FAKTUR DIBATALKAN</strong>: {{ $doc->void_reason }}</div>@endif
<div class="sign"><div></div><div></div><div><div>Hormat kami,</div><div class="space"></div><div class="who">{{ $company['company_name'] ?? '' }}</div></div></div>
</body></html>
