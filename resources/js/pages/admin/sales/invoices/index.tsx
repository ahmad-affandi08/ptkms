import { Head } from '@inertiajs/react';
import {
    ActionButton,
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
    customer: string;
    invoice_date: string;
    due_date: string;
    total: number;
    currency: string;
    outstanding: number;
    payment_status: string;
    url: string;
    pdf_url: string;
};

type Props = {
    table: Paginated<Row>;
    filterOptions: {
        view: Record<string, string>;
        customer_id: Record<string, string>;
    };
};

export default function InvoicesIndex({ table, filterOptions }: Props) {
    const columns: Column<Row>[] = [
        { key: 'number', label: 'Nomor' },
        { key: 'customer', label: 'Pelanggan' },
        {
            key: 'invoice_date',
            label: 'Tanggal',
            sortable: true,
            hideOnMobile: true,
            render: (r) => <DateText value={r.invoice_date} />,
        },
        {
            key: 'due_date',
            label: 'Jatuh tempo',
            sortable: true,
            render: (r) => <DateText value={r.due_date} />,
        },
        {
            key: 'total',
            label: 'Total',
            sortable: true,
            align: 'right',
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
                    '—'
                ),
        },
        {
            key: 'payment_status',
            label: 'Status',
            render: (r) => (
                <StatusBadge value={r.payment_status} map={PAYMENT_STATUS} />
            ),
        },
    ];

    return (
        <>
            <Head title="Faktur Penjualan" />
            <PageHeader
                title="Faktur Penjualan"
                description="Dibuat dari surat jalan yang sudah terkirim (Surat Jalan › Buat faktur)."
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'view',
                        label: 'Tampilan',
                        type: 'select',
                        options: filterOptions.view,
                    },
                    {
                        name: 'customer_id',
                        label: 'Pelanggan',
                        type: 'select',
                        options: filterOptions.customer_id,
                    },
                ]}
                rowActions={(r) => (
                    <ActionButton
                        label="PDF"
                        url={r.pdf_url}
                        method="get"
                        newTab
                        icon="printer"
                        iconOnly
                    />
                )}
                searchPlaceholder="Cari nomor atau pelanggan…"
                emptyText="Tidak ada faktur."
            />
        </>
    );
}
