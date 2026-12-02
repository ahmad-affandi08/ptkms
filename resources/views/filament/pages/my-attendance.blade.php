{{-- Gaya inline: panel Filament hanya memuat CSS miliknya, kelas Tailwind buatan sendiri tidak tersedia. --}}
<x-filament-panels::page>
    @php
        $in = $today?->localIn();
        $out = $today?->localOut();
        $state = ! $in ? 'in' : (! $out ? 'out' : 'done');
        $noLocation = $employee->attendance_mode === 'office' && ! $employee->location;
    @endphp

    <div
        x-data="{
            busy: false,
            locate(method) {
                if (! navigator.geolocation) { alert('Browser ini tidak mendukung lokasi.'); return }
                this.busy = true
                navigator.geolocation.getCurrentPosition(
                    (p) => $wire[method](p.coords.latitude, p.coords.longitude, Math.round(p.coords.accuracy)).finally(() => this.busy = false),
                    (e) => { this.busy = false; alert('Lokasi tidak bisa dibaca: ' + e.message + '. Izinkan akses lokasi untuk situs ini.') },
                    { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
                )
            },
        }"
        style="max-width: 32rem; margin: 0 auto; display: flex; flex-direction: column; gap: 1rem;"
    >
        <x-filament::section>
            <div style="text-align: center;">
                <div style="font-size: 0.875rem; color: #6b7280;">{{ $now->translatedFormat('l, d F Y') }}</div>
                <div style="font-size: 2.5rem; font-weight: 700; letter-spacing: -0.02em;" x-data="{ t: '{{ $now->format('H:i') }}' }" x-init="setInterval(() => { t = new Date().toLocaleTimeString('id-ID', { timeZone: '{{ $today?->timezone ?? ($employee->location?->timezone ?? 'Asia/Jakarta') }}', hour: '2-digit', minute: '2-digit' }).replace('.', ':') }, 10000)" x-text="t"></div>
                <div style="font-size: 0.8rem; color: #6b7280;">
                    Jadwal {{ $schedule ? substr($schedule->start_time, 0, 5).' – '.substr($schedule->end_time, 0, 5) : 'belum diatur' }}
                    @if ($employee->location) · {{ $employee->location->name }} @endif
                </div>
            </div>

            <div style="display: flex; justify-content: center; gap: 1.5rem; margin: 1rem 0; font-size: 0.875rem;">
                <div style="text-align: center;"><div style="color: #6b7280;">Masuk</div><strong>{{ $in?->format('H:i') ?? '—' }}</strong>@if ($today?->late_minutes)<div style="color: #b83336; font-size: 0.75rem;">terlambat {{ $today->late_minutes }} mnt</div>@endif</div>
                <div style="text-align: center;"><div style="color: #6b7280;">Pulang</div><strong>{{ $out?->format('H:i') ?? '—' }}</strong>@if ($today?->early_leave_minutes)<div style="color: #b45309; font-size: 0.75rem;">lebih cepat {{ $today->early_leave_minutes }} mnt</div>@endif</div>
                <div style="text-align: center;"><div style="color: #6b7280;">Jam kerja</div><strong>{{ $today?->work_minutes ? intdiv($today->work_minutes, 60).'j '.($today->work_minutes % 60).'m' : '—' }}</strong></div>
            </div>

            @if ($noLocation)
                <p style="text-align: center; color: #b83336; font-size: 0.875rem;">Lokasi kerja Anda belum diatur oleh SDM, jadi absen belum bisa dipakai.</p>
            @elseif ($state === 'done')
                <p style="text-align: center; color: #15803d; font-weight: 600;">Absen hari ini selesai. Terima kasih.</p>
            @else
                @if ($selfie)
                    <label style="display: block; margin-bottom: 0.75rem; font-size: 0.875rem;">
                        <span style="display: block; margin-bottom: 0.25rem; font-weight: 500;">Foto selfie</span>
                        <input type="file" accept="image/*" capture="user" wire:model="photo" style="width: 100%; font-size: 0.875rem;">
                        <span wire:loading wire:target="photo" style="font-size: 0.75rem; color: #6b7280;">Mengunggah foto…</span>
                        @error('photo') <span style="color: #b83336; font-size: 0.75rem;">{{ $message }}</span> @enderror
                    </label>
                @endif
                @if ($state === 'in' && $employee->attendance_mode === 'field')
                    <label style="display: block; margin-bottom: 0.75rem; font-size: 0.875rem;">
                        <span style="display: block; margin-bottom: 0.25rem; font-weight: 500;">Catatan (mis. lokasi dinas / nama rumah sakit)</span>
                        <input type="text" wire:model="note" maxlength="200" style="width: 100%; border: 1px solid #d1d5db; border-radius: 0.5rem; padding: 0.5rem 0.75rem;">
                    </label>
                @endif

                <x-filament::button size="xl" style="width: 100%;" x-bind:disabled="busy" x-on:click="locate('{{ $state === 'in' ? 'clockIn' : 'clockOut' }}')" wire:loading.attr="disabled">
                    <span x-show="! busy">{{ $state === 'in' ? 'Absen Masuk' : 'Absen Pulang' }}</span>
                    <span x-show="busy" x-cloak>Membaca lokasi…</span>
                </x-filament::button>
                <p style="margin-top: 0.5rem; text-align: center; font-size: 0.75rem; color: #6b7280;">
                    @if ($employee->attendance_mode === 'office') Absen hanya bisa dalam radius {{ $employee->location?->radius_m }} m dari {{ $employee->location?->name }}. @else Lokasi Anda dicatat saat absen. @endif
                </p>
            @endif
        </x-filament::section>

        <x-filament::section heading="14 hari terakhir" compact>
            @forelse ($recent as $row)
                <div style="display: flex; justify-content: space-between; border-bottom: 1px solid #f3f4f6; padding: 0.4rem 0; font-size: 0.85rem;">
                    <span>{{ $row->date->translatedFormat('D, d M') }}</span>
                    <span>{{ $row->localIn()?->format('H:i') ?? '—' }} – {{ $row->localOut()?->format('H:i') ?? '—' }}
                        @if ($row->late_minutes)<span style="color: #b83336;">· telat {{ $row->late_minutes }}m</span>@endif
                        @if ($row->mode === 'field')<span style="color: #6b7280;">· lapangan</span>@endif
                    </span>
                </div>
            @empty
                <p style="font-size: 0.875rem; color: #6b7280;">Belum ada absensi.</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
