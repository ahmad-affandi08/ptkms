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
import { BILL_STATUS } from '../shared';

type Row = {
    id: number;
    number: string;
    supplier_invoice_no: string;
    supplier: string;
    due_date: string;
    total: number;
    currency: string;
    outstanding: number;
    status: string;
    url: string;
    edit_url: string | null;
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
                <Text size="xs" c="dimmed">
                    Faktur {r.supplier_invoice_no}
                </Text>
            </div>
        ),
    },
    { key: 'supplier', label: 'Pemasok' },
    {
        key: 'due_date',
        label: 'Jatuh tempo',
        sortable: true,
        render: (r) => <DateText value={r.due_date} />,
    },
    {
        key: 'total',
        label: 'Total',
        align: 'right',
        sortable: true,
        render: (r) => <Money value={r.total} currency={r.currency} />,
    },
    {
        key: 'outstanding',
        label: 'Sisa',
        align: 'right',
        render: (r) =>
            r.outstanding > 0 ? (
                <Money value={r.outstanding} currency={r.currency} />
            ) : (
                '-'
            ),
    },
    {
        key: 'status',
        label: 'Status',
        render: (r) => <StatusBadge value={r.status} map={BILL_STATUS} />,
    },
];

export default function SupplierBillsIndex({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { scope: Record<string, string>; supplier_id: Option[] };
    urls: { create: string | null };
}) {
    return (
        <>
            <Head title="Tagihan Pemasok" />
            <PageHeader
                title="Tagihan Pemasok"
                description="Faktur dari pemasok, dicocokkan dengan pesanan dan barang yang diterima."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Catat tagihan tanpa pesanan
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'scope',
                        label: 'Tampilkan',
                        type: 'select',
                        options: filterOptions.scope,
                    },
                    {
                        name: 'supplier_id',
                        label: 'Pemasok',
                        type: 'select',
                        options: filterOptions.supplier_id,
                    },
                ]}
                emptyText="Tidak ada tagihan."
                searchPlaceholder="Cari nomor, no. faktur, atau pemasok…"
            />
        </>
    );
}
