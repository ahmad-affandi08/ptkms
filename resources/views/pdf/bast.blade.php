<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }} {{ $doc->number }}</title>@include('pdf.partials.head')
<style>
    .bx { display: inline-block; width: 11px; height: 11px; border: 1px solid #000; vertical-align: -2px; margin-right: 6px; }
    .check { margin: 4px 0 0 4px; } .check div { margin-top: 5px; }
    .party { margin-top: 8px; } .party td { padding: 1px 0; vertical-align: top; } .party td:first-child { width: 16%; color: #333; }
    .notes-lines div { border-bottom: .5px solid #000; height: 22px; }
    .sign2 { display: flex; justify-content: space-between; margin-top: 18px; text-align: center; }
    .sign2 > div { width: 45%; } .sign2 .space { height: 70px; }
    .sign2 .row { text-align: left; border-top: .5px dotted #000; padding-top: 2px; margin-top: 3px; font-size: 10.5px; }
</style></head>
@php
    $customer = $doc->order->customer;
    $contact = $doc->order->quotation?->contact?->name ?? $customer->contacts()->orderByDesc('is_primary')->value('name');
    $place = $doc->order->delivery_address ?: $customer->address;
    $number = fn ($v) => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
@endphp
<body>
@include('pdf.partials.letterhead')
<p>Pada hari ini, <strong>{{ $doc->delivery_date->translatedFormat('l') }}</strong>, tanggal <strong>{{ $doc->delivery_date->translatedFormat('d F Y') }}</strong>@if ($place), bertempat di <strong>{{ str_replace("\n", ', ', $place) }}</strong>@endif, yang bertanda tangan di bawah ini:</p>
<table class="party">
    <tr><td><strong>PIHAK PERTAMA</strong></td><td>: <strong>{{ $company['company_name'] ?? '' }}</strong>, selaku penyerah barang.</td></tr>
    <tr><td><strong>PIHAK KEDUA</strong></td><td>: <strong>{{ $customer->name }}</strong>@if ($contact) (u.p. {{ $contact }})@endif, selaku penerima barang.</td></tr>
</table>
<p style="margin-top:10px">PIHAK PERTAMA menyerahkan dan PIHAK KEDUA menerima barang berikut (surat jalan {{ $doc->number }}@if ($doc->order->customer_po_no), PO pelanggan {{ $doc->order->customer_po_no }}@endif):</p>
<table class="lines" style="margin-top:6px">
    <thead><tr><th style="width:5%">No</th><th>Nama barang</th><th class="num" style="width:10%">Jumlah</th><th style="width:9%">Satuan</th><th style="width:34%">No. seri / batch</th></tr></thead>
    <tbody>
        @foreach ($doc->lines as $i => $line)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $line->orderLine->description }}</td>
                <td class="num">{{ $number($line->qty) }}</td><td>{{ $line->orderLine->unit }}</td>
                <td>{{ collect($line->serials ?? [])->implode(', ') ?: ($line->batch?->batch_no ?? '—') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<p style="margin-top:10px">Barang tersebut telah diterima oleh PIHAK KEDUA dalam keadaan baik dan lengkap.</p>
<div class="box"><h4>Daftar periksa instalasi</h4>
    <div class="check">
        <div><span class="bx"></span>Instalasi selesai</div><div><span class="bx"></span>Uji fungsi</div>
        <div><span class="bx"></span>Pelatihan pengguna</div><div><span class="bx"></span>Dokumen / garansi diserahkan</div>
    </div>
</div>
<div class="box"><h4>Catatan</h4><div class="notes-lines"><div></div><div></div><div></div></div></div>
<p style="margin-top:12px">Demikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>
<div class="sign2">
    <div><strong>PIHAK PERTAMA</strong><div>{{ $company['company_name'] ?? '' }}</div><div class="space"></div>
        <div class="row">Nama:&nbsp;</div><div class="row">Jabatan:&nbsp;</div><div class="row">Tanggal:&nbsp;</div></div>
    <div><strong>PIHAK KEDUA</strong><div>{{ $customer->name }}</div><div class="space"></div>
        <div class="row">Nama: {{ $doc->received_by ?: $contact }}&nbsp;</div><div class="row">Jabatan:&nbsp;</div><div class="row">Tanggal:&nbsp;</div></div>
</div>
<div class="muted" style="margin-top:8px;font-size:10px">Stempel perusahaan di samping tanda tangan.</div>
</body></html>
