<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $r['title'] }}</title>@include('pdf.partials.head')
<style>
    @page { size: A4 {{ ($r['landscape'] ?? false) ? 'landscape' : 'portrait' }}; margin: 12mm 12mm 14mm; @bottom-left { content: "Dicetak {{ $printed }}"; font-size: 8.5px; color: #333; font-family: system-ui, "Liberation Sans", sans-serif; } @bottom-right { content: "Halaman " counter(page) " dari " counter(pages); font-size: 8.5px; color: #333; font-family: system-ui, "Liberation Sans", sans-serif; } }
    body { font-size: 10.5px; }
    .rep { width: 100%; margin-top: 4px; }
    .rep th { text-align: left; padding: 5px 6px; font-size: 9.5px; text-transform: uppercase; letter-spacing: .05em; border-top: 1.5px solid #000; border-bottom: 1px solid #000; background: #eee; }
    .rep td { padding: 3.5px 6px; border-bottom: .4px solid #999; vertical-align: top; }
    .rep tr { break-inside: avoid; }
    .rep thead { display: table-header-group; }
    .rep .r { text-align: right; white-space: nowrap; }
    .rep .c { text-align: center; }
    .rep tr.group td { font-weight: 800; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1px solid #000; padding-top: 9px; }
    .rep tr.sub td:first-child { padding-left: 18px; }
    .rep tr.total td { font-weight: 800; border-top: 1px solid #000; border-bottom: .4px solid #000; }
    .rep tr.grand td { font-weight: 800; font-size: 11.5px; border-top: 1.5px solid #000; border-bottom: 3px double #000; }
    .neg { color: #000; }
    .note { margin-top: 10px; font-size: 9.5px; color: #333; white-space: pre-line; }
</style></head>
<body>
@include('pdf.partials.letterhead')
@php
    $fmt = fn ($v, $d = 0) => is_numeric($v) ? ((float) $v < 0 ? '('.number_format(abs((float) $v), $d, ',', '.').')' : ((float) $v == 0 ? '–' : number_format((float) $v, $d, ',', '.'))) : $v;
    $cols = $r['columns'];
@endphp
<table class="rep">
    <thead><tr>@foreach ($cols as $c)<th class="{{ ['right' => 'r', 'center' => 'c'][$c[1] ?? 'left'] ?? '' }}" @if (! empty($c[3]))style="width:{{ $c[3] }}%"@endif>{{ $c[0] }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($r['rows'] as $row)
        @php $type = $row['type'] ?? 'row'; $cells = $row['cells']; @endphp
        @if ($type === 'group')
            <tr class="group"><td colspan="{{ count($cols) }}">{{ $cells[0] }}</td></tr>
        @else
            <tr class="{{ $type }}">@foreach ($cols as $i => $c)<td class="{{ ['right' => 'r', 'center' => 'c'][$c[1] ?? 'left'] ?? '' }}">{{ ($c[1] ?? 'left') === 'right' ? $fmt($cells[$i] ?? '', $c[4] ?? 0) : ($cells[$i] ?? '') }}</td>@endforeach</tr>
        @endif
    @endforeach
    </tbody>
</table>
@if (! empty($r['note']))<div class="note">{{ $r['note'] }}</div>@endif
</body></html>
