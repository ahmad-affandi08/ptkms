<x-filament-panels::page>
    <x-filament::section compact>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem; white-space: nowrap;">
                <thead>
                    <tr style="text-align: right; border-bottom: 2px solid #e5e7eb;">
                        <th style="text-align: left; padding: 0.5rem;">Pelanggan</th>
                        @foreach (\App\Filament\Pages\ReceivablesAging::BUCKETS as $label) <th style="padding: 0.5rem;">{{ $label }}</th> @endforeach
                        <th style="padding: 0.5rem;">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr style="border-bottom: 1px solid #f3f4f6; text-align: right;">
                            <td style="text-align: left; padding: 0.5rem;"><strong>{{ $row['customer'] }}</strong></td>
                            @foreach (array_keys(\App\Filament\Pages\ReceivablesAging::BUCKETS) as $key)
                                <td style="padding: 0.5rem; {{ $key === 'over' && $row[$key] > 0 ? 'color: #b83336; font-weight: 600;' : '' }}">{{ $row[$key] > 0 ? \App\Support\Sales\Money::rp($row[$key]) : '–' }}</td>
                            @endforeach
                            <td style="padding: 0.5rem; font-weight: 700;">{{ \App\Support\Sales\Money::rp($row['total']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="padding: 1rem; color: #6b7280;">Tidak ada piutang berjalan.</td></tr>
                    @endforelse
                </tbody>
                @if ($rows)
                    <tfoot>
                        <tr style="text-align: right; border-top: 2px solid #e5e7eb; font-weight: 700;">
                            <td style="text-align: left; padding: 0.5rem;">Total</td>
                            @foreach (array_keys(\App\Filament\Pages\ReceivablesAging::BUCKETS) as $key) <td style="padding: 0.5rem;">{{ \App\Support\Sales\Money::rp($totals[$key]) }}</td> @endforeach
                            <td style="padding: 0.5rem;">{{ \App\Support\Sales\Money::rp($grand) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <p style="margin-top: 0.75rem; font-size: 0.75rem; color: #6b7280;">Hanya faktur yang masih punya sisa tagihan. Umur dihitung dari tanggal jatuh tempo.</p>
    </x-filament::section>
</x-filament-panels::page>
