<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }} {{ $doc->number }}</title>@include('pdf.partials.head')</head>
<body>
@include('pdf.partials.letterhead')
<div class="parties">
    <div>
        <div class="label">Kepada Yth.</div>
        <strong>{{ $doc->customer->name }}</strong><br>
        {{ $doc->customer->address }}@if ($doc->customer->city), {{ $doc->customer->city }}@endif
        @if ($doc->contact)<br>Up. {{ $doc->contact->name }}@if ($doc->contact->position) ({{ $doc->contact->position }})@endif @endif
    </div>
    <div>
        @if ($doc->subject)<div class="label">Perihal</div><strong>{{ $doc->subject }}</strong>@endif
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
@if ($doc->terms)<div class="box"><h4>Syarat & ketentuan</h4><p>{{ $doc->terms }}</p></div>@endif
<div class="sign"><div></div><div></div><div><div>Hormat kami,</div><div class="space"></div><div class="who">{{ $doc->owner?->name ?? $company['company_name'] ?? '' }}</div></div></div>
</body></html>
