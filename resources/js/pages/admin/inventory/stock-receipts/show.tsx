import { Head } from '@inertiajs/react';
import { Table } from '@mantine/core';
import {
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { formatNumber } from '@/admin/lib/format';
import { DOC_STATUS } from '../shared';

type Line = {
    id: number;
    item: string;
    qty: number;
    unit_cost: number;
    batch_no: string | null;
    expiry_date: string | null;
    serials: string[];
};

export default function StockReceiptShow({
    receipt,
    urls,
}: {
    receipt: {
        number: string;
        status: string;
        received_on: string;
        warehouse: string;
        purchase_order: string | null;
        supplier_name: string | null;
        supplier_doc_no: string | null;
        notes: string | null;
        lines: Line[];
    };
    urls: { index: string; edit: string | null };
}) {
    return (
        <>
            <Head title={`Penerimaan ${receipt.number}`} />
            <PageHeader
                title={`Penerimaan ${receipt.number}`}
                breadcrumbs={[
                    { label: 'Stok & Pengiriman' },
                    { label: 'Penerimaan Barang', url: urls.index },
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
                                    value={receipt.status}
                                    map={DOC_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Tanggal terima',
                            value: (
                                <DateText value={receipt.received_on} long />
                            ),
                        },
                        { label: 'Gudang', value: receipt.warehouse },
                        {
                            label: 'Pesanan pembelian',
                            value: receipt.purchase_order,
                        },
                        { label: 'Pemasok', value: receipt.supplier_name },
                        {
                            label: 'No. surat jalan / faktur pemasok',
                            value: receipt.supplier_doc_no,
                        },
                        { label: 'Catatan', value: receipt.notes, wide: true },
                    ]}
                />
            </Section>
            <Section title="Barang diterima" flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Barang</Table.Th>
                            <Table.Th ta="right">Jumlah</Table.Th>
                            <Table.Th ta="right">Harga beli / unit</Table.Th>
                            <Table.Th>Batch / nomor seri</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {receipt.lines.map((l) => (
                            <Table.Tr key={l.id}>
                                <Table.Td>{l.item}</Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    {formatNumber(l.qty)}
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money value={l.unit_cost} />
                                </Table.Td>
                                <Table.Td>
                                    {l.batch_no ? (
                                        <>
                                            {l.batch_no} (
                                            <DateText value={l.expiry_date} />)
                                        </>
                                    ) : l.serials.length > 0 ? (
                                        l.serials.join(', ')
                                    ) : (
                                        '-'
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
