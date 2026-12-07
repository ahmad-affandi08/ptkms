import { Paper, Text } from '@mantine/core';
import { useRef, useState } from 'react';
import type { MouseEvent } from 'react';
import { EmptyState, Section } from '@/admin/components';

export type MapData = {
    width: number;
    height: number;
    shapes: { code: string; name: string | null; path: string }[];
    provinces: {
        code: string;
        name: string;
        count: number;
        maintenance: number;
        shape: boolean;
        hospitals: { name: string; address: string; maintenance: number }[];
    }[];
    totals: { hospitals: number; provinces: number; maintenance: number };
};

const fill = (n: number) =>
    n === 0 ? '#f3f4f6' : n <= 3 ? '#fde68a' : '#86efac';

/** Peta Indonesia rumah sakit mitra per provinsi (SVG dari resources/data), dengan daftar provinsi di sebelahnya. */
export function PartnerMap({ map }: { map: MapData }) {
    const [hovered, setHovered] = useState<string | null>(null);
    const [selected, setSelected] = useState<string | null>(null);
    const [tip, setTip] = useState({ x: 0, y: 0 });
    const box = useRef<HTMLDivElement>(null);
    const info = Object.fromEntries(map.provinces.map((p) => [p.code, p]));
    const toggle = (code: string) =>
        setSelected((s) => (s === code ? null : code));
    const move = (e: MouseEvent) => {
        const r = box.current?.getBoundingClientRect();

        if (r) {
            setTip({ x: e.clientX - r.left + 12, y: e.clientY - r.top + 12 });
        }
    };
    const name = (code: string) =>
        map.shapes.find((s) => s.code === code)?.name ?? code;
    const t = map.totals;

    return (
        <Section
            title="Peta mitra rumah sakit"
            description={`${t.hospitals} rumah sakit di ${t.provinces} provinsi · ${t.maintenance} maintenance`}
        >
            <div className="flex flex-wrap items-start gap-6">
                <div className="min-w-0 flex-[2_1_380px]">
                    <div ref={box} className="relative" onMouseMove={move}>
                        <svg
                            viewBox={`0 0 ${map.width} ${map.height}`}
                            className="block h-auto w-full"
                            role="img"
                            aria-label="Peta Indonesia dengan rumah sakit mitra per provinsi"
                        >
                            {map.shapes.map((s) => {
                                const active =
                                    selected === s.code || hovered === s.code;
                                const has = !!info[s.code];

                                return (
                                    <path
                                        key={s.code}
                                        d={s.path}
                                        fill={fill(info[s.code]?.count ?? 0)}
                                        stroke={active ? '#b83336' : '#9ca3af'}
                                        strokeWidth={active ? 2 : 0.6}
                                        style={{
                                            cursor: has ? 'pointer' : 'default',
                                        }}
                                        tabIndex={has ? 0 : undefined}
                                        role={has ? 'button' : undefined}
                                        aria-label={
                                            has
                                                ? `${s.name}: ${info[s.code].count} rumah sakit`
                                                : undefined
                                        }
                                        onMouseEnter={() => setHovered(s.code)}
                                        onMouseLeave={() => setHovered(null)}
                                        onClick={() => has && toggle(s.code)}
                                        onKeyDown={(e) =>
                                            has &&
                                            (e.key === 'Enter' ||
                                                e.key === ' ') &&
                                            toggle(s.code)
                                        }
                                    />
                                );
                            })}
                        </svg>
                        {hovered && (
                            <div
                                className="pointer-events-none absolute z-10 max-w-72 rounded-lg bg-gray-900 px-3 py-2 text-xs leading-5 text-white shadow-lg"
                                style={{ left: tip.x, top: tip.y }}
                            >
                                <div className="font-semibold">
                                    {name(hovered)}
                                </div>
                                {info[hovered] ? (
                                    <div>
                                        {info[hovered].count} rumah sakit ·{' '}
                                        {info[hovered].maintenance} maintenance
                                    </div>
                                ) : (
                                    <div className="text-gray-300">
                                        Belum ada mitra
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                    <div className="mt-3 flex flex-wrap gap-4 text-xs text-stone-600">
                        {[
                            ['#f3f4f6', 'Belum ada mitra'],
                            ['#fde68a', '1–3 rumah sakit'],
                            ['#86efac', '4 atau lebih'],
                        ].map(([c, label]) => (
                            <span
                                key={label}
                                className="flex items-center gap-1"
                            >
                                <i
                                    className="inline-block size-3 rounded-sm border border-gray-400"
                                    style={{ background: c }}
                                />
                                {label}
                            </span>
                        ))}
                    </div>
                </div>

                <div className="min-w-0 flex-[1_1_240px]">
                    <Text fw={600} size="sm" mb={8}>
                        Provinsi mitra
                    </Text>
                    {map.provinces.length === 0 ? (
                        <EmptyState
                            icon="map-pin"
                            title="Belum ada data mitra"
                            description="Tambahkan rumah sakit lewat tombol Tambah di bawah."
                        />
                    ) : (
                        map.provinces.map((p) => (
                            <Paper
                                key={p.code}
                                withBorder
                                p="xs"
                                mb={8}
                                component="button"
                                type="button"
                                onClick={() => toggle(p.code)}
                                aria-expanded={selected === p.code}
                                className="block w-full cursor-pointer text-left"
                                style={{
                                    borderColor:
                                        selected === p.code
                                            ? '#b83336'
                                            : undefined,
                                }}
                            >
                                <span className="flex justify-between text-sm font-medium">
                                    <span>{p.name}</span>
                                    <span>{p.count} RS</span>
                                </span>
                                <span className="text-xs text-stone-500">
                                    {p.maintenance} maintenance
                                    {!p.shape && ' · tidak ada bentuk di peta'}
                                </span>
                                {selected === p.code && (
                                    <ul className="mt-2 list-none border-t border-stone-100 p-0 pt-2 text-xs">
                                        {p.hospitals.map((h) => (
                                            <li key={h.name} className="mb-1">
                                                <span className="font-medium">
                                                    {h.name}
                                                </span>{' '}
                                                · {h.maintenance}x
                                                <br />
                                                <span className="text-stone-500">
                                                    {h.address}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Paper>
                        ))
                    )}
                </div>
            </div>
        </Section>
    );
}
