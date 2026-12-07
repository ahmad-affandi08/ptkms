import { Head, Link } from '@inertiajs/react';
import { Button } from '@mantine/core';
import { DataTable, PageHeader } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { RowActions } from '@/pages/admin/site/_shared/parts';

type Row = {
    id: number;
    url: string;
    delete_url: string;
    move_url?: string;
    name: string;
    items_count: number;
};

export default function Index({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { create: string };
}) {
    const columns: Column<Row>[] = [
        { key: 'name', label: 'Nama' },
        {
            key: 'items_count',
            label: 'Jumlah barang',
            align: 'right',
        },
    ];

    return (
        <>
            <Head title="Kategori Barang" />
            <PageHeader
                title="Kategori Barang"
                description="Pengelompokan barang, juga dipakai di katalog situs. Urutan di sini = urutan di situs."
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                rowActions={(r) => <RowActions row={r} noun="kategori" />}
                searchPlaceholder="Cari kategori…"
                emptyText="Belum ada kategori."
            />
        </>
    );
}
