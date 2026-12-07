<!doctype html>
@php
    use App\Domain\Hr\Models\BusinessTrip;
    use App\Domain\Hr\Models\BusinessTripDay;

    $rp = fn ($v) => (float) $v > 0 ? number_format((float) $v, 0, ',', '.') : '-';
    $date = fn ($d) => $d ? $d->translatedFormat('d M Y') : '';
    $meta = ['No.' => $trip->number ?? 'DRAF', 'Tgl pengajuan' => $date($trip->requested_on)];
    $divisions = (array) $trip->divisions;
    $types = array_map('intval', (array) $trip->types);
    $modes = (array) $trip->transport;
    $so = $trip->so_number ?: $trip->salesOrder?->number;
    $box = fn (bool $on, string $label) => '<span class="bx">'.($on ? 'X' : '&nbsp;').'</span>'.e($label);
@endphp
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }} {{ $trip->number }}</title>@include('pdf.partials.head')
<style>
    body { font-size: 10px; line-height: 1.35; }
    .bx { display: inline-block; width: 11px; height: 11px; border: 1px solid #000; vertical-align: -2px; margin-right: 5px; text-align: center; font-size: 9px; line-height: 10px; font-weight: 700; }
    .opt { display: inline-block; margin-right: 16px; white-space: nowrap; }
    .sec { margin-top: 6px; } .sec h4 { font-size: 9.5px; text-transform: uppercase; letter-spacing: .1em; border-bottom: 1px solid #000; padding-bottom: 1px; margin-bottom: 3px; }
    .id td { padding: 1px 6px 1px 0; vertical-align: top; } .id td:nth-child(odd) { color: #333; white-space: nowrap; }
    .grid th { text-align: left; padding: 3px 5px; font-size: 9px; border-top: 1.2px solid #000; border-bottom: 1px solid #000; }
    .grid td { padding: 2.5px 5px; border-bottom: .5px solid #000; vertical-align: top; }
    .grid .r { text-align: right; white-space: nowrap; } .grid tfoot td { font-weight: 700; border-top: 1px solid #000; }
    .grand { margin-top: 8px; display: flex; justify-content: flex-end; font-size: 13px; font-weight: 800; border-top: 2px solid #000; padding-top: 4px; }
    .grand span { margin-left: 24px; }
    .sign3 { display: flex; justify-content: space-between; margin-top: 8px; text-align: center; page-break-inside: avoid; }
    .sign3 > div { width: 31%; } .sign3 .space { height: 40px; display: flex; align-items: flex-end; justify-content: center; font-size: 9px; color: #333; }
    .sign3 .who { border-top: 1px solid #000; padding-top: 3px; } .sign3 .small { font-size: 9px; color: #333; }
</style></head>
<body>
@include('pdf.partials.letterhead')

<table class="id">
    <tr><td>Nama</td><td>: <strong>{{ $trip->employee->full_name }}</strong></td><td>Tgl berangkat</td><td>: <strong>{{ $date($trip->depart_on) }}</strong></td></tr>
    <tr><td>Jabatan</td><td>: {{ $trip->employee->job_title }}</td><td>Tgl pulang</td><td>: <strong>{{ $date($trip->return_on) }}</strong> ({{ $span }} hari)</td></tr>
    <tr><td>Kota asal</td><td>: {{ $trip->origin_city }}</td><td>Departemen</td><td>: {{ $trip->employee->department?->name }}</td></tr>
</table>

<div class="sec"><h4>A. Divisi</h4>
    @foreach (BusinessTrip::DIVISIONS as $key => $label)<span class="opt">{!! $box(in_array($key, $divisions, true), $key === 'other' && $trip->division_other ? "$label ($trip->division_other)" : $label) !!}</span>@endforeach
</div>

<div class="sec"><h4>B. Jenis perjalanan dinas</h4>
    @foreach (BusinessTrip::TYPES as $key => $label)<span class="opt" style="width:30%">{!! $box(in_array($key, $types, true), $key === 9 && $trip->type_other ? "$key. Lain-lain ($trip->type_other)" : "$key. $label") !!}</span>@endforeach
    <div style="margin-top:4px">Nomor SO: <strong>{{ $so ?: '-' }}</strong>@if ($trip->salesOrder?->customer) <span class="muted">({{ $trip->salesOrder->customer->name }})</span>@endif</div>
</div>

<div class="sec"><h4>C. Detail perjalanan dinas</h4>
    <table class="grid">
        <thead><tr><th style="width:12%">Tanggal</th><th style="width:13%">Kota tujuan</th><th>Customer / rumah sakit</th><th style="width:20%">Prospek / nama alat</th><th style="width:25%">Tujuan kunjungan</th></tr></thead>
        <tbody>
            @foreach ($trip->days as $d)
                <tr><td>{{ $d->date->format('d/m/Y') }}</td><td>{{ $d->city }}</td><td>{{ $d->customer }}</td><td>{{ $d->device }}</td><td>{{ $d->purpose }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="sec"><h4>D. Jenis transportasi</h4>
    @foreach (BusinessTrip::TRANSPORTS as $key => $label)<span class="opt">{!! $box(in_array($key, $modes, true), $label) !!}</span>@endforeach
    @if ($trip->ticket_destination || $trip->go_date || $trip->back_date)
        <table class="id" style="margin-top:3px">
            <tr><td>Bandara / stasiun tujuan</td><td>: {{ $trip->ticket_destination }}</td><td>Bagasi</td><td>: {{ $trip->baggage_kg !== null ? $trip->baggage_kg.' kg' : '' }}</td></tr>
            <tr><td>Pergi</td><td>: {{ $date($trip->go_date) }} {{ $trip->go_time ? 'jam '.$trip->go_time : '' }}</td><td>Pulang</td><td>: {{ $date($trip->back_date) }} {{ $trip->back_time ? 'jam '.$trip->back_time : '' }}</td></tr>
        </table>
    @endif
</div>

<div class="sec"><h4>E. Hotel</h4>
    {{ $trip->hotel_nights }} malam × Rp {{ number_format($trip->hotel_rate, 0, ',', '.') }} = <strong>Rp {{ number_format($trip->hotel_total, 0, ',', '.') }}</strong>
    &nbsp;·&nbsp; Dipesankan oleh kantor: <strong>{{ $trip->hotel_by_office ? 'Ya' : 'Tidak' }}</strong>
    @if ($trip->hotel_note)<div class="muted">{{ $trip->hotel_note }}</div>@endif
</div>

<div class="sec"><h4>F. Rincian transportasi dan biaya per hari (Rp)</h4>
    <table class="grid">
        <thead><tr><th>Tanggal</th>@foreach (BusinessTripDay::COSTS as $label)<th class="r">{{ $label }}</th>@endforeach<th class="r">Jumlah</th></tr></thead>
        <tbody>
            @foreach ($trip->days as $d)
                <tr><td>{{ $d->date->format('d/m/Y') }}</td>@foreach (array_keys(BusinessTripDay::COSTS) as $col)<td class="r">{{ $rp($d->$col) }}</td>@endforeach<td class="r">{{ $rp($d->total()) }}</td></tr>
                @if ((float) $d->cost_other > 0 && $d->other_label)<tr><td></td><td colspan="{{ count(BusinessTripDay::COSTS) + 1 }}" class="muted">Lain-lain: {{ $d->other_label }}</td></tr>@endif
            @endforeach
        </tbody>
        <tfoot><tr><td>Sub total</td>@foreach (array_keys(BusinessTripDay::COSTS) as $col)<td class="r">{{ $rp($totals[$col]) }}</td>@endforeach<td class="r">{{ $rp($trip->days_total) }}</td></tr></tfoot>
    </table>
</div>

<div class="sec"><h4>G. Uang makan</h4>
    {{ $trip->meal_days }} hari × Rp {{ number_format($trip->meal_rate, 0, ',', '.') }} = <strong>Rp {{ number_format($trip->meal_total, 0, ',', '.') }}</strong>
</div>

<div class="grand"><span>TOTAL UANG MUKA</span><span>Rp {{ number_format($trip->total_advance, 0, ',', '.') }}</span></div>
<div class="muted" style="margin-top:3px">Transportasi dan biaya harian Rp {{ number_format($trip->days_total, 0, ',', '.') }} + hotel Rp {{ number_format($trip->hotel_total, 0, ',', '.') }} + uang makan Rp {{ number_format($trip->meal_total, 0, ',', '.') }}.</div>

<div class="sec" style="margin-top:6px">
    Pembayaran: <strong>{{ BusinessTrip::PAY_METHODS[$trip->pay_method] ?? $trip->pay_method }}</strong>
    @if ($trip->pay_method === 'transfer')
        &nbsp;·&nbsp; {{ $trip->bank_name }} a.n. {{ $trip->account_name }}@if ($showAccount && $trip->account_no), No. Rek. {{ $trip->account_no }}@endif
    @endif
    @if ($trip->notes)<div style="margin-top:3px"><strong>Keterangan:</strong> {{ $trip->notes }}</div>@endif
</div>

<div class="sign3">
    <div><strong>Pemohon</strong><div class="space">@if ($trip->submitted_at)Diajukan {{ $trip->submitted_at->translatedFormat('d M Y H:i') }}@endif</div><div class="who">{{ $trip->employee->full_name }}</div></div>
    <div><strong>Disetujui oleh (atasan)</strong><div class="space">@if ($trip->step1_at)Disetujui elektronik {{ $trip->step1_at->translatedFormat('d M Y H:i') }}@endif</div><div class="who">{{ $trip->approver1?->name ?? '' }}&nbsp;</div></div>
    <div><strong>Disetujui oleh (atasan)</strong><div class="space">@if ($trip->step2_at)Disetujui elektronik {{ $trip->step2_at->translatedFormat('d M Y H:i') }}@endif</div><div class="who">{{ $trip->approver2?->name ?? '' }}&nbsp;</div></div>
</div>
<div class="muted" style="margin-top:4px;font-size:8.5px">Persetujuan elektronik tercatat di sistem pada waktu yang tertera. Menggantikan formulir 001/HR/Form/2025.</div>
</body></html>
