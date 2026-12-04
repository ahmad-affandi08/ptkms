@include('pdf.partials.letterhead-style')
@php
    $tpl = in_array($company['pdf_template'] ?? null, ['klasik', 'resmi', 'berbingkai', 'minimal'], true) ? $company['pdf_template'] : 'klasik';
    $name = $company['company_name'] ?? 'PT Kanda Medical Solutions Indonesia';
    $contact = collect([$company['phone'] ?? null, $company['email'] ?? null])->filter()->implode(' · ');
    $address = trim(($company['address'] ?? '').($contact !== '' ? "\n".$contact : ''));
    $rows = collect($meta)->filter(fn ($v) => filled($v));
    $first = $rows->first();
    $rest = $rows->slice(1);
@endphp
@if ($tpl === 'klasik')
<div class="lh lh-klasik">
    <div class="brand"><img src="{{ $logo }}" alt=""><div><div class="name">{{ $name }}</div><div class="addr">{{ $address }}</div></div></div>
    <div><div class="ttl">{{ $title }}</div>
        <table class="meta">@foreach ($rows as $label => $value)<tr><td>{{ $label }}</td><td><strong>{{ $value }}</strong></td></tr>@endforeach</table></div>
</div>
@elseif ($tpl === 'resmi')
<div class="lh lh-resmi">
    <div class="brand"><img src="{{ $logo }}" alt=""><span class="name">{{ $name }}</span><div class="addr">{{ str_replace("\n", ' · ', $address) }}</div></div>
    <div class="ttl">{{ $title }}</div>
    @if ($first)<div class="no">Nomor: {{ $first }}</div>@endif
    <table class="meta">@foreach ($rest as $label => $value)<tr><td style="text-align:right">{{ $label }}:</td><td style="text-align:left"><strong>{{ $value }}</strong></td></tr>@endforeach</table>
</div>
@elseif ($tpl === 'berbingkai')
<div class="lh lh-berbingkai"><table><tr>
    <td class="l"><div class="brand"><img src="{{ $logo }}" alt=""><div><div class="name">{{ $name }}</div><div class="addr">{{ $address }}</div></div></div></td>
    <td class="r"><div class="ttl">{{ $title }}</div>
        <table class="meta">@foreach ($rows as $label => $value)<tr><td>{{ $label }}</td><td><strong>{{ $value }}</strong></td></tr>@endforeach</table></td>
</tr></table></div>
@else
<div class="lh lh-minimal">
    <div class="bar"><div><img src="{{ $logo }}" alt=""><b class="name">{{ $name }}</b></div><div class="addr" style="text-align:right">{{ str_replace("\n", ' · ', $address) }}</div></div>
    <div class="row"><div class="ttl">{{ ucfirst(mb_strtolower($title)) }}</div>
        <div class="cells">@foreach ($rows as $label => $value)<div><div class="lbl">{{ $label }}</div><strong>{{ $value }}</strong></div>@endforeach</div></div>
</div>
@endif
