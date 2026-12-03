@php($rp = fn ($n) => \App\Support\Sales\Money::rp($n))
<table style="width: 100%; border-collapse: collapse; font-size: 0.9rem;">
    <thead><tr style="text-align: right; border-bottom: 2px solid #e5e7eb;"><th style="text-align: left; padding: 0.4rem;">Pemeriksaan</th><th style="padding: 0.4rem;">Buku besar</th><th style="padding: 0.4rem;">Buku pembantu</th><th style="padding: 0.4rem;">Selisih</th></tr></thead>
    <tbody>
        @foreach ($checks as $c)
            @php($diff = round($c['ledger'] - $c['subledger'], 2))
            <tr style="border-bottom: 1px solid #f3f4f6; text-align: right;">
                <td style="text-align: left; padding: 0.4rem;"><strong>{{ $c['label'] }}</strong><br><span style="color: #6b7280; font-size: 0.75rem;">{{ $c['note'] }}</span></td>
                <td style="padding: 0.4rem;">{{ $rp($c['ledger']) }}</td><td style="padding: 0.4rem;">{{ $rp($c['subledger']) }}</td>
                <td style="padding: 0.4rem; font-weight: 700; color: {{ abs($diff) < 0.5 ? '#15803d' : '#b83336' }};">{{ abs($diff) < 0.5 ? 'Cocok' : $rp($diff) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<div style="margin-top: 1rem; font-size: 0.9rem;">
    <p><strong>Dokumen belum berjurnal:</strong>
        @if ($pending) @foreach ($pending as $label => $n) <span style="margin-right: 0.75rem;">{{ $label }}: {{ $n }}</span> @endforeach
        @else <span style="color: #15803d;">tidak ada</span> @endif
    </p>
    <p style="color: #6b7280;">Tanggal mulai pencatatan: {{ $start ? $start->format('d M Y') : 'belum diatur (semua dokumen dijurnalkan)' }} · Buku ditutup sampai: {{ $locked ? $locked->format('d M Y') : 'belum ada' }}.</p>
</div>
