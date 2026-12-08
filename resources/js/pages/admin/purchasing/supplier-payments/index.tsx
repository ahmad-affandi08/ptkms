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
import { PAYMENT_STATUS } from '../shared';

type Row = {
    id: number;
    number: string;
    supplier: string;
    paid_on: string;
    amount: number;
    currency: string;
    method: string;
    status: string;
    url: string;
};
type Option = { value: string; label: string };

const columns: Column<Row>[] = [
    { key: 'number', label: 'Nomor', sortable: true },
    { key: 'supplier', label: 'Pemasok' },
    {
        key: 'paid_on',
        label: 'Tanggal',
        sortable: true,
        render: (r) => <DateText value={r.paid_on} />,
    },
    {
        key: 'amount',
        label: 'Jumlah',
        align: 'right',
        sortable: true,
        render: (r) => <Money value={r.amount} currency={r.currency} />,
    },
    { key: 'method', label: 'Cara', hideOnMobile: true },
    {
        key: 'status',
        label: 'Status',
        render: (r) => <StatusBadge value={r.status} map={PAYMENT_STATUS} />,
    },
];

export default function SupplierPaymentsIndex({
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
            <Head title="Pembayaran Pemasok" />
            <PageHeader
                title="Pembayaran Pemasok"
                description="Pembayaran diajukan satu orang dan disetujui orang lain."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Ajukan pembayaran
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
                emptyText="Belum ada pembayaran."
                searchPlaceholder="Cari nomor, referensi, atau pemasok…"
            />
        </>
    );
}
