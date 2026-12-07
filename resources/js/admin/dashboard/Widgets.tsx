import { Link } from '@inertiajs/react';
import { BarChart, LineChart } from '@mantine/charts';
import { Paper, Table, Text } from '@mantine/core';
import { IconCheck, IconChevronRight } from '@tabler/icons-react';
import { EmptyState } from '../components/EmptyState';
import { formatNumber, formatRupiah } from '../lib/format';
import type { DashChart, DashKpi, DashTable, DashTask } from '../lib/types';

const TONE: Record<string, string> = {
    good: 'green',
    warn: 'orange',
    bad: 'red',
    info: 'cyan',
};

const palette = (name?: string, fallback = 'signal') => {
    const c = name ?? fallback;

    return c.includes('.') ? c : `${c}.6`;
};

/** `1,2 jt`, `3,4 M`: sumbu grafik rupiah tanpa deretan nol. */
function compactRupiah(n: number): string {
    const abs = Math.abs(n);
    const f = (v: number, unit: string) =>
        `${(Math.round(v * 10) / 10).toString().replace('.', ',')} ${unit}`;

    if (abs >= 1e9) {
        return f(n / 1e9, 'M');
    }

    if (abs >= 1e6) {
        return f(n / 1e6, 'jt');
    }

    if (abs >= 1e3) {
        return f(n / 1e3, 'rb');
    }

    return String(n);
}

function Heading({ children }: { children: string }) {
    return (
        <h2 className="m-0 font-display text-[0.8125rem] font-semibold tracking-[0.08em] text-(--color-steel) uppercase">
            {children}
        </h2>
    );
}

export function KpiCard({ kpi }: { kpi: DashKpi }) {
    const color = kpi.tone ? TONE[kpi.tone] : 'gray';
    const body = (
        <Paper
            p="md"
            h="100%"
            className="relative overflow-hidden transition-shadow hover:shadow-[0_2px_8px_rgb(28_27_26/0.1)]"
        >
            <span
                aria-hidden
                className="absolute inset-y-0 left-0 w-[3px]"
                style={{ background: `var(--mantine-color-${color}-5)` }}
            />
            <Text size="xs" fw={600} c="dimmed" tt="uppercase" lts="0.05em">
                {kpi.label}
            </Text>
            <Text
                mt={4}
                fz={26}
                lh={1.15}
                fw={600}
                ff="var(--mantine-font-family-headings)"
                className="tnum"
            >
                {kpi.value}
            </Text>
            {kpi.hint && (
                <Text
                    size="xs"
                    c={kpi.tone === 'bad' ? 'red.7' : 'dimmed'}
                    mt={4}
                >
                    {kpi.hint}
                </Text>
            )}
        </Paper>
    );

    return kpi.url ? (
        <Link href={kpi.url} className="block text-inherit no-underline">
            {body}
        </Link>
    ) : (
        body
    );
}

