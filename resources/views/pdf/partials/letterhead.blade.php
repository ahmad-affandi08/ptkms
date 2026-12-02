<div class="top">
    <div class="brand">
        <img src="{{ $logo }}" alt="">
        <div>
            <div class="name">{{ $company['company_name'] ?? 'PT Kanda Medical Solutions Indonesia' }}</div>
            <div class="addr">{{ $company['address'] ?? '' }}@if (! empty($company['phone']) || ! empty($company['email']))
{{ collect([$company['phone'] ?? null, $company['email'] ?? null])->filter()->implode(' · ') }}@endif</div>
        </div>
    </div>
    <div class="title">
        <h1>{{ $title }}</h1>
        <table>
            @foreach ($meta as $label => $value)
                @if (filled($value))<tr><td>{{ $label }}</td><td><strong>{{ $value }}</strong></td></tr>@endif
            @endforeach
        </table>
    </div>
</div>
