import { Head, Link, router } from '@inertiajs/react';
import { Alert, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';

type Row = {
    kind: 'receivable' | 'payable';
    number: string;
    party: string;
    currency: string;
    open: number;
    doc_rate: number;
    closing_rate: number;
    adjustment: number;
};
type Preview = { rows: Row[]; receivable: number; payable: number };
type History = {
    id: number;
    as_of: string;
    receivable: number;
    payable: number;
    journal_url: string | null;
    undo_url: string | null;
};

export default function FxRevaluation({
    as_of,
    preview,
    error,
    history,
    can_manage,
    urls,
}: {
    as_of: string;
    preview: Preview | null;
    error: string | null;
    history: History[];
    can_manage: boolean;
    urls: { index: string; run: string; currencies: string };
}) {
    // Piutang naik = laba kurs; utang naik = rugi kurs.
    const net = preview ? preview.receivable - preview.payable : 0;

    return (
        <>
            <Head title="Revaluasi Kurs" />
            <PageHeader
                title="Revaluasi Kurs"
                description="Menilai ulang piutang dan utang valuta asing yang masih terbuka pada kurs penutupan. Jurnalnya otomatis dibalik sehari sesudahnya; selisih nyata dicatat saat pelunasan."
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Mata Uang & Kurs', url: urls.currencies },
                    { label: 'Revaluasi' },
                ]}
                actions={
                    can_manage && (
                        <ActionButton
                            label={`Jurnalkan revaluasi`}
                            url={urls.run}
                            icon="check"
                            color="blue"
                            variant="filled"
                            disabled={!preview || preview.rows.length === 0}
                            data={{ as_of }}
                            confirm={`Jurnalkan revaluasi per ${as_of}? Selisih bersih ${net.toLocaleString('id-ID')} rupiah.`}
                        />
                    )
                }
            />
            <div className="mb-3 flex items-end gap-3">
                <label className="text-sm">
                    <span className="mb-1 block font-semibold">
                        Kurs penutupan per
                    </span>
                    <input
                        type="date"
                        value={as_of}
                        onChange={(e) =>
                            e.target.value &&
                            router.get(
                                urls.index,
                                { as_of: e.target.value },
                                { preserveState: true },
                            )
                        }
                        className="rounded border border-stone-300 px-2 py-1.5"
                    />
                </label>
            </div>
            {error && (
                <Alert color="orange" mb="md">
                    {error}
                </Alert>
            )}
            {preview && (
                <Section title={`Pratinjau per ${as_of}`} flush>
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Dokumen</Table.Th>
                                <Table.Th ta="right">Sisa</Table.Th>
                                <Table.Th ta="right">Kurs dokumen</Table.Th>
                                <Table.Th ta="right">Kurs penutupan</Table.Th>
                                <Table.Th ta="right">Penyesuaian (Rp)</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {preview.rows.length === 0 && (
                                <Table.Tr>
                                    <Table.Td colSpan={5}>
                                        <Text size="sm" c="dimmed">
                                            Tidak ada piutang atau utang valuta
                                            asing yang terbuka pada tanggal ini.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            )}
                            {preview.rows.map((r) => (
                                <Table.Tr key={`${r.kind}-${r.number}`}>
                                    <Table.Td>
                                        {r.number} · {r.party}
                                        <Text size="xs" c="dimmed">
                                            {r.kind === 'receivable'
                                                ? 'Piutang'
                                                : 'Utang'}
                                        </Text>
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        <Money
                                            value={r.open}
                                            currency={r.currency}
                                        />
                                    </Table.Td>
                                    <Table.Td ta="right" className="tnum">
                                        {r.doc_rate.toLocaleString('id-ID')}
                                    </Table.Td>
                                    <Table.Td ta="right" className="tnum">
                                        {r.closing_rate.toLocaleString('id-ID')}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        <Money
                                            value={r.adjustment}
                                            decimals
                                            colorize
                                        />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        {preview.rows.length > 0 && (
                            <Table.Tfoot>
                                <Table.Tr>
                                    <Table.Td colSpan={4}>
                                        Selisih bersih (laba +, rugi −)
                                    </Table.Td>
                                    <Table.Td ta="right" fw={700}>
                                        <Money value={net} decimals colorize />
                                    </Table.Td>
                                </Table.Tr>
                            </Table.Tfoot>
                        )}
                    </Table>
                </Section>
            )}
            <Section title="Revaluasi yang sudah dijalankan" flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Per tanggal</Table.Th>
                            <Table.Th ta="right">Piutang (Rp)</Table.Th>
                            <Table.Th ta="right">Utang (Rp)</Table.Th>
                            <Table.Th>Jurnal</Table.Th>
                            <Table.Th />
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {history.length === 0 && (
                            <Table.Tr>
                                <Table.Td colSpan={5}>
                                    <Text size="sm" c="dimmed">
                                        Belum ada revaluasi.
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        )}
                        {history.map((h) => (
                            <Table.Tr key={h.id}>
                                <Table.Td>
                                    <DateText value={h.as_of} />
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money
                                        value={h.receivable}
                                        decimals
                                        colorize
                                    />
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money
                                        value={h.payable}
                                        decimals
                                        colorize
                                    />
                                </Table.Td>
                                <Table.Td>
                                    {h.journal_url && (
                                        <Link href={h.journal_url}>
                                            Lihat jurnal
                                        </Link>
                                    )}
                                </Table.Td>
                                <Table.Td ta="right">
                                    {can_manage && h.undo_url && (
                                        <ActionButton
                                            label="Batalkan"
                                            url={h.undo_url}
                                            color="red"
                                            size="xs"
                                            variant="subtle"
                                            confirm="Batalkan revaluasi terakhir ini? Kedua jurnalnya dibalik."
                                        />
                                    )}
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
        </>
    );
}
