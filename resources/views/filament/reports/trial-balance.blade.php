@php($rp = fn ($n) => abs($n) < 0.005 ? '–' : \App\Support\Sales\Money::rp($n))
<table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
    <thead><tr style="text-align: right; border-bottom: 2px solid #e5e7eb;">
        <th style="text-align: left; padding: 0.4rem;">Akun</th><th style="padding: 0.4rem;">Saldo awal</th><th style="padding: 0.4rem;">Debit</th><th style="padding: 0.4rem;">Kredit</th><th style="padding: 0.4rem;">Saldo akhir (debit)</th><th style="padding: 0.4rem;">Saldo akhir (kredit)</th>
    </tr></thead>
    <tbody>
        @forelse ($rows as $r)
            <tr style="border-bottom: 1px solid #f3f4f6; text-align: right;">
                <td style="text-align: left; padding: 0.4rem;">{{ $r['account']->code }} · {{ $r['account']->name }}</td>
                <td style="padding: 0.4rem; color: #6b7280;">{{ $r['opening'] == 0 ? '–' : \App\Support\Sales\Money::rp($r['opening']).($r['opening'] < 0 ? ' K' : ' D') }}</td>
                <td style="padding: 0.4rem;">{{ $rp($r['debit']) }}</td><td style="padding: 0.4rem;">{{ $rp($r['credit']) }}</td>
                <td style="padding: 0.4rem;">{{ $rp(max($r['closing'], 0)) }}</td><td style="padding: 0.4rem;">{{ $rp(max(-$r['closing'], 0)) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" style="padding: 1rem; color: #6b7280;">Belum ada jurnal pada periode ini.</td></tr>
        @endforelse
    </tbody>
    @if ($rows)
        <tfoot><tr style="text-align: right; border-top: 2px solid #e5e7eb; font-weight: 700;">
            <td style="text-align: left; padding: 0.4rem;">Total</td><td></td><td style="padding: 0.4rem;">{{ $rp(array_sum(array_column($rows, 'debit'))) }}</td><td style="padding: 0.4rem;">{{ $rp(array_sum(array_column($rows, 'credit'))) }}</td>
            <td style="padding: 0.4rem;">{{ $rp($debit) }}</td><td style="padding: 0.4rem;">{{ $rp($credit) }}</td>
        </tr></tfoot>
    @endif
</table>
@if ($rows && abs($debit - $credit) > 0.005)<p style="color: #b83336; margin-top: 0.5rem;">Neraca saldo tidak seimbang. Hubungi administrator.</p>@endif
