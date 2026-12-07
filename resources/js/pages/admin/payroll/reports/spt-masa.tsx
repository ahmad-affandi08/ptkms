import { Head, Link, router } from '@inertiajs/react';
import { Alert, SegmentedControl, Select, Table, Text } from '@mantine/core';
import {
    ActionButton,
    Money,
    PageHeader,
    ReportHeader,
    Section,
} from '@/admin/components';

type Row = {
    id: number;
    employee_no: string | null;
    name: string;
    tax_id: string | null;
    tax_status: string;
    gross: number;
    method: 'ter' | 'final';
    ter_rate: number | null;
    tax: number;
};

type Props = {
    year: number;
    month: number;
    years: number[];
    months: Record<string, string>;
    sensitive: boolean;
    run: { status: string; url: string } | null;
    rows: Row[];
    summary: { recipients: number; gross: number; tax: number };
    deadlines: { pay: string; file: string };
    urls: { index: string; csv: string; pph21: string; bpjs: string };
};

export default function SptMasaReport({
    year,
    month,
    years,
    months,
    sensitive,
    run,
    rows,
    summary,
    deadlines,
    urls,
}: Props) {
    const go = (next: { year?: string; month?: string }) =>
        router.get(
            urls.index,
            { year: next.year ?? year, month: next.month ?? month },
            { preserveState: true, replace: true },
        );
    const label = `${months[String(month)] ?? month} ${year}`;

    return (
        <>
            <Head title="Rekap SPT Masa PPh 21" />
            <PageHeader
                printable
                title="Laporan PPh 21 dan BPJS"
                description="Rekap bulanan untuk mengisi SPT Masa PPh 21/26 di Coretax; bukan berkas unggah resmi."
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
                    value="spt"
                    onChange={(v) =>
                        router.get(v === 'pph21' ? urls.pph21 : urls.bpjs)
                    }
                    data={[
                        { value: 'pph21', label: 'PPh 21' },
                        { value: 'spt', label: 'SPT Masa' },
                        { value: 'bpjs', label: 'BPJS' },
                    ]}
                />
                <Select
                    aria-label="Bulan"
                    data={Object.entries(months).map(([value, l]) => ({
                        value,
                        label: l,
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
            {!run && (
                <Alert color="orange" mb="md">
                    Belum ada periode gaji yang disetujui untuk {label}. Rekap
                    SPT Masa hanya memuat periode yang sudah disetujui atau
                    dibayar.
                </Alert>
            )}
            {!sensitive && rows.length > 0 && (
                <Alert color="gray" mb="md" className="print:hidden">
                    NIK/NPWP disembunyikan karena Anda tidak berizin data
                    sensitif karyawan.
                </Alert>
            )}
            <ReportHeader title="Rekap SPT Masa PPh 21" label={label} />
            <Section flush>
                <Table.ScrollContainer minWidth={820}>
                    <Table fz="sm" horizontalSpacing="md">
                        <Table.Thead bg="gray.0">
                            <Table.Tr>
                                <Table.Th>Karyawan</Table.Th>
                                <Table.Th>NPWP/NIK</Table.Th>
                                <Table.Th>Status PTKP</Table.Th>
                                <Table.Th ta="right">
                                    Penghasilan bruto
                                </Table.Th>
                                <Table.Th>Metode</Table.Th>
                                <Table.Th ta="right">PPh 21 dipotong</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {rows.length === 0 && (
                                <Table.Tr>
                                    <Table.Td colSpan={6}>
                                        <Text size="sm" c="dimmed" p="sm">
                                            Tidak ada data untuk {label}.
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
                                    <Table.Td>
                                        {sensitive
                                            ? r.tax_id || 'Belum diisi'
                                            : 'Disembunyikan'}
                                    </Table.Td>
                                    <Table.Td>{r.tax_status}</Table.Td>
                                    <Table.Td ta="right">
                                        <Money value={r.gross} />
                                    </Table.Td>
                                    <Table.Td>
                                        {r.method === 'final'
                                            ? 'Tarif Pasal 17 (masa pajak terakhir)'
                                            : `TER${r.ter_rate !== null ? ` ${r.ter_rate}%` : ''}`}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        <Money value={r.tax} />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        {rows.length > 0 && (
                            <Table.Tfoot>
                                <Table.Tr>
                                    <Table.Th colSpan={3}>
                                        Total {summary.recipients} penerima
                                    </Table.Th>
                                    <Table.Th ta="right">
                                        <Money value={summary.gross} />
                                    </Table.Th>
                                    <Table.Th />
                                    <Table.Th ta="right">
                                        <Money value={summary.tax} />
                                    </Table.Th>
                                </Table.Tr>
                            </Table.Tfoot>
                        )}
                    </Table>
                </Table.ScrollContainer>
            </Section>
            {run && (
                <Section title="Tenggat">
                    <Text size="sm">
                        Umumnya PPh 21 disetor paling lambat {deadlines.pay} dan
                        SPT Masa dilaporkan paling lambat {deadlines.file}{' '}
                        (tanggal 15 dan 20 bulan berikutnya).
                    </Text>
                    <Text size="xs" c="dimmed" mt={4}>
                        Tenggat tanggal 15 mengikuti PMK 81/2024 menurut
                        pemberitaan; sebelumnya tanggal 10. Teks resmi belum
                        kami periksa, dan tanggal bisa bergeser pada hari libur
                        atau relaksasi DJP. Pastikan ke konsultan pajak.{' '}
                        <Link href={run.url}>Buka periode gaji</Link>
                    </Text>
                </Section>
            )}
            <Text size="xs" c="dimmed">
                Hanya periode yang sudah disetujui atau dibayar. Urutan kolom
                CSV mengikuti daftar pemotongan bulanan pegawai tetap (Formulir
                1721-I, PER-2/PJ/2024); templat impor Coretax belum
                terverifikasi, jadi kolom sesudah &quot;PPh 21 dipotong&quot;
                adalah informasi dari sistem. Pada masa pajak terakhir, bruto
                dan PPh adalah angka bulan itu saja; bukti potong tahunan ada di
                Laporan PPh 21.
            </Text>
        </>
    );
}
