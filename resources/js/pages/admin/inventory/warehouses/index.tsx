import { Head, Link } from '@inertiajs/react';
import { Button } from '@mantine/core';
import { DataTable, PageHeader, StatusBadge } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated, StatusMap } from '@/admin/lib/types';

type Row = {
    id: number;
    code: string;
    name: string;
    address: string | null;
    is_default: boolean;
    url: string;
};

const DEFAULT: StatusMap = { true: { label: 'Bawaan', color: 'green' } };

const columns: Column<Row>[] = [
    { key: 'code', label: 'Kode', sortable: true },
    { key: 'name', label: 'Gudang', sortable: true },
    { key: 'address', label: 'Alamat', hideOnMobile: true },
    {
        key: 'is_default',
        label: 'Gudang bawaan',
        render: (r) =>
            r.is_default ? <StatusBadge value="true" map={DEFAULT} /> : '-',
    },
];

export default function WarehousesIndex({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { create: string };
}) {
    return (
        <>
            <Head title="Gudang" />
            <PageHeader
                title="Gudang"
                description="Lokasi penyimpanan stok."
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah gudang
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                emptyText="Belum ada gudang."
                searchPlaceholder="Cari kode atau nama…"
            />
        </>
    );
}
