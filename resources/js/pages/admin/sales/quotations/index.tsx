import { Head, Link } from '@inertiajs/react';
import { Button } from '@mantine/core';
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
import { QUOTATION_STATUS, TitleCell } from '../shared';

type Row = {
    id: number;
    number: string;
    subject: string | null;
    note: string | null;
    customer: string;
    total: number;
    currency: string;
    status: string;
    valid_until: string;
    owner: string | null;
    url: string;
    edit_url: string | null;
    pdf_url: string;
};

type Props = {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string> };
    urls: { create: string | null };
};

export default function QuotationsIndex({ table, filterOptions, urls }: Props) {
    const columns: Column<Row>[] = [
        {
            key: 'number',
            label: 'Nomor',
            sortable: true,
            render: (r) => (
                <TitleCell href={r.url} title={r.number} sub={r.subject} />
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
            render: (r) => (
                <div>
                    <StatusBadge value={r.status} map={QUOTATION_STATUS} />
                    {r.note && (
                        <div className="mt-1 text-xs text-stone-500">
                            {r.note}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'valid_until',
            label: 'Berlaku s/d',
            sortable: true,
            hideOnMobile: true,
            render: (r) => <DateText value={r.valid_until} />,
        },
        { key: 'owner', label: 'Sales', hideOnMobile: true },
    ];

    return (
        <>
            <Head title="Penawaran" />
            <PageHeader
                title="Penawaran"
                description="Penawaran harga ke pelanggan, dengan persetujuan diskon."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Buat penawaran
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
                            label="PDF"
                            url={r.pdf_url}
                            method="get"
                            newTab
                            icon="printer"
                            iconOnly
                        />
                    </>
                )}
                searchPlaceholder="Cari nomor, perihal, atau pelanggan…"
                emptyText="Belum ada penawaran."
            />
        </>
    );
}
