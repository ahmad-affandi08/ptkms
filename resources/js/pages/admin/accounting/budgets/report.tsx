import { Head, router } from '@inertiajs/react';
import { Alert, Button, Select, Table, Text } from '@mantine/core';
import { useState } from 'react';
import {
    ExportButtons,
    Money,
    PageHeader,
    ReportHeader,
    Section,
} from '@/admin/components';

type Row = {
    account_id: number;
    code: string;
    name: string;
    budget: number;
    actual: number;
    variance: number;
    used_pct: number | null;
};

type Group = {
    type: string;
    label: string;
    rows: Row[];
    budget: number;
    actual: number;
    variance: number;
};

export default function BudgetReport({
    years,
    year,
    from,
    to,
    months,
    report,
    urls,
}: {
    years: Record<string, string>;
    year: string | null;
    from: number;
    to: number;
    months: string[];
    report: {
        groups: Group[];
        net: { budget: number; actual: number; variance: number };
    } | null;
    urls: { index: string; export: string; budgets: string };
}) {
    const [state, setState] = useState({
        year: year ?? '',
        from: String(from),
        to: String(to),
    });
    const monthOptions = months.map((m, i) => ({
        value: String(i + 1),
        label: m,
    }));
    const query = { year: state.year, from: state.from, to: state.to };
    const tone = (v: number) => (v < 0 ? 'red' : v > 0 ? 'green' : undefined);

    return (
        <>
            <Head title="Realisasi Anggaran" />
            <PageHeader
                printable
                title="Realisasi Anggaran"
                description="Anggaran per akun dibandingkan dengan buku besar pada rentang bulan. Selisih positif berarti menguntungkan: pendapatan di atas anggaran atau biaya di bawah anggaran."
                actions={
                    year && (
                        <ExportButtons
                            url={`${urls.export}?${new URLSearchParams(query).toString()}`}
                        />
                    )
                }
            />
            <div className="mb-3 flex flex-wrap items-end gap-3 print:hidden">
                <Select
                    label="Tahun"
                    data={Object.entries(years).map(([value, label]) => ({
                        value,
                        label: `${value} · ${label}`,
                    }))}
                    value={state.year || null}
                    onChange={(v) => setState({ ...state, year: v ?? '' })}
                    allowDeselect={false}
                    w={200}
                />
                <Select
                    label="Dari bulan"
                    data={monthOptions}
                    value={state.from}
                    onChange={(v) => setState({ ...state, from: v ?? '1' })}
                    allowDeselect={false}
                    w={110}
                />
                <Select
                    label="Sampai bulan"
                    data={monthOptions}
                    value={state.to}
                    onChange={(v) => setState({ ...state, to: v ?? '12' })}
                    allowDeselect={false}
                    w={110}
                />
                <Button
                    onClick={() =>
                        router.get(urls.index, query, { preserveState: true })
                    }
                >
                    Terapkan
                </Button>
            </div>
            <ReportHeader
                title="Realisasi Anggaran"
                label={`Tahun ${year ?? '-'} · ${months[from - 1]} s.d. ${months[to - 1]}`}
            />
            {!report && (
                <Alert color="blue">
                    Belum ada anggaran. Buat dulu di menu Anggaran.
                </Alert>
            )}
            {report &&
                report.groups.map((g) => (
                    <Section key={g.type} title={g.label} flush>
                        <Table
                            verticalSpacing="xs"
                            horizontalSpacing="md"
                            striped
                        >
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>Akun</Table.Th>
                                    <Table.Th ta="right">Anggaran</Table.Th>
                                    <Table.Th ta="right">Realisasi</Table.Th>
                                    <Table.Th ta="right">Selisih</Table.Th>
                                    <Table.Th ta="right">% terpakai</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {g.rows.length === 0 && (
                                    <Table.Tr>
                                        <Table.Td colSpan={5}>
                                            <Text size="sm" c="dimmed">
                                                Tidak ada anggaran atau
                                                transaksi.
                                            </Text>
                                        </Table.Td>
                                    </Table.Tr>
                                )}
                                {g.rows.map((r) => (
                                    <Table.Tr key={r.account_id}>
                                        <Table.Td>
                                            {r.code} · {r.name}
                                        </Table.Td>
                                        <Table.Td ta="right" className="tnum">
                                            <Money value={r.budget} />
                                        </Table.Td>
                                        <Table.Td ta="right" className="tnum">
                                            <Money value={r.actual} />
                                        </Table.Td>
                                        <Table.Td
                                            ta="right"
                                            className="tnum"
                                            c={tone(r.variance)}
                                        >
                                            <Money value={r.variance} />
                                        </Table.Td>
                                        <Table.Td ta="right" className="tnum">
                                            {r.used_pct === null
                                                ? 'tanpa anggaran'
                                                : `${r.used_pct.toLocaleString('id-ID')}%`}
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                            <Table.Tfoot>
                                <Table.Tr fw={700}>
                                    <Table.Td>Total {g.label}</Table.Td>
                                    <Table.Td ta="right" className="tnum">
                                        <Money value={g.budget} />
                                    </Table.Td>
                                    <Table.Td ta="right" className="tnum">
                                        <Money value={g.actual} />
                                    </Table.Td>
                                    <Table.Td
                                        ta="right"
                                        className="tnum"
                                        c={tone(g.variance)}
                                    >
                                        <Money value={g.variance} />
                                    </Table.Td>
                                    <Table.Td />
                                </Table.Tr>
                            </Table.Tfoot>
                        </Table>
                    </Section>
                ))}
            {report && (
                <Section title="Laba (rugi) bersih">
                    <Text className="tnum">
                        Anggaran <Money value={report.net.budget} /> · Realisasi{' '}
                        <Money value={report.net.actual} /> · Selisih{' '}
                        <Text span c={tone(report.net.variance)} fw={700}>
                            <Money value={report.net.variance} />
                        </Text>
                    </Text>
                </Section>
            )}
        </>
    );
}
