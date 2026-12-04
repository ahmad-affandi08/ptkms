import { Head, Link } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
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
    received_on: string;
    warehouse: string;
    supplier_name: string | null;
    reference: string;
    lines_count: number;
    status: string;
    url: string;
    post_url: string | null;
};

type Option = { value: string; label: string };

const columns: Column<Row>[] = [
    { key: 'number', label: 'Nomor', sortable: true },
    {
        key: 'received_on',
        label: 'Tanggal',
        sortable: true,
        render: (r) => <DateText value={r.received_on} />,
    },
    { key: 'warehouse', label: 'Gudang', hideOnMobile: true },
    {
        key: 'supplier_name',
        label: 'Pemasok',
        render: (r) => (
            <div>
                <Text size="sm">{r.supplier_name ?? '-'}</Text>
                {r.reference && (
                    <Text size="xs" c="dimmed">
                        {r.reference}
                    </Text>
                )}
            </div>
        ),
    },
    { key: 'lines_count', label: 'Baris', align: 'right', hideOnMobile: true },
    {
        key: 'status',
        label: 'Status',
        render: (r) => <StatusBadge value={r.status} map={DOC_STATUS} />,
    },
];

export default function StockReceiptsIndex({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string>; warehouse_id: Option[] };
    urls: { create: string | null };
}) {
    return (
        <>
            <Head title="Penerimaan Barang" />
            <PageHeader
                title="Penerimaan Barang"
                description="Barang masuk dari pemasok. Setelah diposting, stok bertambah dan dokumen terkunci."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Terima barang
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
                        name: 'warehouse_id',
                        label: 'Gudang',
                        type: 'select',
                        options: filterOptions.warehouse_id,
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
                                title: 'Posting penerimaan',
                                message:
                                    'Barang masuk ke stok dan dokumen terkunci. Salah input dikoreksi lewat Penyesuaian Stok.',
                                confirmLabel: 'Posting',
                            }}
                        />
                    )
                }
                emptyText="Belum ada penerimaan barang."
                searchPlaceholder="Cari nomor, pemasok, atau pesanan…"
            />
        </>
    );
}
