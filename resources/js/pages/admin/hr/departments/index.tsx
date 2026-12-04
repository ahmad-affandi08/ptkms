import { Head, useForm } from '@inertiajs/react';
import { Button, SimpleGrid } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    PageHeader,
    TextField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { MasterModal } from '../_parts/MasterModal';

type Row = {
    id: number;
    name: string;
    code: string | null;
    employees_count: number;
    update_url: string;
    destroy_url: string | null;
};

function DepartmentModal({
    row,
    storeUrl,
    onClose,
}: {
    row: Row | null;
    storeUrl: string;
    onClose: () => void;
}) {
    const form = useForm({ name: row?.name ?? '', code: row?.code ?? '' });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <MasterModal
            title={row ? 'Ubah departemen' : 'Tambah departemen'}
            processing={form.processing}
            onClose={onClose}
            size="md"
            onSubmit={() =>
                row
                    ? form.put(row.update_url, done)
                    : form.post(storeUrl, done)
            }
        >
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                <TextField
                    form={form}
                    name="name"
                    label="Nama departemen"
                    required
                    maxLength={100}
                />
                <TextField
                    form={form}
                    name="code"
                    label="Kode"
                    maxLength={16}
                />
            </SimpleGrid>
        </MasterModal>
    );
}

const columns: Column<Row>[] = [
    { key: 'name', label: 'Departemen', sortable: true },
    { key: 'code', label: 'Kode' },
    {
        key: 'employees_count',
        label: 'Karyawan',
        sortable: true,
        align: 'right',
    },
];

export default function Departments({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { store: string };
}) {
    const [editing, setEditing] = useState<Row | 'new' | null>(null);

    return (
        <>
            <Head title="Departemen" />
            <PageHeader
                title="Departemen"
                description="Pengelompokan karyawan."
                breadcrumbs={[{ label: 'Pengaturan SDM' }, { label: 'Departemen' }]}
                actions={
                    <Button onClick={() => setEditing('new')}>Tambah</Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari departemen…"
                emptyText="Belum ada departemen."
                rowActions={(r) => (
                    <>
                        <Button
                            size="xs"
                            variant="default"
                            onClick={() => setEditing(r)}
                        >
                            Ubah
                        </Button>
                        {r.destroy_url && (
                            <ActionButton
                                label="Hapus"
                                url={r.destroy_url}
                                method="delete"
                                iconOnly
                                icon="trash"
                                confirm={`Hapus departemen ${r.name}?`}
                            />
                        )}
                    </>
                )}
            />
            {editing && (
                <DepartmentModal
                    key={editing === 'new' ? 'new' : editing.id}
                    row={editing === 'new' ? null : editing}
                    storeUrl={urls.store}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
