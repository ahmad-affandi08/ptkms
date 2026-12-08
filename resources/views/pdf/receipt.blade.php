<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }} {{ $doc->number }}</title>@include('pdf.partials.head')
<style>
    .rc { width: 100%; margin-top: 4px; }
    .rc td { padding: 7px 0; vertical-align: top; border-bottom: .5px dotted #000; }
    .rc td:first-child { width: 24%; color: #333; }
    .rc .words { font-style: italic; font-weight: 700; text-transform: capitalize; }
    .amount { display: inline-block; border: 2px solid #000; padding: 8px 18px; font-size: 18px; font-weight: 800; }
    .stamp { width: 120px; height: 64px; margin: 6px auto 0; border: 1px dashed #000; font-size: 9.5px; padding-top: 4px; }
    .stamp small { display: block; margin-top: 12px; font-size: 8.5px; color: #333; }
</style></head>
@php
    $invoice = $doc->invoice;
    $po = $invoice->order?->customer_po_no;
    $method = \App\Domain\Sales\Models\InvoicePayment::METHODS[$doc->method] ?? $doc->method;
    $how = collect([$method, $doc->reference ? 'ref. '.$doc->reference : null])->filter()->implode(', ');
    $balance = $doc->balanceAfter();
@endphp
<body>
@include('pdf.partials.letterhead')
<table class="rc">
    <tr><td>Telah terima dari</td><td><strong>{{ $invoice->customer->name }}</strong></td></tr>
    <tr><td>Uang sejumlah</td><td class="words">{{ $invoice->currency === 'IDR' ? \App\Support\Money::words((int) round($doc->amount)) : \App\Support\Money::in($doc->amount, $invoice->currency) }}</td></tr>
    <tr><td>Untuk pembayaran</td><td>Faktur nomor <strong>{{ $invoice->number }}</strong>@if ($po) (PO pelanggan {{ $po }})@endif</td></tr>
    <tr><td>Cara pembayaran</td><td>{{ $how }}</td></tr>
    <tr><td>Sisa tagihan faktur</td><td>{{ \App\Support\Money::in($balance, $invoice->currency) }}@if ($balance <= 0) (lunas)@endif</td></tr>
</table>
<div style="margin-top:18px"><span class="amount">{{ \App\Support\Money::in($doc->amount, $invoice->currency) }}</span></div>
<div class="sign" style="margin-top:30px">
    <div></div>
    <div><div class="stamp">Materai<small>Tempel materai bila diperlukan</small></div></div>
    <div><div>Penerima,</div><div class="space"></div><div class="who">{{ $company['company_name'] ?? '' }}</div><div class="muted">{{ $doc->creator?->name }}&nbsp;</div></div>
</div>
</body></html>