export function TaskList({ tasks }: { tasks: DashTask[] }) {
    return (
        <Paper h="100%" p={0}>
            <div className="border-b border-(--color-line) px-4 py-2.5">
                <Heading>Perlu tindakan Anda</Heading>
            </div>
            {tasks.length === 0 ? (
                <div className="flex items-center gap-2 px-4 py-5 text-sm text-(--color-steel)">
                    <IconCheck size={18} className="text-(--color-clinic)" />
                    Tidak ada yang menunggu Anda.
                </div>
            ) : (
                <ul className="m-0 list-none p-0">
                    {tasks.map((t) => (
                        <li
                            key={t.label}
                            className="border-b border-(--color-line) last:border-b-0"
                        >
                            <Link
                                href={t.url}
                                className="flex items-center gap-3 px-4 py-2.5 text-inherit no-underline hover:bg-black/[0.03]"
                            >
                                <span
                                    className="tnum inline-flex h-7 min-w-7 items-center justify-center rounded-full px-2 text-[0.8125rem] font-semibold text-white"
                                    style={{
                                        background: `var(--mantine-color-${TONE[t.tone ?? 'info']}-${t.tone === 'warn' ? 7 : 6})`,
                                    }}
                                >
                                    {formatNumber(t.count)}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-[0.8125rem] leading-snug font-medium">
                                        {t.label}
                                    </span>
                                    {t.detail && (
                                        <span className="block text-xs text-(--color-steel)">
                                            {t.detail}
                                        </span>
                                    )}
                                </span>
                                <IconChevronRight
                                    size={15}
                                    className="shrink-0 text-(--color-steel)"
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Paper>
    );
}

export function ChartCard({ chart }: { chart: DashChart }) {
    const fmt = (v: number) =>
        chart.money ? formatRupiah(v) : formatNumber(v);
    const hasValue = chart.data.some((row) =>
        chart.series.some((s) => Number(row[s.name]) !== 0),
    );
    const series = chart.series.map((s) => ({
        name: s.name,
        label: s.label,
        color: palette(s.color),
    }));
    const common = {
        h: 240,
        data: chart.data,
        dataKey: chart.x,
        series,
        withLegend: series.length > 1,
        valueFormatter: fmt,
        gridAxis: 'y' as const,
        tickLine: 'none' as const,
        yAxisProps: {
            width: chart.money ? 58 : 40,
            tickFormatter: (v: number) =>
                chart.money ? compactRupiah(v) : formatNumber(v),
        },
    };

    return (
        <Paper h="100%" p={0}>
            <div className="flex items-center justify-between gap-2 border-b border-(--color-line) px-4 py-2.5">
                <Heading>{chart.title}</Heading>
                {chart.url && (
                    <Link
                        href={chart.url}
                        className="text-xs text-(--color-steel) no-underline hover:text-(--color-ink)"
                    >
                        Lihat laporan
                    </Link>
                )}
            </div>
            <div className="px-3 py-3">
                {!hasValue ? (
                    <div className="flex h-[240px] items-center justify-center">
                        <EmptyState
                            size="sm"
                            title="Belum ada data"
                            description="Grafik muncul setelah ada transaksi."
                        />
                    </div>
                ) : chart.type === 'funnel' ? (
                    // Tahap berurutan ditampilkan sebagai batang mendatar: label tahap terbaca dan nilainya sebanding.
                    <BarChart
                        {...common}
                        orientation="vertical"
                        gridAxis="x"
                        withLegend={false}
                        xAxisProps={{
                            tickFormatter: (v: number) =>
                                chart.money
                                    ? compactRupiah(v)
                                    : formatNumber(v),
                        }}
                        yAxisProps={{ width: 96 }}
                    />
                ) : chart.type === 'line' ? (
                    <LineChart {...common} curveType="monotone" />
                ) : (
                    <BarChart
                        {...common}
                        type={chart.type === 'stacked' ? 'stacked' : 'default'}
                    />
                )}
                {chart.note && (
                    <Text size="xs" c="dimmed" mt={6}>
                        {chart.note}
                    </Text>
                )}
            </div>
        </Paper>
    );
}

export function TableCard({ table }: { table: DashTable }) {
    return (
        <Paper h="100%" p={0}>
            <div className="flex items-center justify-between gap-2 border-b border-(--color-line) px-4 py-2.5">
                <Heading>{table.title}</Heading>
                {table.url && (
                    <Link
                        href={table.url}
                        className="text-xs text-(--color-steel) no-underline hover:text-(--color-ink)"
                    >
                        Lihat semua
                    </Link>
                )}
            </div>
            {table.rows.length === 0 ? (
                <EmptyState size="sm" title="Belum ada data" />
            ) : (
                <Table.ScrollContainer minWidth={320}>
                    <Table verticalSpacing={7} horizontalSpacing="md">
                        <Table.Thead>
                            <Table.Tr>
                                {table.columns.map((c) => (
                                    <Table.Th
                                        key={c.key}
                                        ta={
                                            c.align === 'right'
                                                ? 'right'
                                                : undefined
                                        }
                                    >
                                        {c.label}
                                    </Table.Th>
                                ))}
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {table.rows.map((row, i) => (
                                <Table.Tr key={i}>
                                    {table.columns.map((c, ci) => {
                                        const raw = row[c.key];
                                        const text =
                                            raw === null || raw === undefined
                                                ? '–'
                                                : c.money
                                                  ? formatRupiah(raw)
                                                  : String(raw);

                                        return (
                                            <Table.Td
                                                key={c.key}
                                                ta={
                                                    c.align === 'right'
                                                        ? 'right'
                                                        : undefined
                                                }
                                                className={
                                                    c.money ? 'tnum' : undefined
                                                }
                                            >
                                                {ci === 0 && row.url ? (
                                                    <Link
                                                        href={row.url}
                                                        className="font-medium text-(--color-signal-dark) no-underline hover:underline"
                                                    >
                                                        {text}
                                                    </Link>
                                                ) : (
                                                    text
                                                )}
                                            </Table.Td>
                                        );
                                    })}
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Table.ScrollContainer>
            )}
        </Paper>
    );
}
