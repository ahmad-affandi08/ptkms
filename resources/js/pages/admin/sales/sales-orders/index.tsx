import { Head, Link } from '@inertiajs/react';
import { Button } from '@mantine/core';
import {
    DataTable,
    DateText,
    Money,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { ORDER_STATUS, TitleCell } from '../shared';

type Row = {
    id: number;
    number: string;
    po: string | null;
    customer: string;
    total: number;
    currency: string;
    status: string;
    order_date: string;
    owner: string | null;
    url: string;
};

export default function SalesOrdersIndex({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string> };
    urls: { create: string | null };
}) {
    const columns: Column<Row>[] = [
        {
            key: 'number',
            label: 'Nomor',
            sortable: true,
            render: (r) => (
                <TitleCell
                    href={r.url}
                    title={r.number}
                    sub={r.po ? `PO ${r.po}` : null}
                />
            ),
        },
        { key: 'customer', label: 'Pelanggan' },
        {
            key: 'total',
            label: 'Total',
            sortable: true,
            align: 'right',
            render: (r) => <Money value={r.total} currency={r.currency} />,
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) => <StatusBadge value={r.status} map={ORDER_STATUS} />,
        },
        {
            key: 'order_date',
            label: 'Tanggal',
            sortable: true,
            hideOnMobile: true,
            render: (r) => <DateText value={r.order_date} />,
        },
        { key: 'owner', label: 'Sales', hideOnMobile: true },
    ];

    return (
        <>
            <Head title="Pesanan Penjualan" />
            <PageHeader
                title="Pesanan Penjualan"
                description="Dibuat dari penawaran yang diterima pelanggan (Penawaran › Diterima pelanggan), atau langsung bila pelanggan memesan tanpa penawaran."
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
                ]}
                searchPlaceholder="Cari nomor, PO, atau pelanggan…"
                emptyText="Belum ada pesanan."
            />
        </>
    );
}
