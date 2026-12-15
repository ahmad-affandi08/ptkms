import { Head, Link, router } from '@inertiajs/react';
import { Button, NativeSelect, Table, Text } from '@mantine/core';
import { ExportButtons, PageHeader, Section } from '@/admin/components';

type Row = {
    name: string;
    open: number;
    progress: number;
    done: number;
    total: number;
    avg_days: number | null;
};

export default function ServiceRecap({
    month,
    months,
    rows,
    totals,
    urls,
}: {
    month: string;
    months: Record<string, string>;
    rows: Row[];
    totals: Omit<Row, 'name'>;
    urls: { index: string; export: string; reports: string };
}) {
    const avg = (v: number | null) => (v === null ? '–' : v.toFixed(1));

    return (
        <>
            <Head title="Rekap Servis" />
            <PageHeader
                title="Rekap Laporan Servis"
                description="Jumlah laporan per teknisi menurut tanggal dispatch, beserta rata-rata hari sampai selesai."
                breadcrumbs={[
                    { label: 'Servis' },
                    { label: 'Laporan Servis', url: urls.reports },
                    { label: 'Rekap' },
                ]}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button
                            component={Link}
                            href={urls.reports}
                            variant="default"
                        >
                            Kembali
                        </Button>
                        <ExportButtons url={urls.export} />
                    </div>
                }
            />
            <div className="mb-3 max-w-xs">
                <NativeSelect
                    label="Bulan"
                    data={Object.entries(months).map(([value, label]) => ({
                        value,
                        label,
                    }))}
                    value={month}
                    onChange={(e) =>
                        router.get(
                            urls.index,
                            { month: e.currentTarget.value },
                            { preserveState: true },
                        )
                    }
                />
            </div>
            <Section flush>
                <Table.ScrollContainer minWidth={560}>
                    <Table verticalSpacing="xs">
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Teknisi</Table.Th>
                                <Table.Th ta="right">Baru</Table.Th>
                                <Table.Th ta="right">Dikerjakan</Table.Th>
                                <Table.Th ta="right">Selesai</Table.Th>
                                <Table.Th ta="right">Total</Table.Th>
                                <Table.Th ta="right">
                                    Rata-rata selesai (hari)
                                </Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {rows.length === 0 && (
                                <Table.Tr>
                                    <Table.Td colSpan={6}>
                                        <Text c="dimmed" ta="center" size="sm">
                                            Tidak ada laporan servis pada bulan
                                            ini.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            )}
                            {rows.map((r) => (
                                <Table.Tr key={r.name}>
                                    <Table.Td>{r.name}</Table.Td>
                                    <Table.Td ta="right">{r.open}</Table.Td>
                                    <Table.Td ta="right">{r.progress}</Table.Td>
                                    <Table.Td ta="right">{r.done}</Table.Td>
                                    <Table.Td ta="right">{r.total}</Table.Td>
                                    <Table.Td ta="right">
                                        {avg(r.avg_days)}
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        {rows.length > 0 && (
                            <Table.Tfoot>
                                <Table.Tr fw={700}>
                                    <Table.Td>Total</Table.Td>
                                    <Table.Td ta="right">
                                        {totals.open}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {totals.progress}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {totals.done}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {totals.total}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {avg(totals.avg_days)}
                                    </Table.Td>
                                </Table.Tr>
                            </Table.Tfoot>
                        )}
                    </Table>
                </Table.ScrollContainer>
            </Section>
        </>
    );
}
