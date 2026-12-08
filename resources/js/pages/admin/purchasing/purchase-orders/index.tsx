import { Head, Link } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import {
    DataTable,
    DateText,
    Money,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { PO_STATUS } from '../shared';

type Row = {
    id: number;
    number: string;
    subject: string | null;
    supplier: string;
    order_date: string;
    expected_date: string | null;
    late: boolean;
    total: number;
    currency: string;
    status: string;
    url: string;
};

type Option = { value: string; label: string };

const columns: Column<Row>[] = [
    {
        key: 'number',
        label: 'Nomor',
        sortable: true,
        render: (r) => (
            <div>
                <Text component={Link} href={r.url} size="sm" fw={600}>
                    {r.number}
                </Text>
                {r.subject && (
                    <Text size="xs" c="dimmed">
                        {r.subject}
                    </Text>
                )}
            </div>
        ),
    },
    { key: 'supplier', label: 'Pemasok' },
    {
        key: 'order_date',
        label: 'Tanggal',
        sortable: true,
        render: (r) => <DateText value={r.order_date} />,
    },
    {
        key: 'expected_date',
        label: 'Perkiraan tiba',
        sortable: true,
        hideOnMobile: true,
        render: (r) =>
            r.late ? (
                <Text size="sm" c="red">
                    <DateText value={r.expected_date} />
                </Text>
            ) : (
                <DateText value={r.expected_date} />
            ),
    },
    {
        key: 'total',
        label: 'Total',
        align: 'right',
        sortable: true,
        render: (r) => <Money value={r.total} currency={r.currency} />,
    },
    {
        key: 'status',
        label: 'Status',
        render: (r) => <StatusBadge value={r.status} map={PO_STATUS} />,
    },
];

export default function PurchaseOrdersIndex({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string>; supplier_id: Option[] };
    urls: { create: string | null };
}) {
    return (
        <>
            <Head title="Pesanan Pembelian" />
            <PageHeader
                title="Pesanan Pembelian"
                description="Pesanan ke pemasok, dari pengajuan sampai barang diterima."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Buat pesanan
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'status',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.status,
                    },
                    {
                        name: 'supplier_id',
                        label: 'Pemasok',
                        type: 'select',
                        options: filterOptions.supplier_id,
                    },
                ]}
                emptyText="Belum ada pesanan pembelian."
                searchPlaceholder="Cari nomor, perihal, atau pemasok…"
            />
        </>
    );
}
