@php($rp = fn ($n) => abs($n) < 0.005 ? '–' : \App\Support\Sales\Money::rp($n))
@if (! $account)
    <p style="color: #6b7280;">Pilih akun untuk melihat buku besarnya.</p>
@else
    <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
        <thead><tr style="text-align: right; border-bottom: 2px solid #e5e7eb;">
            <th style="text-align: left; padding: 0.4rem;">Tanggal</th><th style="text-align: left; padding: 0.4rem;">Jurnal</th><th style="text-align: left; padding: 0.4rem;">Keterangan</th><th style="padding: 0.4rem;">Debit</th><th style="padding: 0.4rem;">Kredit</th><th style="padding: 0.4rem;">Saldo</th>
        </tr></thead>
        <tbody>
            <tr style="text-align: right; color: #6b7280;"><td colspan="5" style="text-align: left; padding: 0.4rem;">Saldo awal</td><td style="padding: 0.4rem;">{{ \App\Support\Sales\Money::rp($ledger['opening']) }}</td></tr>
            @foreach ($ledger['rows'] as $r)
                <tr style="border-bottom: 1px solid #f3f4f6; text-align: right;">
                    <td style="text-align: left; padding: 0.4rem; white-space: nowrap;">{{ $r['journal']->date->format('d M Y') }}</td>
                    <td style="text-align: left; padding: 0.4rem; white-space: nowrap;"><a href="{{ \App\Filament\Resources\JournalResource::getUrl('view', ['record' => $r['journal']]) }}" style="text-decoration: underline;">{{ $r['journal']->number }}</a></td>
                    <td style="text-align: left; padding: 0.4rem;">{{ $r['journal']->description }}@if ($r['line']->memo)<span style="color: #6b7280;"> · {{ $r['line']->memo }}</span>@endif</td>
                    <td style="padding: 0.4rem;">{{ $rp($r['line']->debit) }}</td><td style="padding: 0.4rem;">{{ $rp($r['line']->credit) }}</td><td style="padding: 0.4rem;">{{ \App\Support\Sales\Money::rp($r['balance']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr style="text-align: right; border-top: 2px solid #e5e7eb; font-weight: 700;"><td colspan="5" style="text-align: left; padding: 0.4rem;">Saldo akhir ({{ $account->isDebitNormal() ? 'debit' : 'kredit' }} normal)</td><td style="padding: 0.4rem;">{{ \App\Support\Sales\Money::rp($ledger['closing']) }}</td></tr></tfoot>
    </table>
@endif
