import { Head } from '@inertiajs/react';
import { Table, Text } from '@mantine/core';
import {
    DateText,
    KeyValue,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { formatNumber } from '@/admin/lib/format';
import { DOC_STATUS } from '../shared';

type Line = {
    id: number;
    item: string;
    batch: string | null;
    qty_diff: number;
};

export default function StockAdjustmentShow({
    adjustment,
    urls,
}: {
    adjustment: {
        number: string;
        status: string;
        adjusted_on: string;
        warehouse: string;
        reason: string;
        lines: Line[];
    };
    urls: { index: string; edit: string | null };
}) {
    return (
        <>
            <Head title={`Penyesuaian ${adjustment.number}`} />
            <PageHeader
                title={`Penyesuaian ${adjustment.number}`}
                breadcrumbs={[
                    { label: 'Stok & Pengiriman' },
                    { label: 'Penyesuaian Stok', url: urls.index },
                ]}
            />
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={adjustment.status}
                                    map={DOC_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Tanggal',
                            value: (
                                <DateText value={adjustment.adjusted_on} long />
                            ),
                        },
                        { label: 'Gudang', value: adjustment.warehouse },
                        {
                            label: 'Alasan',
                            value: adjustment.reason,
                            wide: true,
                        },
                    ]}
                />
            </Section>
            <Section title="Selisih stok" flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Barang</Table.Th>
                            <Table.Th>Batch</Table.Th>
                            <Table.Th ta="right">Selisih</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {adjustment.lines.map((l) => (
                            <Table.Tr key={l.id}>
                                <Table.Td>{l.item}</Table.Td>
                                <Table.Td>{l.batch ?? '-'}</Table.Td>
                                <Table.Td ta="right">
                                    <Text
                                        size="sm"
                                        c={l.qty_diff < 0 ? 'red' : 'green'}
                                        className="tnum"
                                    >
                                        {l.qty_diff > 0 ? '+' : ''}
                                        {formatNumber(l.qty_diff)}
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
        </>
    );
}
