@php($rp = fn ($n) => \App\Support\Sales\Money::rp($n))
@php($block = fn ($key) => collect($report[$key])->sum('amount'))
<table style="width: 100%; max-width: 40rem; border-collapse: collapse; font-size: 0.9rem;">
    @foreach (['revenue' => 'Pendapatan', 'cogs' => 'Harga pokok'] as $key => $label)
        <tr><td colspan="2" style="padding: 0.6rem 0.4rem 0.2rem; font-weight: 700;">{{ $label }}</td></tr>
        @foreach ($report[$key] as $r)<tr><td style="padding: 0.2rem 0.4rem 0.2rem 1.2rem;">{{ $r['account']->code }} · {{ $r['account']->name }}</td><td style="text-align: right;">{{ $rp($r['amount']) }}</td></tr>@endforeach
        <tr style="border-top: 1px solid #e5e7eb;"><td style="padding: 0.2rem 0.4rem;">Jumlah {{ strtolower($label) }}</td><td style="text-align: right;">{{ $rp($block($key)) }}</td></tr>
        @if ($key === 'cogs')<tr style="font-weight: 700; border-top: 2px solid #e5e7eb;"><td style="padding: 0.4rem;">Laba kotor</td><td style="text-align: right;">{{ $rp($report['gross']) }}</td></tr>@endif
    @endforeach
    <tr><td colspan="2" style="padding: 0.6rem 0.4rem 0.2rem; font-weight: 700;">Beban</td></tr>
    @foreach ($report['expense'] as $r)<tr><td style="padding: 0.2rem 0.4rem 0.2rem 1.2rem;">{{ $r['account']->code }} · {{ $r['account']->name }}</td><td style="text-align: right;">{{ $rp($r['amount']) }}</td></tr>@endforeach
    <tr style="border-top: 1px solid #e5e7eb;"><td style="padding: 0.2rem 0.4rem;">Jumlah beban</td><td style="text-align: right;">{{ $rp($block('expense')) }}</td></tr>
    <tr style="font-weight: 700; border-top: 2px solid #e5e7eb; font-size: 1rem;"><td style="padding: 0.5rem 0.4rem;">Laba (rugi) bersih</td><td style="text-align: right; color: {{ $report['net'] < 0 ? '#b83336' : 'inherit' }};">{{ $rp($report['net']) }}</td></tr>
</table>
@if (! $report['revenue'] && ! $report['cogs'] && ! $report['expense'])<p style="color: #6b7280; margin-top: 0.5rem;">Belum ada jurnal pendapatan atau beban pada periode ini.</p>@endif
