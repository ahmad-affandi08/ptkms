import { Head, Link } from '@inertiajs/react';
import { Button } from '@mantine/core';
import { DataTable, PageHeader } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { RowActions, RowSwitch, Thumb } from '@/pages/admin/site/_shared/parts';

type Row = {
    id: number;
    url: string;
    delete_url: string;
    move_url?: string;
    toggle_urls: Record<string, string>;
    thumb: string | null;
    title: string;
    client: string | null;
    year: number | null;
    is_published: boolean;
};

export default function Index({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { create: string };
}) {
    const columns: Column<Row>[] = [
        { key: 'title', label: 'Judul' },
        {
            key: 'thumb',
            label: 'Foto',
            hideOnMobile: true,
            render: (r) => <Thumb src={r.thumb} />,
        },
        { key: 'client', label: 'Klien', hideOnMobile: true },
        { key: 'year', label: 'Tahun', sortable: true },
        {
            key: 'is_published',
            label: 'Tampil',
            render: (r) => (
                <RowSwitch
                    checked={r.is_published}
                    url={r.toggle_urls.is_published}
                    label="Tampilkan di situs"
                />
            ),
        },
    ];

    return (
        <>
            <Head title="Proyek" />
            <PageHeader
                title="Proyek"
                description="Portofolio pemasangan dan pengadaan. Urutan di sini = urutan di situs."
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                rowActions={(r) => <RowActions row={r} noun="proyek" />}
                searchPlaceholder="Cari judul, klien, atau lokasi…"
                emptyText="Belum ada proyek."
            />
        </>
    );
}
