import { Head, Link } from '@inertiajs/react';
import { Anchor, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';

type Props = {
    journal: {
        id: number;
        number: string;
        date: string;
        description: string;
        source: string;
        manual: boolean;
        creator: string | null;
        reversal_of: { number: string; url: string } | null;
        reversals: { number: string; url: string }[];
        lines: {
            id: number;
            account: string;
            debit: number;
            credit: number;
            memo: string | null;
        }[];
    };
    can_reverse: boolean;
    urls: { index: string; reverse: string };
};

export default function JournalShow({ journal, can_reverse, urls }: Props) {
    const debit = journal.lines.reduce((s, l) => s + l.debit, 0);
    const credit = journal.lines.reduce((s, l) => s + l.credit, 0);

    return (
        <>
            <Head title={journal.number} />
            <PageHeader
                title={journal.number}
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Jurnal', url: urls.index },
                    { label: journal.number },
                ]}
                actions={
                    can_reverse && (
                        <ActionButton
                            label="Balik jurnal"
                            url={urls.reverse}
                            icon="arrow-back-up"
                            color="red"
                            confirm="Dibuat jurnal pembalik bertanggal hari ini; jurnal asli tidak diubah."
                            fields={[
                                {
                                    name: 'reason',
                                    label: 'Alasan',
                                    required: true,
                                },
                            ]}
                        />
                    )
                }
            />
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Tanggal',
                            value: <DateText value={journal.date} long />,
                        },
                        { label: 'Dokumen sumber', value: journal.source },
                        { label: 'Dicatat oleh', value: journal.creator },
                        {
                            label: 'Keterangan',
                            value: journal.description,
                            wide: true,
                        },
                        {
                            label: 'Pembalik dari',
                            value: journal.reversal_of && (
                                <Anchor
                                    component={Link}
                                    href={journal.reversal_of.url}
                                >
                                    {journal.reversal_of.number}
                                </Anchor>
                            ),
                        },
                        {
                            label: 'Dibalik oleh',
                            value: journal.reversals.length > 0 && (
                                <>
                                    {journal.reversals.map((r) => (
                                        <Anchor
                                            key={r.number}
                                            component={Link}
                                            href={r.url}
                                            mr="xs"
                                        >
                                            {r.number}
                                        </Anchor>
                                    ))}
                                </>
                            ),
                        },
                    ]}
                />
            </Section>
            <Section title="Baris jurnal" flush>
                <Table.ScrollContainer minWidth={520}>
                    <Table verticalSpacing={6} horizontalSpacing="sm">
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Akun</Table.Th>
                                <Table.Th ta="right">Debit</Table.Th>
                                <Table.Th ta="right">Kredit</Table.Th>
                                <Table.Th>Catatan</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {journal.lines.map((l) => (
                                <Table.Tr key={l.id}>
                                    <Table.Td>{l.account}</Table.Td>
                                    <Table.Td ta="right">
                                        {l.debit ? (
                                            <Money value={l.debit} />
                                        ) : (
                                            '-'
                                        )}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {l.credit ? (
                                            <Money value={l.credit} />
                                        ) : (
                                            '-'
                                        )}
                                    </Table.Td>
                                    <Table.Td>
                                        <Text size="sm">{l.memo ?? '-'}</Text>
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        <Table.Tfoot>
                            <Table.Tr fw={700}>
                                <Table.Td>Total</Table.Td>
                                <Table.Td ta="right">
                                    <Money value={debit} />
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money value={credit} />
                                </Table.Td>
                                <Table.Td />
                            </Table.Tr>
                        </Table.Tfoot>
                    </Table>
                </Table.ScrollContainer>
            </Section>
        </>
    );
}
