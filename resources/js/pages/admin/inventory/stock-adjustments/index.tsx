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
import { DOC_STATUS } from '../shared';

type Row = {
    id: number;
    number: string;
    adjusted_on: string;
    warehouse: string;
    reason: string;
    status: string;
    url: string;
    post_url: string | null;
};

const columns: Column<Row>[] = [
    { key: 'number', label: 'Nomor', sortable: true },
    {
        key: 'adjusted_on',
        label: 'Tanggal',
        sortable: true,
        render: (r) => <DateText value={r.adjusted_on} />,
    },
    { key: 'warehouse', label: 'Gudang', hideOnMobile: true },
    { key: 'reason', label: 'Alasan' },
    {
        key: 'status',
        label: 'Status',
        render: (r) => <StatusBadge value={r.status} map={DOC_STATUS} />,
    },
];

export default function StockAdjustmentsIndex({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string> };
    urls: { create: string };
}) {
    return (
        <>
            <Head title="Penyesuaian Stok" />
            <PageHeader
                title="Penyesuaian Stok (Opname)"
                description="Koreksi selisih stok fisik dengan catatan, untuk barang tanpa nomor seri."
                actions={
                    <Button component={Link} href={urls.create}>
                        Buat penyesuaian
                    </Button>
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
                rowActions={(r) =>
                    r.post_url && (
                        <ActionButton
                            label="Posting"
                            url={r.post_url}
                            icon="check"
                            color="green"
                            iconOnly
                            confirm={{
                                title: 'Posting penyesuaian',
                                message:
                                    'Stok berubah sesuai selisih dan dokumen terkunci.',
                                confirmLabel: 'Posting',
                            }}
                        />
                    )
                }
                emptyText="Belum ada penyesuaian stok."
                searchPlaceholder="Cari nomor atau alasan…"
            />
        </>
    );
}
