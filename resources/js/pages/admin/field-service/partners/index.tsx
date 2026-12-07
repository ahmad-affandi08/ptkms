import { Head, Link } from '@inertiajs/react';
import { Avatar, Button } from '@mantine/core';
import {
    ActionButton,
    DataTable,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    name: string;
    sort: number | null;
    is_published: boolean;
    logo: string | null;
    url: string;
    toggle_url: string;
    delete_url: string;
};

export default function Index({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { create: string };
}) {
    const columns: Column<Row>[] = [
        {
            key: 'name',
            label: 'Nama',
            sortable: true,
            render: (r) => (
                <div className="flex items-center gap-2">
                    <Avatar src={r.logo} radius="sm" size={32} alt="">
                        {r.name.slice(0, 1)}
                    </Avatar>
                    <span className="font-semibold">{r.name}</span>
                </div>
            ),
        },
        { key: 'sort', label: 'Urutan', sortable: true, hideOnMobile: true },
        {
            key: 'is_published',
            label: 'Tampil',
            render: (r) => (
                <StatusBadge
                    value={r.is_published ? 'yes' : 'no'}
                    map={{
                        yes: { label: 'Tampil', color: 'green' },
                        no: { label: 'Disembunyikan', color: 'gray' },
                    }}
                />
            ),
        },
    ];

    return (
        <>
            <Head title="Merek (Brand)" />
            <PageHeader
                title="Merek (Brand)"
                description="Master merek untuk barang; logonya tampil di situs publik. Logo klien diatur di Pelanggan."
                breadcrumbs={[
                    { label: 'Perusahaan' },
                    { label: 'Merek (Brand)' },
                ]}
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari nama…"
                emptyText="Belum ada merek."
                rowActions={(r) => (
                    <div className="flex justify-end gap-1">
                        <ActionButton
                            label={r.is_published ? 'Sembunyikan' : 'Tampilkan'}
                            iconOnly
                            icon="eye"
                            url={r.toggle_url}
                        />
                        <ActionButton
                            label="Hapus"
                            iconOnly
                            icon="trash"
                            method="delete"
                            url={r.delete_url}
                            confirm={`Hapus ${r.name}?`}
                        />
                    </div>
                )}
            />
        </>
    );
}
