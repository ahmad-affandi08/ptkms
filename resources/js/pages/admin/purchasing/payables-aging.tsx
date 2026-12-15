import { Head } from '@inertiajs/react';
import { Table, Text } from '@mantine/core';
import {
    EmptyState,
    ExportButtons,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';
import { ReportHeader } from '@/admin/components';

type Row = { name: string; total: number } & Record<string, number | string>;

export default function PayablesAging({
    rows,
    totals,
    grand,
    buckets,
    note,
    export: exportUrl,
}: {
    rows: Row[];
    totals: Record<string, number>;
    grand: number;
    buckets: Record<string, string>;
    note: string;
    export: string;
}) {
    const keys = Object.keys(buckets);

    return (
        <>
            <Head title="Umur Utang" />
            <PageHeader
                printable
                title="Umur Utang"
                description={note}
                actions={<ExportButtons url={exportUrl} />}
            />
            <ReportHeader title="Umur Utang" />
            <Section flush>
                {rows.length === 0 ? (
                    <EmptyState
                        icon="clock"
                        title="Tidak ada utang"
                        description="Semua tagihan pemasok sudah lunas."
                    />
                ) : (
                    <Table.ScrollContainer minWidth={720}>
                        <Table
                            verticalSpacing="xs"
                            horizontalSpacing="md"
                            striped
                        >
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>Pemasok</Table.Th>
                                    {keys.map((k) => (
                                        <Table.Th key={k} ta="right">
                                            {buckets[k]}
                                        </Table.Th>
                                    ))}
                                    <Table.Th ta="right">Total</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {rows.map((r) => (
                                    <Table.Tr key={r.name}>
                                        <Table.Td>{r.name}</Table.Td>
                                        {keys.map((k) => (
                                            <Table.Td key={k} ta="right">
                                                {Number(r[k]) > 0 ? (
                                                    <Money
                                                        value={Number(r[k])}
                                                    />
                                                ) : (
                                                    '-'
                                                )}
                                            </Table.Td>
                                        ))}
                                        <Table.Td ta="right">
                                            <Text fw={600} size="sm">
                                                <Money value={r.total} />
                                            </Text>
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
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
                        </Table>
                    </Table.ScrollContainer>
                )}
            </Section>
        </>
    );
}
