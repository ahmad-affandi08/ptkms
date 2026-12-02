<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }} {{ $doc->number }}</title>@include('pdf.partials.head')</head>
<body>
@include('pdf.partials.letterhead')
<div class="parties">
    <div>
        <div class="label">Dikirim kepada</div>
        <strong>{{ $doc->order->customer->name }}</strong><br>
        {{ $doc->order->delivery_address ?: $doc->order->customer->address }}
    </div>
    <div>
        @if ($doc->order->customer_po_no)<div class="label">No. PO pelanggan</div><strong>{{ $doc->order->customer_po_no }}</strong><br>@endif
        <span class="muted">Pesanan {{ $doc->order->number }}</span>
        @if ($doc->carrier || $doc->vehicle_no || $doc->driver)<br><span class="muted">{{ collect([$doc->carrier, $doc->vehicle_no, $doc->driver])->filter()->implode(' · ') }}</span>@endif
    </div>
</div>
<table class="lines">
    <thead><tr><th style="width:5%">No</th><th>Deskripsi barang</th><th class="num" style="width:10%">Jumlah</th><th style="width:9%">Satuan</th><th style="width:34%">No. seri / batch</th></tr></thead>
    <tbody>
        @foreach ($doc->lines as $i => $line)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $line->orderLine->description }}</td>
                <td class="num">{{ rtrim(rtrim(number_format($line->qty, 2, ',', '.'), '0'), ',') }}</td><td>{{ $line->orderLine->unit }}</td>
                <td>{{ collect($line->serials ?? [])->implode(', ') ?: ($line->batch?->batch_no ?? '—') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@if ($doc->notes)<div class="box"><h4>Catatan</h4><p>{{ $doc->notes }}</p></div>@endif
<div class="box muted">Barang diterima dalam keadaan baik dan jumlah sesuai. Mohon tanda tangan dan stempel, lalu kembalikan satu lembar.</div>
<div class="sign">
    <div><div>Dibuat oleh,</div><div class="space"></div><div class="who">Gudang</div></div>
    <div><div>Pengirim,</div><div class="space"></div><div class="who">{{ $doc->driver ?: '' }}&nbsp;</div></div>
    <div><div>Penerima,</div><div class="space"></div><div class="who">{{ $doc->received_by ?: '' }}&nbsp;</div></div>
</div>
</body></html>
