import { Head, useForm } from '@inertiajs/react';
import { Badge, Button, SimpleGrid, Text } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    NumberField,
    PageHeader,
    SelectField,
    SwitchField,
    TextField,
    TextareaField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { MasterModal } from '../_parts/MasterModal';

type Row = {
    id: number;
    name: string;
    code: string;
    basis: string | null;
    is_paid: boolean;
    uses_balance: boolean;
    max_days: number | null;
    attachment_after_days: number | null;
    counts_calendar_days: boolean;
    gender: string | null;
    is_active: boolean;
    locked_code: boolean;
    update_url: string;
    destroy_url: string | null;
};

function LeaveTypeModal({
    row,
    storeUrl,
    onClose,
}: {
    row: Row | null;
    storeUrl: string;
    onClose: () => void;
}) {
    const form = useForm({
        name: row?.name ?? '',
        code: row?.code ?? '',
        is_paid: row?.is_paid ?? true,
        uses_balance: row?.uses_balance ?? false,
        max_days: (row?.max_days ?? '') as number | '',
        attachment_after_days: (row?.attachment_after_days ?? '') as
            | number
            | '',
        counts_calendar_days: row?.counts_calendar_days ?? false,
        gender: row?.gender ?? '',
        basis: row?.basis ?? '',
        is_active: row?.is_active ?? true,
    });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <MasterModal
            title={row ? 'Ubah jenis cuti' : 'Tambah jenis cuti'}
            processing={form.processing}
            onClose={onClose}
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
                    label="Nama"
                    required
                    maxLength={80}
                />
                <TextField
                    form={form}
                    name="code"
                    label="Kode"
                    required
                    maxLength={24}
                    disabled={row?.locked_code}
                />
                <NumberField
                    form={form}
                    name="max_days"
                    label="Batas hari per pengajuan"
                    min={0.5}
                    decimalScale={1}
                    description="Kosong = tanpa batas."
                />
                <NumberField
                    form={form}
                    name="attachment_after_days"
                    label="Lampiran wajib bila lebih dari (hari)"
                    min={0}
                    decimalScale={0}
                    description="Mis. surat dokter untuk sakit lebih dari 1 hari."
                />
                <SelectField
                    form={form}
                    name="gender"
                    label="Khusus"
                    placeholder="Semua"
                    clearable
                    options={{ L: 'Laki-laki', P: 'Perempuan' }}
                />
            </SimpleGrid>
            <TextareaField
                form={form}
                name="basis"
                label="Dasar aturan / keterangan"
                minRows={2}
                maxLength={255}
            />
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                <SwitchField
                    form={form}
                    name="is_paid"
                    label="Upah tetap dibayar"
                />
                <SwitchField
                    form={form}
                    name="uses_balance"
                    label="Memotong saldo cuti tahunan"
                    description="Hanya Cuti Tahunan yang punya saldo."
                />
                <SwitchField
                    form={form}
                    name="counts_calendar_days"
                    label="Dihitung hari kalender (termasuk akhir pekan)"
                />
                <SwitchField form={form} name="is_active" label="Aktif" />
            </SimpleGrid>
        </MasterModal>
    );
}

const columns: Column<Row>[] = [
    {
        key: 'name',
        label: 'Jenis',
        sortable: true,
        render: (r) => (
            <div>
                <Text size="sm" fw={600}>
                    {r.name}
                </Text>
                {r.basis && (
                    <Text size="xs" c="dimmed">
                        {r.basis}
                    </Text>
                )}
            </div>
        ),
    },
    {
        key: 'is_paid',
        label: 'Berbayar',
        render: (r) => (
            <Badge color={r.is_paid ? 'green' : 'gray'} variant="light">
                {r.is_paid ? 'Ya' : 'Tidak'}
            </Badge>
        ),
    },
    {
        key: 'max_days',
        label: 'Hak/pengajuan',
        sortable: true,
        render: (r) => (r.max_days !== null ? `${r.max_days} hari` : '-'),
    },
    {
        key: 'is_active',
        label: 'Aktif',
        render: (r) => (
            <Badge color={r.is_active ? 'green' : 'gray'} variant="light">
                {r.is_active ? 'Aktif' : 'Nonaktif'}
            </Badge>
        ),
    },
];

export default function LeaveTypes({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { store: string };
}) {
    const [editing, setEditing] = useState<Row | 'new' | null>(null);

    return (
        <>
            <Head title="Jenis Cuti" />
            <PageHeader
                title="Jenis Cuti"
                description="Jenis cuti dan izin beserta aturannya."
                breadcrumbs={[
                    { label: 'Pengaturan SDM' },
                    { label: 'Jenis Cuti' },
                ]}
                actions={
                    <Button onClick={() => setEditing('new')}>Tambah</Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari jenis cuti…"
                emptyText="Belum ada jenis cuti."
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
                                confirm={`Hapus jenis cuti ${r.name}?`}
                            />
                        )}
                    </>
                )}
            />
            {editing && (
                <LeaveTypeModal
                    key={editing === 'new' ? 'new' : editing.id}
                    row={editing === 'new' ? null : editing}
                    storeUrl={urls.store}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
