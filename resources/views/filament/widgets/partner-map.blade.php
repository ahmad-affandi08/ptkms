{{-- Gaya inline: panel Filament hanya memuat CSS miliknya, kelas Tailwind buatan sendiri tidak tersedia. --}}
<x-filament-widgets::widget>
    <x-filament::section heading="Peta mitra rumah sakit" :description="$totals['hospitals'].' rumah sakit di '.$totals['provinces'].' provinsi · '.$totals['maintenance'].' maintenance'">
        <div
            x-data="{
                info: @js(collect($provinces)->keyBy('code')->map(fn ($p) => ['count' => $p['count'], 'maintenance' => $p['maintenance']])),
                names: @js(collect($shapes)->pluck('name', 'code')),
                hovered: null,
                selected: null,
                tip: { x: 0, y: 0 },
                fill(code) {
                    const n = this.info[code]?.count ?? 0
                    return n === 0 ? '#f3f4f6' : (n <= 3 ? '#fde68a' : '#86efac')
                },
                move(e) {
                    const r = this.$refs.box.getBoundingClientRect()
                    this.tip = { x: e.clientX - r.left + 12, y: e.clientY - r.top + 12 }
                },
                toggle(code) { this.selected = this.selected === code ? null : code },
            }"
            style="display: flex; flex-wrap: wrap; gap: 1.5rem; align-items: flex-start;"
        >
            <div style="flex: 2 1 380px; min-width: 0;">
                <div x-ref="box" style="position: relative;" x-on:mousemove="move($event)">
                    <svg viewBox="0 0 {{ $width }} {{ $height }}" style="width: 100%; height: auto; display: block;" role="img" aria-label="Peta Indonesia dengan rumah sakit mitra per provinsi">
                        @foreach ($shapes as $shape)
                            <path
                                d="{{ $shape['path'] }}"
                                x-bind:fill="fill('{{ $shape['code'] }}')"
                                x-bind:stroke="selected === '{{ $shape['code'] }}' || hovered === '{{ $shape['code'] }}' ? '#b83336' : '#9ca3af'"
                                x-bind:stroke-width="selected === '{{ $shape['code'] }}' || hovered === '{{ $shape['code'] }}' ? 2 : 0.6"
                                x-bind:style="{ cursor: info['{{ $shape['code'] }}'] ? 'pointer' : 'default' }"
                                x-on:mouseenter="hovered = '{{ $shape['code'] }}'"
                                x-on:mouseleave="hovered = null"
                                x-on:click="info['{{ $shape['code'] }}'] && toggle('{{ $shape['code'] }}')"
                            />
                        @endforeach
                    </svg>
                    <div
                        x-show="hovered" x-cloak
                        x-bind:style="{ left: tip.x + 'px', top: tip.y + 'px' }"
                        style="position: absolute; z-index: 10; max-width: 18rem; pointer-events: none; border-radius: 0.5rem; background: #111827; color: #fff; padding: 0.5rem 0.75rem; font-size: 0.75rem; line-height: 1.25rem; box-shadow: 0 4px 12px rgba(0,0,0,.25);"
                    >
                        <div style="font-weight: 600;" x-text="names[hovered]"></div>
                        <div x-show="info[hovered]" x-text="info[hovered] ? info[hovered].count + ' rumah sakit · ' + info[hovered].maintenance + ' maintenance' : ''"></div>
                        <div x-show="!info[hovered]" style="color: #d1d5db;">Belum ada mitra</div>
                    </div>
                </div>
                <div style="margin-top: 0.75rem; display: flex; flex-wrap: wrap; gap: 1rem; font-size: 0.75rem; color: #4b5563;">
                    <span style="display: flex; align-items: center; gap: 0.25rem;"><i style="display: inline-block; width: 0.75rem; height: 0.75rem; border-radius: 0.2rem; background: #f3f4f6; border: 1px solid #9ca3af;"></i> Belum ada mitra</span>
                    <span style="display: flex; align-items: center; gap: 0.25rem;"><i style="display: inline-block; width: 0.75rem; height: 0.75rem; border-radius: 0.2rem; background: #fde68a;"></i> 1–3 rumah sakit</span>
                    <span style="display: flex; align-items: center; gap: 0.25rem;"><i style="display: inline-block; width: 0.75rem; height: 0.75rem; border-radius: 0.2rem; background: #86efac;"></i> 4 atau lebih</span>
                </div>
            </div>

            <div style="flex: 1 1 240px; min-width: 0;">
                <div style="margin-bottom: 0.5rem; font-size: 0.875rem; font-weight: 600;">Provinsi mitra</div>
                @forelse ($provinces as $province)
                    <button
                        type="button"
                        x-on:click="toggle('{{ $province['code'] }}')"
                        x-bind:style="{ borderColor: selected === '{{ $province['code'] }}' ? '#b83336' : '' }"
                        style="display: block; width: 100%; margin-bottom: 0.5rem; border: 1px solid #e5e7eb; border-radius: 0.5rem; padding: 0.75rem; text-align: left; font-size: 0.875rem; background: transparent; cursor: pointer;"
                    >
                        <span style="display: flex; justify-content: space-between; font-weight: 500;"><span>{{ $province['name'] }}</span><span>{{ $province['count'] }} RS</span></span>
                        <span style="font-size: 0.75rem; color: #6b7280;">{{ $province['maintenance'] }} maintenance @unless ($province['shape']) · tidak ada bentuk di peta @endunless</span>
                        <ul x-show="selected === '{{ $province['code'] }}'" x-cloak style="margin: 0.5rem 0 0; padding: 0.5rem 0 0; border-top: 1px solid #f3f4f6; list-style: none; font-size: 0.75rem;">
                            @foreach ($province['hospitals'] as $hospital)
                                <li style="margin-bottom: 0.25rem;"><span style="font-weight: 500;">{{ $hospital['name'] }}</span> · {{ $hospital['maintenance'] }}x<br><span style="color: #6b7280;">{{ $hospital['address'] }}</span></li>
                            @endforeach
                        </ul>
                    </button>
                @empty
                    <p style="font-size: 0.875rem; color: #6b7280;">Belum ada data mitra. Tambahkan lewat menu Servis → Mitra Rumah Sakit.</p>
                @endforelse
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
