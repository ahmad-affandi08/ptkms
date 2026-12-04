import { Head, Link } from '@inertiajs/react';
import { Button } from '@mantine/core';
import {
    ActionButton,
    DataTable,
    DateText,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { DELIVERY_STATUS, TitleCell } from '../shared';

type Row = {
    id: number;
    number: string;
    order: string;
    customer: string;
    delivery_date: string;
    warehouse: string;
    status: string;
    url: string;
    edit_url: string | null;
    ship_url: string | null;
    invoice_url: string | null;
    pdf_url: string;
};

type Props = {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string> };
    urls: { create: string | null };
};

export default function DeliveryOrdersIndex({
    table,
    filterOptions,
    urls,
}: Props) {
    const columns: Column<Row>[] = [
        { key: 'number', label: 'Nomor', sortable: true },
        {
            key: 'order',
            label: 'Pesanan',
            render: (r) => <TitleCell title={r.order} sub={r.customer} />,
        },
        {
            key: 'delivery_date',
            label: 'Tanggal',
            sortable: true,
            render: (r) => <DateText value={r.delivery_date} />,
        },
        { key: 'warehouse', label: 'Gudang', hideOnMobile: true },
        {
            key: 'status',
            label: 'Status',
            render: (r) => (
                <StatusBadge value={r.status} map={DELIVERY_STATUS} />
            ),
        },
    ];

    return (
        <>
            <Head title="Surat Jalan" />
            <PageHeader
                title="Surat Jalan"
                description="Pengiriman barang pesanan; stok keluar saat surat jalan dikirim."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Buat surat jalan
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
                rowActions={(r) => (
                    <>
                        {r.ship_url && (
                            <ActionButton
                                label="Kirim"
                                url={r.ship_url}
                                icon="truck"
                                color="green"
                                iconOnly
                                confirm={{
                                    message:
                                        'Stok keluar dari gudang, nomor seri tercatat terjual dengan garansi, dan pesanan diperbarui. Tidak bisa dibatalkan.',
                                    confirmLabel: 'Kirim',
                                }}
                            />
                        )}
                        {r.invoice_url && (
                            <ActionButton
                                label="Buat faktur"
                                url={r.invoice_url}
                                icon="file-invoice"
                                iconOnly
                            />
                        )}
                        {r.edit_url && (
                            <ActionButton
                                label="Ubah"
                                url={r.edit_url}
                                method="get"
                                icon="pencil"
                                iconOnly
                            />
                        )}
                        <ActionButton
                            label="Surat jalan PDF"
                            url={r.pdf_url}
                            method="get"
                            newTab
                            icon="printer"
                            iconOnly
                        />
                    </>
                )}
                searchPlaceholder="Cari nomor surat jalan atau pesanan…"
                emptyText="Belum ada surat jalan."
            />
        </>
    );
}
