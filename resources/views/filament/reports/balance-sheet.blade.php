@php($rp = fn ($n) => \App\Support\Sales\Money::rp($n))
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr)); gap: 2rem; font-size: 0.9rem;">
    <table style="border-collapse: collapse; width: 100%;">
        <tr><td colspan="2" style="padding: 0.4rem 0; font-weight: 700;">Aset</td></tr>
        @foreach ($report['asset'] as $r)<tr><td style="padding: 0.2rem 0.4rem 0.2rem 1rem;">{{ $r['account']->code }} · {{ $r['account']->name }}</td><td style="text-align: right;">{{ $rp($r['amount']) }}</td></tr>@endforeach
        <tr style="font-weight: 700; border-top: 2px solid #e5e7eb;"><td style="padding: 0.4rem;">Total aset</td><td style="text-align: right;">{{ $rp($report['assets']) }}</td></tr>
    </table>
    <table style="border-collapse: collapse; width: 100%;">
        <tr><td colspan="2" style="padding: 0.4rem 0; font-weight: 700;">Kewajiban</td></tr>
        @foreach ($report['liability'] as $r)<tr><td style="padding: 0.2rem 0.4rem 0.2rem 1rem;">{{ $r['account']->code }} · {{ $r['account']->name }}</td><td style="text-align: right;">{{ $rp($r['amount']) }}</td></tr>@endforeach
        <tr style="border-top: 1px solid #e5e7eb;"><td style="padding: 0.2rem 0.4rem;">Total kewajiban</td><td style="text-align: right;">{{ $rp($report['liabilities']) }}</td></tr>
        <tr><td colspan="2" style="padding: 0.8rem 0 0.4rem; font-weight: 700;">Ekuitas</td></tr>
        @foreach ($report['equity'] as $r)<tr><td style="padding: 0.2rem 0.4rem 0.2rem 1rem;">{{ $r['account']->code }} · {{ $r['account']->name }}</td><td style="text-align: right;">{{ $rp($r['amount']) }}</td></tr>@endforeach
        <tr><td style="padding: 0.2rem 0.4rem 0.2rem 1rem;">Laba berjalan <span style="color: #6b7280;">(belum ditutup)</span></td><td style="text-align: right;">{{ $rp($report['earnings']) }}</td></tr>
        <tr style="border-top: 1px solid #e5e7eb;"><td style="padding: 0.2rem 0.4rem;">Total ekuitas</td><td style="text-align: right;">{{ $rp($report['equities']) }}</td></tr>
        <tr style="font-weight: 700; border-top: 2px solid #e5e7eb;"><td style="padding: 0.4rem;">Total kewajiban + ekuitas</td><td style="text-align: right;">{{ $rp($report['liabilities'] + $report['equities']) }}</td></tr>
    </table>
</div>
@if (abs($report['assets'] - $report['liabilities'] - $report['equities']) > 0.005)<p style="color: #b83336; margin-top: 0.75rem;">Neraca tidak seimbang: selisih {{ $rp($report['assets'] - $report['liabilities'] - $report['equities']) }}. Biasanya saldo awal belum dimasukkan.</p>@endif
