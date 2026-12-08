<table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ \App\Support\Money::in($doc->subtotal, $doc->currency) }}</td></tr>
    @if ($doc->discount_total > 0)<tr><td>Diskon</td><td class="num">− {{ \App\Support\Money::in($doc->discount_total, $doc->currency) }}</td></tr>@endif
    <tr><td>DPP</td><td class="num">{{ \App\Support\Money::in($doc->subtotal - $doc->discount_total, $doc->currency) }}</td></tr>
    <tr><td>PPN</td><td class="num">{{ \App\Support\Money::in($doc->tax_total, $doc->currency) }}</td></tr>
    <tr class="grand"><td>TOTAL</td><td class="num">{{ \App\Support\Money::in($doc->total, $doc->currency) }}</td></tr>
</table>
@if (($doc->currency ?? 'IDR') === 'IDR')<div class="words">Terbilang: {{ ucfirst(\App\Support\Money::words((int) round($doc->total))) }}</div>@else<div class="words">Dalam {{ $doc->currency }}; kurs Rp {{ number_format((float) $doc->exchange_rate, 2, ',', '.') }} per 1 {{ $doc->currency }} (setara {{ \App\Support\Money::rp($doc->toBase($doc->total)) }}).</div>@endif
