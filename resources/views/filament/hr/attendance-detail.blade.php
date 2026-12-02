@php
    $maps = fn ($lat, $lng) => $lat !== null ? 'https://www.google.com/maps?q='.$lat.','.$lng : null;
    $photo = fn ($collection) => $record->getFirstMedia($collection)?->getTemporaryUrl(now()->addMinutes(10));
@endphp
<div style="display: grid; gap: 1rem; font-size: 0.875rem;">
    @foreach (['in' => 'Masuk', 'out' => 'Pulang'] as $key => $label)
        @php($at = $key === 'in' ? $record->localIn() : $record->localOut())
        <div style="border: 1px solid #e5e7eb; border-radius: 0.5rem; padding: 0.75rem;">
            <strong>{{ $label }}</strong> · {{ $at?->format('H:i:s') ?? 'belum' }} ({{ $record->timezone }})
            @if ($at)
                <div style="margin-top: 0.25rem; color: #4b5563;">
                    Akurasi GPS ±{{ $record->{$key.'_accuracy_m'} ?? '?' }} m
                    @if ($record->{$key.'_distance_m'} !== null) · {{ $record->{$key.'_distance_m'} }} m dari lokasi kerja @endif
                    @if ($url = $maps($record->{$key.'_latitude'}, $record->{$key.'_longitude'})) · <a href="{{ $url }}" target="_blank" rel="noopener" style="color: #b83336; text-decoration: underline;">Lihat di peta</a> @endif
                </div>
                @if ($src = $photo($key.'_photo')) <img src="{{ $src }}" alt="Selfie {{ $label }}" style="margin-top: 0.5rem; max-height: 14rem; border-radius: 0.5rem;"> @endif
            @endif
        </div>
    @endforeach
    @if ($record->note) <div>Catatan: {{ $record->note }}</div> @endif
</div>
