<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Service Report {{ $r->dispatch_no }}</title>
@include('pdf.partials.letterhead-style')
<style>
    /* Mengikuti halaman cetak aplikasi lama (React/Tailwind) nilai demi nilai; latar kartu transparan seperti PDF lama. */
    @page { size: A4 portrait; margin: 0; }
    * { box-sizing: border-box; margin: 0; padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: system-ui, -apple-system, "Segoe UI", "Liberation Sans", "DejaVu Sans", sans-serif; background: #fff; color: #000; line-height: 1.5; }
    p { margin: 0; }
    table { border-collapse: collapse; }

    .page { position: relative; width: 210mm; height: 297mm; padding: 24px 36px; display: flex; flex-direction: column; gap: 20px; break-after: page; overflow: hidden; }
    .page:last-child { break-after: auto; }
    .watermark { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; opacity: .15; mix-blend-mode: multiply; pointer-events: none; }
    .watermark img { filter: grayscale(1); max-height: 65%; max-width: 65%; object-fit: contain; }


    .content-outer { position: relative; flex: 1; overflow: hidden; }
    .content-inner { position: relative; z-index: 10; transform-origin: top left; }
    .content-inner > * + * { margin-top: 16px; }

    .card { border: 1px solid #000; border-radius: 4px; }
    .card-title { border-bottom: 1px solid #000; padding: 8px 16px; font-size: 10px; line-height: 16px; font-weight: 600; text-transform: uppercase; letter-spacing: .4em; color: #333; }
    .card-body { padding: 12px 16px; }

    .defs { display: grid; gap: 8px; grid-template-columns: 1fr; }
    .defs.two { grid-template-columns: 1fr 1fr; }
    .defs table { width: 100%; font-size: 12px; line-height: 16px; color: #000; }
    .defs tr { vertical-align: top; }
    .defs th { width: 120px; padding: 2px 8px 2px 0; text-align: left; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: .25em; color: #333; }
    .defs td { padding: 2px 0; font-weight: 600; word-break: break-word; }
    .defs td .colon { margin-right: 8px; color: #333; }

    .label { font-size: 10px; line-height: 16px; font-weight: 600; text-transform: uppercase; letter-spacing: .35em; color: #333; }
    .value { font-size: 16px; line-height: 24px; font-weight: 600; color: #000; }
    .labor { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }

    .grid-table { overflow: hidden; border-radius: 4px; }
    .grid-table table { width: 100%; table-layout: fixed; font-size: 14px; line-height: 20px; }
    .grid-table th { padding: 6px 12px; text-align: left; font-size: 11px; line-height: 16px; font-weight: 600; text-transform: uppercase; letter-spacing: .3em; color: #333; }
    .grid-table td { padding: 6px 12px; color: #000; word-break: break-word; }

    .dashed { border: 1px dashed #000; border-radius: 4px; }
    .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .photos { margin-top: 8px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
    .photos div { overflow: hidden; border-radius: 2px; }
    .photos img { display: block; height: 56px; width: 100%; object-fit: cover; }

    .stack-5 > * + * { margin-top: 20px; }
    .note { min-height: 100px; padding: 8px 12px; font-size: 14px; line-height: 20px; color: #000; white-space: pre-wrap; }
    .sig { display: flex; flex-direction: column; gap: 6px; border: 1px solid #000; border-radius: 4px; padding: 10px; }
    .sig-box { min-height: 80px; border: 1px dashed #000; border-radius: 3px; padding: 8px; display: flex; align-items: center; justify-content: center; }
    .sig-box img { max-height: 64px; object-fit: contain; }
    .sig-box span { font-size: 12px; line-height: 16px; color: #333; }
    .sig .name { font-size: 14px; line-height: 20px; font-weight: 600; color: #000; }
    .sig .date { font-size: 12px; line-height: 16px; color: #333; }

    .survey { display: grid; grid-template-columns: 1fr 140px; gap: 16px; align-items: center; }
    .survey .title { font-size: 14px; line-height: 20px; font-weight: 600; color: #000; }
    .survey .hint { margin-top: 4px; font-size: 12px; line-height: 16px; color: #333; }
    .survey .url { margin-top: 8px; word-break: break-all; font-size: 10px; line-height: 16px; color: #333; }
    .qr { display: flex; justify-content: center; }
    .qr div { border: 1px solid #000; border-radius: 4px; padding: 8px; }
    .qr img { display: block; width: 96px; height: 96px; }
</style>
</head>
<body>
@php
    $dash = fn ($v) => filled($v) ? $v : '-';
@endphp

{{-- Halaman 1 --}}
<div class="page">
    <div class="watermark"><img src="{{ $watermark }}" alt=""></div>
    @include('pdf.partials.letterhead', ['title' => 'Service Report', 'meta' => ['Dispatch No' => $dash($r->dispatch_no), 'Service Engineer' => $dash($engineer)]])
    <div class="content-outer"><div class="content-inner">
        @foreach ([['Customer Details', $customer, 2], ['Equipment Details', $equipment, 2], ['Activity', $activity, 1]] as [$title, $rows, $cols])
            <section class="card">
                <div class="card-title">{{ $title }}</div>
                <div class="card-body">
                    <div class="defs {{ $cols === 2 ? 'two' : '' }}">
                        @foreach (array_chunk($rows, (int) ceil(count($rows) / $cols), true) as $group)
                            <table><tbody>
                                @foreach ($group as $label => $value)
                                    <tr><th>{{ $label }}</th><td><span class="colon">:</span>{{ $dash($value) }}</td></tr>
                                @endforeach
                            </tbody></table>
                        @endforeach
                    </div>
                </div>
            </section>
        @endforeach

        <section class="card">
            <div class="card-title">Labor</div>
            <div class="card-body"><div class="labor">
                @foreach ($labor as $label => $value)
                    <div><p class="label">{{ $label }}</p><p class="value">{{ $dash($value) }}</p></div>
                @endforeach
            </div></div>
        </section>

        <section class="card">
            <div class="card-title">Tools</div>
            <div class="card-body"><div class="grid-table"><table>
                <colgroup><col style="width:160px"><col><col style="width:160px"></colgroup>
                <thead><tr><th>Code/SN</th><th>Description</th><th>Usable limits</th></tr></thead>
                <tbody>
                    @foreach ($tools as $t)
                        <tr><td>{{ $dash($t['code'] ?? null) }}</td><td>{{ $dash($t['description'] ?? null) }}</td><td>{{ $dash($t['usable_limit'] ?? null) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div></div>
        </section>
    </div></div>
</div>

{{-- Halaman 2 --}}
<div class="page">
    <div class="watermark"><img src="{{ $watermark }}" alt=""></div>
    @include('pdf.partials.letterhead', ['title' => 'Service Report', 'meta' => ['Labor Date' => $laborDate, 'Customer' => $dash($r->customer_name)]])
    <div class="content-outer"><div class="content-inner">
        <section class="card">
            <div class="card-title">Materials</div>
            <div class="card-body"><div class="grid-table"><table>
                <colgroup><col style="width:70px"><col style="width:130px"><col><col style="width:140px"></colgroup>
                <thead><tr><th>Qty</th><th>Part No</th><th>Description</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($spareparts as $s)
                        <tr><td>{{ $dash($s['qty'] ?? null) }}</td><td>{{ $dash($s['part_no'] ?? null) }}</td><td>{{ $dash($s['description'] ?? null) }}</td><td>{{ $dash($s['status'] ?? null) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div></div>
        </section>

        <section class="card">
            <div class="card-title">Evidence</div>
            <div class="card-body">
                @if (! $before && ! $after)
                    <div class="dashed" style="min-height:90px"></div>
                @else
                    <div class="two-col">
                        @foreach (['Before' => $before, 'After' => $after] as $label => $images)
                            <div>
                                <p class="label">{{ $label }}</p>
                                <div class="photos">@foreach ($images as $src)<div><img src="{{ $src }}" alt="{{ $label }}"></div>@endforeach</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <section class="card">
            <div class="card-title">Recommendation &amp; Signature</div>
            <div class="card-body"><div class="stack-5">
                <div class="dashed note">{{ filled($recommendation) ? $recommendation : 'Tidak ada catatan.' }}</div>
                <div class="two-col">
                    @foreach ($signatures as $title => $sig)
                        <div class="sig">
                            <p class="label">{{ $title }}</p>
                            <div class="sig-box">@if ($sig['image'])<img src="{{ $sig['image'] }}" alt="">@else<span>No signature</span>@endif</div>
                            <p class="name">{{ $dash($sig['name']) }}</p>
                            <p class="date">{{ $sig['date'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div></div>
        </section>

        <section class="card">
            <div class="card-title">Customer Satisfaction</div>
            <div class="card-body"><div class="survey">
                <div>
                    <p class="title">Customer Satisfaction</p>
                    <p class="hint">Scan QR code untuk mengisi feedback layanan.</p>
                    <p class="url">{{ $surveyUrl }}</p>
                </div>
                <div class="qr"><div><img src="{{ $qr }}" alt="Customer Satisfaction QR"></div></div>
            </div></div>
        </section>
    </div></div>
</div>

{{-- Sama seperti aplikasi lama: isi halaman dikecilkan bila lebih tinggi dari ruang yang ada, tidak dipotong. --}}
<script>
    window.addEventListener('load', () => {
        document.querySelectorAll('.page').forEach((page) => {
            const outer = page.querySelector('.content-outer');
            const inner = page.querySelector('.content-inner');
            const scale = Math.min(1, outer.clientHeight / inner.scrollHeight);
            if (scale < 1) {
                inner.style.transform = `scale(${scale})`;
                inner.style.width = `${100 / scale}%`;
            }
        });
    });
</script>
</body>
</html>
