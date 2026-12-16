import { Head, Link } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import { DataTable, Money, PageHeader, StatusBadge } from '@/admin/components';
import type { Column } from '@/admin/components';
import { formatNumber } from '@/admin/lib/format';
import type { Paginated, StatusMap } from '@/admin/lib/types';

type Row = {
    id: number;
    sku: string;
    name: string;
    description: string;
    kind: string;
    unit: string;
    stock: number | null;
    min_stock: number;
    low: boolean;
    sell_price: number;
    avg_cost: number | null;
    is_active: boolean;
    is_published: boolean;
    url: string;
};

const WEB: StatusMap = {
    true: { label: 'Tampil', color: 'blue' },
    false: { label: 'Tidak', color: 'gray' },
};

const ACTIVE: StatusMap = {
    true: { label: 'Aktif', color: 'green' },
    false: { label: 'Nonaktif', color: 'gray' },
};

export default function ItemsIndex({
    table,
    filterOptions,
    can_cost,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        kind: Record<string, string>;
        low: Record<string, string>;
        active: Record<string, string>;
        web: Record<string, string>;
    };
    can_cost: boolean;
    urls: { create: string | null };
}) {
    const columns: Column<Row>[] = [
        {
            key: 'name',
            label: 'Barang',
            sortable: true,
            render: (r) => (
                <div>
                    <Text component={Link} href={r.url} fw={600} size="sm">
                        {r.name}
                    </Text>
                    {r.description && (
                        <Text size="xs" c="dimmed">
                            {r.description}
                        </Text>
                    )}
                </div>
            ),
        },
        { key: 'sku', label: 'Kode', sortable: true, hideOnMobile: true },
        {
            key: 'kind',
            label: 'Jenis',
            hideOnMobile: true,
            render: (r) => filterOptions.kind[r.kind] ?? r.kind,
        },
        {
            key: 'stock',
            label: 'Stok',
            align: 'right',
            render: (r) =>
                r.stock === null ? (
                    '-'
                ) : (
                    <div>
                        <Text
                            size="sm"
                            c={r.low ? 'red' : undefined}
                            fw={r.low ? 600 : undefined}
                            className="tnum"
                        >
                            {formatNumber(r.stock)} {r.unit}
                        </Text>
                        {r.low && (
                            <Text size="xs" c="red">
                                di bawah minimum {formatNumber(r.min_stock)}
                            </Text>
                        )}
                    </div>
                ),
        },
        {
            key: 'sell_price',
            label: 'Harga jual',
            align: 'right',
            sortable: true,
            render: (r) => <Money value={r.sell_price} />,
        },
        ...(can_cost
            ? [
                  {
                      key: 'avg_cost',
                      label: 'Harga pokok',
                      align: 'right' as const,
                      hideOnMobile: true,
                      render: (r: Row) => <Money value={r.avg_cost} />,
                  },
              ]
            : []),
        {
            key: 'is_active',
            label: 'Status',
            hideOnMobile: true,
            render: (r) => (
                <StatusBadge value={String(r.is_active)} map={ACTIVE} />
            ),
        },
        {
            key: 'is_published',
            label: 'Di website',
            hideOnMobile: true,
            render: (r) => (
                <StatusBadge value={String(r.is_published)} map={WEB} />
            ),
        },
    ];

    return (
        <>
            <Head title="Barang & Stok" />
            <PageHeader
                title="Barang & Stok"
                description="Daftar barang, stok saat ini, dan harga."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Tambah barang
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'kind',
                        label: 'Jenis',
                        type: 'select',
                        options: filterOptions.kind,
                    },
                    {
                        name: 'low',
                        label: 'Di bawah stok minimum',
                        type: 'select',
                        options: filterOptions.low,
                    },
                    {
                        name: 'active',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.active,
                    },
                    {
                        name: 'web',
                        label: 'Di website',
                        type: 'select',
                        options: filterOptions.web,
                    },
                ]}
                emptyText="Belum ada barang."
                searchPlaceholder="Cari kode, nama, merek, atau tipe…"
            />
        </>
    );
}
