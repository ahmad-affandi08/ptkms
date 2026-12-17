import { Head, Link, router } from '@inertiajs/react';
import { Alert, SimpleGrid, Table, Text } from '@mantine/core';
import {
    DateText,
    ExportButtons,
    Money,
    PageHeader,
    ReportHeader,
    Section,
} from '@/admin/components';

type Row = {
    date: string;
    number: string;
    tax_invoice_no: string | null;
    party: string;
    npwp: string | null;
    base: number;
    vat: number;
    url: string;
    note: string | null;
};

type Props = {
    month: string;
    output: Row[];
    input: Row[];
    totals: {
        output_base: number;
        output_vat: number;
        input_base: number;
        input_vat: number;
        payable: number;
    };
    ledger: {
        output: number;
        input: number;
        output_diff: number;
        input_diff: number;
    };
    missing_tax_invoice: number;
    urls: { index: string; export: string };
};

function RowsTable({
    rows,
    partyLabel,
    base,
    vat,
}: {
    rows: Row[];
    partyLabel: string;
    base: number;
    vat: number;
}) {
    return (
        <Table verticalSpacing="xs" horizontalSpacing="md" striped>
            <Table.Thead>
                <Table.Tr>
                    <Table.Th>Tanggal</Table.Th>
                    <Table.Th>Dokumen</Table.Th>
                    <Table.Th>Faktur pajak</Table.Th>
                    <Table.Th>{partyLabel}</Table.Th>
                    <Table.Th ta="right">DPP</Table.Th>
                    <Table.Th ta="right">PPN</Table.Th>
                </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
                {rows.length === 0 && (
                    <Table.Tr>
                        <Table.Td colSpan={6}>
                            <Text size="sm" c="dimmed">
                                Tidak ada transaksi ber-PPN pada masa ini.
                            </Text>
                        </Table.Td>
                    </Table.Tr>
                )}
                {rows.map((r) => (
                    <Table.Tr key={`${r.number}-${r.note}`}>
                        <Table.Td>
                            <DateText value={r.date} />
                        </Table.Td>
                        <Table.Td>
                            <Link href={r.url}>{r.number}</Link>
                            {r.note && (
                                <Text span size="xs" c="dimmed" ml={6}>
                                    {r.note}
                                </Text>
                            )}
                        </Table.Td>
                        <Table.Td>
                            {r.tax_invoice_no ?? (
                                <Text span c="orange" size="sm">
                                    belum diisi
                                </Text>
                            )}
                        </Table.Td>
                        <Table.Td>
                            {r.party}
                            {r.npwp && (
                                <Text size="xs" c="dimmed">
                                    NPWP {r.npwp}
                                </Text>
                            )}
                        </Table.Td>
                        <Table.Td ta="right" className="tnum">
                            <Money value={r.base} />
                        </Table.Td>
                        <Table.Td ta="right" className="tnum">
                            <Money value={r.vat} />
                        </Table.Td>
                    </Table.Tr>
                ))}
            </Table.Tbody>
            <Table.Tfoot>
                <Table.Tr fw={700}>
                    <Table.Td colSpan={4}>Total</Table.Td>
                    <Table.Td ta="right" className="tnum">
                        <Money value={base} />
                    </Table.Td>
                    <Table.Td ta="right" className="tnum">
                        <Money value={vat} />
                    </Table.Td>
                </Table.Tr>
            </Table.Tfoot>
        </Table>
    );
}

export default function VatIndex({
    month,
    output,
    input,
    totals,
    ledger,
    missing_tax_invoice,
    urls,
}: Props) {
    const balanced =
        Math.abs(ledger.output_diff) < 0.005 &&
        Math.abs(ledger.input_diff) < 0.005;

    return (
        <>
            <Head title="Rekap PPN" />
            <PageHeader
                printable
                title="Rekap PPN"
                description="Bahan SPT Masa PPN: PPN keluaran dari faktur penjualan terbit dan PPN masukan dari tagihan pemasok yang sudah dibukukan, dikurangi retur pada masanya, dalam rupiah. Dokumen yang dibatalkan tetap tampil pada masa terbitnya dan pembatalannya tampil sebagai baris negatif pada masa jurnal pembaliknya (tanggal dibatalkan). Pelaporan resmi tetap lewat e-Faktur/Coretax."
                actions={<ExportButtons url={urls.export} />}
            />
            <div className="mb-3 flex items-end gap-3 print:hidden">
                <label className="text-sm">
                    <span className="mb-1 block font-semibold">Masa pajak</span>
                    <input
                        type="month"
                        value={month}
                        onChange={(e) =>
                            e.target.value &&
                            router.get(
                                urls.index,
                                { month: e.target.value },
                                { preserveState: true },
                            )
                        }
                        className="rounded border border-stone-300 px-2 py-1.5"
                    />
                </label>
            </div>
            <ReportHeader
                title="Rekap PPN"
                label={`Masa pajak ${month.split('-').reverse().join('/')}`}
            />
            <Section title="Ringkasan">
                <SimpleGrid cols={{ base: 1, sm: 3 }}>
                    {[
                        ['PPN keluaran', totals.output_vat],
                        ['PPN masukan', totals.input_vat],
                        [
                            totals.payable >= 0
                                ? 'PPN kurang bayar'
                                : 'PPN lebih bayar',
                            Math.abs(totals.payable),
                        ],
                    ].map(([label, value]) => (
                        <div key={label as string}>
                            <Text size="xs" c="dimmed" tt="uppercase" fw={600}>
                                {label}
                            </Text>
                            <Text size="lg" fw={700} className="tnum">
                                <Money value={value as number} />
                            </Text>
                        </div>
                    ))}
                </SimpleGrid>
            </Section>
            {missing_tax_invoice > 0 && (
                <Alert color="orange" mb="md">
                    {missing_tax_invoice} dokumen belum memiliki nomor faktur
                    pajak. Lengkapi sebelum melaporkan.
                </Alert>
            )}
            <Alert color={balanced ? 'green' : 'orange'} mb="md">
                {balanced
                    ? 'Rekap ini sama dengan mutasi akun PPN di buku besar.'
                    : `Rekap berbeda dari buku besar: keluaran selisih ${ledger.output_diff.toLocaleString('id-ID')}, masukan selisih ${ledger.input_diff.toLocaleString('id-ID')}. Periksa jurnal manual atau dokumen yang tanggalnya berbeda.`}
            </Alert>
            <Section title="PPN keluaran (faktur penjualan)" flush>
                <RowsTable
                    rows={output}
                    partyLabel="Pelanggan"
                    base={totals.output_base}
                    vat={totals.output_vat}
                />
            </Section>
            <Section title="PPN masukan (tagihan pemasok)" flush>
                <RowsTable
                    rows={input}
                    partyLabel="Pemasok"
                    base={totals.input_base}
                    vat={totals.input_vat}
                />
            </Section>
        </>
    );
}
