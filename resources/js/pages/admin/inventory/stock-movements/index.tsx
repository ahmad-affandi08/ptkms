import { Head } from '@inertiajs/react';
import { Text } from '@mantine/core';
import { DataTable, DateText, PageHeader } from '@/admin/components';
import type { Column } from '@/admin/components';
import { formatNumber } from '@/admin/lib/format';
import type { Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    moved_at: string;
    item: string;
    type: string;
    qty: number;
    warehouse: string;
    document: string | null;
    batch: string | null;
    serial: string | null;
    user: string | null;
};

type Option = { value: string; label: string };

export default function StockMovementsIndex({
    table,
    filterOptions,
}: {
    table: Paginated<Row>;
    filterOptions: {
        item_id: Option[];
        warehouse_id: Option[];
        type: Record<string, string>;
    };
}) {
    const columns: Column<Row>[] = [
        {
            key: 'moved_at',
            label: 'Waktu',
            sortable: true,
            render: (r) => <DateText value={r.moved_at} time />,
        },
        { key: 'item', label: 'Barang' },
        {
            key: 'type',
            label: 'Jenis',
            render: (r) => filterOptions.type[r.type] ?? r.type,
        },
        {
            key: 'qty',
            label: 'Jumlah',
            align: 'right',
            sortable: true,
            render: (r) => (
                <Text
                    size="sm"
                    c={r.qty < 0 ? 'red' : 'green'}
                    className="tnum"
                >
                    {r.qty > 0 ? '+' : ''}
                    {formatNumber(r.qty)}
                </Text>
            ),
        },
        { key: 'warehouse', label: 'Gudang' },
        { key: 'document', label: 'Dokumen' },
        { key: 'batch', label: 'Batch', hideOnMobile: true },
        { key: 'serial', label: 'No. seri', hideOnMobile: true },
        { key: 'user', label: 'Oleh', hideOnMobile: true },
    ];

    return (
        <>
            <Head title="Pergerakan Stok" />
            <PageHeader
                title="Pergerakan Stok"
                description="Buku besar stok: setiap barang masuk, keluar, dan penyesuaian. Hanya baca."
            />
            <DataTable
                table={table}
                columns={columns}
                rowUrl={() => null}
                filters={[
                    {
                        name: 'item_id',
                        label: 'Barang',
                        type: 'select',
                        options: filterOptions.item_id,
                    },
                    {
                        name: 'warehouse_id',
                        label: 'Gudang',
                        type: 'select',
                        options: filterOptions.warehouse_id,
                    },
                    {
                        name: 'type',
                        label: 'Jenis',
                        type: 'select',
                        options: filterOptions.type,
                    },
                ]}
                emptyText="Belum ada pergerakan stok."
                searchPlaceholder="Cari barang…"
            />
        </>
    );
}
