import { Head } from '@inertiajs/react';
import { Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    Money,
    PageHeader,
    Section,
    useCan,
} from '@/admin/components';
import { ReportTable } from '../shared';
import { ReportHeader } from '@/admin/components';

type Props = {
    checks: {
        label: string;
        note: string;
        ledger: number;
        subledger: number;
        difference: number;
    }[];
    pending: Record<string, number>;
    start: string | null;
    locked: string | null;
    urls: { csv: string; backfill: string };
};

export default function Reconciliation({
    checks,
    pending,
    start,
    locked,
    urls,
}: Props) {
    const { can } = useCan();
    const pendingList = Object.entries(pending);

    return (
        <>
            <Head title="Pemeriksaan Buku" />
            <PageHeader
                printable
                title="Pemeriksaan Buku"
                description="Buku besar dibandingkan dengan buku pembantu (faktur, tagihan, stok). Selisih berarti ada yang belum dijurnalkan atau saldo awal belum dimasukkan."
                actions={
                    <>
                        {can('akuntansi.pengaturan') && (
                            <ActionButton
                                label="Jurnalkan dokumen yang belum"
                                url={urls.backfill}
                                icon="player-play"
                                confirm="Dokumen aktif bertanggal pada atau setelah tanggal mulai yang belum punya jurnal akan dijurnalkan. Aman diulang."
                            />
                        )}
                        <ActionButton
                            label="Unduh CSV"
                            url={urls.csv}
                            method="get"
                            newTab
                            icon="download"
                        />
                    </>
                }
            />
            <ReportHeader title="Pemeriksaan Buku" />
            <Section flush>
                <ReportTable>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Pemeriksaan</Table.Th>
                            <Table.Th ta="right">Buku besar</Table.Th>
                            <Table.Th ta="right">Buku pembantu</Table.Th>
                            <Table.Th ta="right">Selisih</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {checks.map((c) => {
                            const ok = Math.abs(c.difference) < 0.5;

                            return (
                                <Table.Tr key={c.label}>
                                    <Table.Td>
                                        <Text fw={600} size="sm">
                                            {c.label}
                                        </Text>
                                        <Text size="xs" c="dimmed">
                                            {c.note}
                                        </Text>
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        <Money value={c.ledger} />
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        <Money value={c.subledger} />
                                    </Table.Td>
                                    <Table.Td
                                        ta="right"
                                        fw={700}
                                        c={ok ? 'green.8' : 'red.7'}
                                    >
                                        {ok ? (
                                            'Cocok'
                                        ) : (
                                            <Money value={c.difference} />
                                        )}
                                    </Table.Td>
                                </Table.Tr>
                            );
                        })}
                    </Table.Tbody>
                </ReportTable>
            </Section>
            <Section title="Dokumen belum berjurnal">
                {pendingList.length === 0 ? (
                    <Text c="green.8" size="sm">
                        Tidak ada.
                    </Text>
                ) : (
                    <Text size="sm">
                        {pendingList.map(([label, n]) => (
                            <span key={label} className="mr-4 inline-block">
                                {label}: {n}
                            </span>
                        ))}
                    </Text>
                )}
                <Text c="dimmed" size="sm" mt="sm">
                    Tanggal mulai pencatatan:{' '}
                    {start ? (
                        <DateText value={start} />
                    ) : (
                        'belum diatur (semua dokumen dijurnalkan)'
                    )}{' '}
                    · Buku ditutup sampai:{' '}
                    {locked ? <DateText value={locked} /> : 'belum ada'}.
                </Text>
            </Section>
        </>
    );
}
