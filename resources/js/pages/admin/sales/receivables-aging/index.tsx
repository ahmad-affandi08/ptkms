import { Head } from '@inertiajs/react';
import { Table, Text } from '@mantine/core';
import { ExportButtons, Money, PageHeader, Section } from '@/admin/components';
import { ReportHeader } from '@/admin/components';

type Row = { name: string; total: number } & Record<string, string | number>;

type Props = {
    rows: Row[];
    totals: Record<string, number>;
    grand: number;
    buckets: Record<string, string>;
    party: string;
    note: string;
    export: string;
};

export default function ReceivablesAging({
    rows,
    totals,
    grand,
    buckets,
    party,
    note,
    export: exportUrl,
}: Props) {
    const keys = Object.keys(buckets);

    return (
        <>
            <Head title="Umur Piutang" />
            <PageHeader
                printable
                title="Umur Piutang"
                description="Piutang per pelanggan menurut keterlambatan dari jatuh tempo."
                actions={<ExportButtons url={exportUrl} />}
            />
            <ReportHeader title="Umur Piutang" />
            <Section flush>
                <Table.ScrollContainer minWidth={720}>
                    <Table verticalSpacing="xs">
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>{party}</Table.Th>
                                {keys.map((k) => (
                                    <Table.Th key={k} ta="right">
                                        {buckets[k]}
                                    </Table.Th>
                                ))}
                                <Table.Th ta="right">Total</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {rows.length === 0 ? (
                                <Table.Tr>
                                    <Table.Td colSpan={keys.length + 2}>
                                        <Text size="sm" c="dimmed">
                                            Tidak ada tagihan berjalan.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            ) : (
                                rows.map((r) => (
                                    <Table.Tr key={r.name}>
                                        <Table.Td fw={600}>{r.name}</Table.Td>
                                        {keys.map((k) => (
                                            <Table.Td
                                                key={k}
                                                ta="right"
                                                className={
                                                    k === 'over' &&
                                                    Number(r[k]) > 0
                                                        ? 'font-semibold text-(--mantine-color-red-7)'
                                                        : ''
                                                }
                                            >
                                                {Number(r[k]) > 0 ? (
                                                    <Money
                                                        value={Number(r[k])}
                                                    />
                                                ) : (
                                                    '–'
                                                )}
                                            </Table.Td>
                                        ))}
                                        <Table.Td ta="right" fw={700}>
                                            <Money value={r.total} />
                                        </Table.Td>
                                    </Table.Tr>
                                ))
                            )}
                        </Table.Tbody>
                        {rows.length > 0 && (
                            <Table.Tfoot>
                                <Table.Tr>
                                    <Table.Th>Total</Table.Th>
                                    {keys.map((k) => (
                                        <Table.Th key={k} ta="right">
                                            <Money value={totals[k]} />
                                        </Table.Th>
                                    ))}
                                    <Table.Th ta="right">
                                        <Money value={grand} />
                                    </Table.Th>
                                </Table.Tr>
                            </Table.Tfoot>
                        )}
                    </Table>
                </Table.ScrollContainer>
            </Section>
            <Text size="xs" c="dimmed">
                {note}
            </Text>
        </>
    );
}
