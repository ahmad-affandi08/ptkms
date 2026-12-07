import { Head, router } from '@inertiajs/react';
import { Badge, SegmentedControl, Select, Table, Text } from '@mantine/core';
import { ActionButton, Money, PageHeader, Section } from '@/admin/components';
import { ReportHeader } from '@/admin/components';

type Row = {
    id: number;
    name: string;
    employee_no: string | null;
    months: number;
    gross: number;
    tax: number;
    method: 'ter' | 'final' | null;
    is_final: boolean;
    a1: string;
};

type Props = {
    year: number;
    years: number[];
    rows: Row[];
    totals: { gross: number; tax: number };
    urls: { index: string; csv: string; bpjs: string; sptMasa: string };
};

const METHOD = { ter: 'TER', final: 'Tarif Pasal 17' };

export default function Pph21Report({
    year,
    years,
    rows,
    totals,
    urls,
}: Props) {
    return (
        <>
            <Head title="Laporan PPh 21" />
            <PageHeader
                printable
                title="Laporan PPh 21 dan BPJS"
                description="Data untuk mengisi bukti potong 1721-A1 dan e-Bupot; bukan berkas unggah resmi."
                breadcrumbs={[{ label: 'Penggajian' }, { label: 'Laporan' }]}
                actions={
                    <ActionButton
                        label="Unduh CSV"
                        url={urls.csv}
                        method="get"
                        newTab
                        icon="download"
                    />
                }
            />
            <div className="mb-3 flex flex-wrap gap-2 print:hidden">
                <SegmentedControl
                    value="pph21"
                    onChange={(v) =>
                        router.get(v === 'bpjs' ? urls.bpjs : urls.sptMasa)
                    }
                    data={[
                        { value: 'pph21', label: 'PPh 21' },
                        { value: 'spt', label: 'SPT Masa' },
                        { value: 'bpjs', label: 'BPJS' },
                    ]}
                />
                <Select
                    aria-label="Tahun"
                    data={years.map(String)}
                    value={String(year)}
                    allowDeselect={false}
                    onChange={(v) =>
                        v &&
                        router.get(
                            urls.index,
                            { year: v },
                            { preserveState: true, replace: true },
                        )
                    }
                    w={{ base: '100%', sm: 140 }}
                />
            </div>
            <ReportHeader title="Laporan PPh 21" label={`Tahun ${year}`} />
            <Section flush>
                <Table.ScrollContainer minWidth={720}>
                    <Table fz="sm" horizontalSpacing="md">
                        <Table.Thead bg="gray.0">
                            <Table.Tr>
                                <Table.Th>Karyawan</Table.Th>
                                <Table.Th ta="right">Bulan terpotong</Table.Th>
                                <Table.Th ta="right">
                                    Penghasilan bruto setahun
                                </Table.Th>
                                <Table.Th ta="right">
                                    PPh 21 dipotong setahun
                                </Table.Th>
                                <Table.Th>Metode terakhir</Table.Th>
                                <Table.Th>Status</Table.Th>
                                <Table.Th className="print:hidden">
                                    Bukti potong
                                </Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {rows.length === 0 && (
                                <Table.Tr>
                                    <Table.Td colSpan={7}>
                                        <Text size="sm" c="dimmed" p="sm">
                                            Belum ada periode gaji yang
                                            disetujui pada {year}.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            )}
                            {rows.map((r) => (
                                <Table.Tr key={r.id}>
                                    <Table.Td>
                                        <strong>{r.name}</strong>
                                        <br />
                                        <span className="text-stone-500">
                                            {r.employee_no}
                                        </span>
                                    </Table.Td>
                                    <Table.Td ta="right">{r.months}</Table.Td>
                                    <Table.Td ta="right">
                                        <Money value={r.gross} />
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        <Money value={r.tax} />
                                    </Table.Td>
                                    <Table.Td>
                                        {r.method
                                            ? METHOD[r.method]
                                            : 'Saldo awal'}
                                    </Table.Td>
                                    <Table.Td>
                                        <Badge
                                            color={
                                                r.is_final ? 'green' : 'gray'
                                            }
                                        >
                                            {r.is_final
                                                ? 'Sudah final'
                                                : 'Belum final'}
                                        </Badge>
                                    </Table.Td>
                                    <Table.Td className="print:hidden">
                                        <ActionButton
                                            label="Ringkasan A1 (PDF)"
                                            url={r.a1}
                                            method="get"
                                            newTab
                                            icon="file-text"
                                            iconOnly
                                        />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        {rows.length > 0 && (
                            <Table.Tfoot>
                                <Table.Tr>
                                    <Table.Th colSpan={2}>Total</Table.Th>
                                    <Table.Th ta="right">
                                        <Money value={totals.gross} />
                                    </Table.Th>
                                    <Table.Th ta="right">
                                        <Money value={totals.tax} />
                                    </Table.Th>
                                    <Table.Th colSpan={3} />
                                </Table.Tr>
                            </Table.Tfoot>
                        )}
                    </Table>
                </Table.ScrollContainer>
            </Section>
            <Text size="xs" c="dimmed">
                Angka dari slip periode yang sudah disetujui atau dibayar,
                ditambah saldo awal tahun ini. Status final berarti masa pajak
                terakhir (Desember atau bulan berhenti) sudah dihitung; sebelum
                itu, CSV memuat perkiraan setahun. NIK dan NPWP di CSV dan di
                ringkasan A1 hanya terlihat bagi yang berizin data sensitif
                karyawan. Ringkasan A1 adalah ringkasan dari sistem, bukan bukti
                potong resmi; bukti potong resmi diterbitkan lewat Coretax.
            </Text>
        </>
    );
}
