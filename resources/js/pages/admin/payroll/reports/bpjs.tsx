import { Head, Link, router } from '@inertiajs/react';
import { Alert, SegmentedControl, Select, Table, Text } from '@mantine/core';
import { ActionButton, Money, PageHeader, Section } from '@/admin/components';
import { ReportHeader } from '@/admin/components';

type Row = {
    id: number;
    employee_no: string | null;
    name: string;
    total: number;
} & Record<string, string | number | null>;

type Props = {
    year: number;
    month: number;
    years: number[];
    months: Record<string, string>;
    columns: Record<string, string>;
    run: { status: string; url: string } | null;
    rows: Row[];
    totals: Record<string, number>;
    urls: { index: string; csv: string; pph21: string; sptMasa: string };
};

export default function BpjsReport({
    year,
    month,
    years,
    months,
    columns,
    run,
    rows,
    totals,
    urls,
}: Props) {
    const go = (next: { year?: string; month?: string }) =>
        router.get(
            urls.index,
            { year: next.year ?? year, month: next.month ?? month },
            { preserveState: true, replace: true },
        );

    return (
        <>
            <Head title="Laporan BPJS" />
            <PageHeader
                printable
                title="Laporan PPh 21 dan BPJS"
                description="Rekap iuran per karyawan untuk disetor ke BPJS Kesehatan dan BPJS Ketenagakerjaan."
                breadcrumbs={[{ label: 'Penggajian' }, { label: 'Laporan' }]}
                actions={
                    rows.length > 0 && (
                        <ActionButton
                            label="Unduh CSV"
                            url={urls.csv}
                            method="get"
                            newTab
                            icon="download"
                        />
                    )
                }
            />
            <div className="mb-3 flex flex-wrap gap-2 print:hidden">
                <SegmentedControl
                    value="bpjs"
                    onChange={(v) =>
                        router.get(v === 'pph21' ? urls.pph21 : urls.sptMasa)
                    }
                    data={[
                        { value: 'pph21', label: 'PPh 21' },
                        { value: 'spt', label: 'SPT Masa' },
                        { value: 'bpjs', label: 'BPJS' },
                    ]}
                />
                <Select
                    aria-label="Bulan"
                    data={Object.entries(months).map(([value, label]) => ({
                        value,
                        label,
                    }))}
                    value={String(month)}
                    allowDeselect={false}
                    onChange={(v) => v && go({ month: v })}
                    w={{ base: '100%', sm: 160 }}
                />
                <Select
                    aria-label="Tahun"
                    data={years.map(String)}
                    value={String(year)}
                    allowDeselect={false}
                    onChange={(v) => v && go({ year: v })}
                    w={{ base: '100%', sm: 120 }}
                />
            </div>
            {run && run.status === 'calculated' && (
                <Alert color="orange" mb="md">
                    Periode ini sudah dihitung tetapi belum disetujui; angka
                    bisa berubah bila dihitung ulang.{' '}
                    <Link href={run.url}>Buka periode</Link>
                </Alert>
            )}
            <ReportHeader
                title="Rekap Iuran BPJS"
                label={`${months[String(month)] ?? month} ${year}`}
            />
            <Section flush>
                <Table.ScrollContainer minWidth={980}>
                    <Table fz="sm" horizontalSpacing="sm">
                        <Table.Thead bg="gray.0">
                            <Table.Tr>
                                <Table.Th>Karyawan</Table.Th>
                                {Object.values(columns).map((label) => (
                                    <Table.Th key={label} ta="right">
                                        {label}
                                    </Table.Th>
                                ))}
                                <Table.Th ta="right">Total disetor</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {rows.length === 0 && (
                                <Table.Tr>
                                    <Table.Td
                                        colSpan={
                                            Object.keys(columns).length + 2
                                        }
                                    >
                                        <Text size="sm" c="dimmed" p="sm">
                                            Periode gaji bulan ini belum
                                            dihitung.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            )}
                            {rows.map((r) => (
                                <Table.Tr key={r.id}>
                                    <Table.Td className="whitespace-nowrap">
                                        <strong>{r.name}</strong>
                                        <br />
                                        <span className="text-stone-500">
                                            {r.employee_no}
                                        </span>
                                    </Table.Td>
                                    {Object.keys(columns).map((key) => (
                                        <Table.Td key={key} ta="right">
                                            <Money value={r[key] as number} />
                                        </Table.Td>
                                    ))}
                                    <Table.Td ta="right" fw={600}>
                                        <Money value={r.total} />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        {rows.length > 0 && (
                            <Table.Tfoot>
                                <Table.Tr>
                                    <Table.Th>Total</Table.Th>
                                    {Object.keys(columns).map((key) => (
                                        <Table.Th key={key} ta="right">
                                            <Money value={totals[key]} />
                                        </Table.Th>
                                    ))}
                                    <Table.Th ta="right">
                                        <Money value={totals.total} />
                                    </Table.Th>
                                </Table.Tr>
                            </Table.Tfoot>
                        )}
                    </Table>
                </Table.ScrollContainer>
            </Section>
            <Text size="xs" c="dimmed">
                Total disetor = bagian perusahaan + bagian pegawai (yang
                dipotong dari gaji). Tarif dan batas upah ada di Aturan
                Penggajian.
            </Text>
        </>
    );
}
