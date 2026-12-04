<x-filament-panels::page>
    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem;">
        <div style="min-width: 12rem;">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="month">
                    @foreach ($this->months() as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
        <div style="min-width: 12rem;">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="department">
                    <option value="">Semua departemen</option>
                    @foreach ($this->departments() as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    </div>

    @php($rows = $this->rows())
    <x-filament::section compact>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem; white-space: nowrap;">
                <thead>
                    <tr style="text-align: right; border-bottom: 2px solid #e5e7eb;">
                        <th style="text-align: left; padding: 0.5rem;">Karyawan</th>
                        @foreach (\App\Domain\Hr\Support\Recap::COLUMNS as $label) <th style="padding: 0.5rem;">{{ $label }}</th> @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr style="border-bottom: 1px solid #f3f4f6; text-align: right;">
                            <td style="text-align: left; padding: 0.5rem;"><strong>{{ $row['employee']->full_name }}</strong><br><span style="color: #6b7280;">{{ $row['employee']->department?->name }}</span></td>
                            @foreach (array_keys(\App\Domain\Hr\Support\Recap::COLUMNS) as $key)
                                <td style="padding: 0.5rem; {{ $key === 'absent' && $row[$key] ? 'color: #b83336; font-weight: 600;' : '' }}">{{ $row[$key] ?: '–' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="14" style="padding: 1rem; color: #6b7280;">Belum ada karyawan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p style="margin-top: 0.75rem; font-size: 0.75rem; color: #6b7280;">Alfa dihitung untuk hari kerja yang sudah lewat tanpa absen dan tanpa cuti/izin disetujui. Hari ini belum dihitung. Lembur hanya yang sudah disetujui.</p>
    </x-filament::section>
</x-filament-panels::page>
