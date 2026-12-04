<x-filament-panels::page>
    @if ($this->isHr())
        <div style="max-width: 20rem;">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="employeeId">
                    @foreach ($this->employees() as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    @endif

    @if (! $employee)
        <x-filament::section>Akun Anda belum terhubung ke data karyawan.</x-filament::section>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: 1rem;">
            <x-filament::section compact><div style="font-size: 0.8rem; color: #6b7280;">Saldo saat ini</div><div style="font-size: 1.75rem; font-weight: 700;">{{ $balance }} hari</div></x-filament::section>
            <x-filament::section compact><div style="font-size: 0.8rem; color: #6b7280;">Tersedia (dikurangi pengajuan menunggu)</div><div style="font-size: 1.75rem; font-weight: 700;">{{ $available }} hari</div></x-filament::section>
            <x-filament::section compact><div style="font-size: 0.8rem; color: #6b7280;">Tanggal masuk</div><div style="font-size: 1.1rem; font-weight: 600;">{{ $employee->join_date?->translatedFormat('d M Y') ?? 'Belum diisi SDM' }}</div></x-filament::section>
        </div>

        @unless ($employee->join_date)
            <p style="font-size: 0.875rem; color: #b83336;">Hak cuti tahunan muncul setelah 12 bulan bekerja; tanggal masuk belum diisi, jadi belum bisa dihitung.</p>
        @endunless

        <x-filament::section heading="Riwayat saldo" compact>
            <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                <thead><tr style="text-align: left; border-bottom: 2px solid #e5e7eb;"><th style="padding: 0.4rem;">Berlaku</th><th>Jenis</th><th>Keterangan</th><th style="text-align: right;">Hari</th><th>Hangus</th></tr></thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr style="border-bottom: 1px solid #f3f4f6;">
                            <td style="padding: 0.4rem;">{{ $entry->effective_date->translatedFormat('d M Y') }}</td>
                            <td>{{ \App\Domain\Hr\Models\LeaveBalance::KINDS[$entry->kind] }}</td>
                            <td>{{ $entry->note }}</td>
                            <td style="text-align: right; color: {{ $entry->days < 0 ? '#b83336' : '#15803d' }}; font-weight: 600;">{{ $entry->days > 0 ? '+' : '' }}{{ $entry->days }}</td>
                            <td>{{ $entry->expires_on?->translatedFormat('d M Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="padding: 0.75rem; color: #6b7280;">Belum ada hak cuti.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>
