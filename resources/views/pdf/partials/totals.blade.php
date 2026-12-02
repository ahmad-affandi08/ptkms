<table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ \App\Support\Sales\Money::rp($doc->subtotal) }}</td></tr>
    @if ($doc->discount_total > 0)<tr><td>Diskon</td><td class="num">− {{ \App\Support\Sales\Money::rp($doc->discount_total) }}</td></tr>@endif
    <tr><td>DPP</td><td class="num">{{ \App\Support\Sales\Money::rp($doc->subtotal - $doc->discount_total) }}</td></tr>
    <tr><td>PPN</td><td class="num">{{ \App\Support\Sales\Money::rp($doc->tax_total) }}</td></tr>
    <tr class="grand"><td>TOTAL</td><td class="num">{{ \App\Support\Sales\Money::rp($doc->total) }}</td></tr>
</table>
<div class="words">Terbilang: {{ ucfirst(\App\Support\Sales\Money::words((int) round($doc->total))) }}</div>
