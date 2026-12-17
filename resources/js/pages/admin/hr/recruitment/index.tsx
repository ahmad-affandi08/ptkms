import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    NumberField,
    PageHeader,
    SelectField,
    StatusBadge,
    TextField,
    TextareaField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated, StatusMap } from '@/admin/lib/types';
import { MasterModal } from '../_parts/MasterModal';

type Row = {
    id: number;
    title: string;
    department_id: number | null;
    department: string | null;
    supervisor_id: number | null;
    supervisor: string | null;
    headcount: number;
    description: string | null;
    status: 'open' | 'closed';
    candidates: number;
    active: number;
    candidates_url: string;
    update_url: string;
    toggle_url: string;
};

type Option = { value: string; label: string };

const STATUS: StatusMap = {
    open: { label: 'Dibuka', color: 'green' },
    closed: { label: 'Ditutup', color: 'gray' },
};

function OpeningModal({
    row,
    storeUrl,
    departments,
    supervisors,
    onClose,
}: {
    row: Row | null;
    storeUrl: string;
    departments: Option[];
    supervisors: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        title: row?.title ?? '',
        department_id: row?.department_id ? String(row.department_id) : '',
        supervisor_id: row?.supervisor_id ? String(row.supervisor_id) : '',
        headcount: row?.headcount ?? 1,
        description: row?.description ?? '',
    });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <MasterModal
            title={row ? 'Ubah lowongan' : 'Buka lowongan'}
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                row ? form.put(row.update_url, done) : form.post(storeUrl, done)
            }
        >
            <TextField
                form={form}
                name="title"
                label="Nama posisi"
                required
                maxLength={150}
            />
            <SelectField
                form={form}
                name="department_id"
                label="Departemen"
                options={departments}
                clearable
            />
            <SelectField
                form={form}
                name="supervisor_id"
                label="Atasan langsung"
                description="Menjadi atasan karyawan yang diterima dari lowongan ini."
                options={supervisors}
                clearable
            />
            <NumberField
                form={form}
                name="headcount"
                label="Jumlah dibutuhkan"
                required
                min={1}
                max={50}
            />
            <TextareaField
                form={form}
                name="description"
                label="Deskripsi dan syarat"
                minRows={4}
                autosize
            />
        </MasterModal>
    );
}

export default function Recruitment({
    table,
    departments,
    supervisors,
    urls,
}: {
    table: Paginated<Row>;
    departments: Option[];
    supervisors: Option[];
    urls: { store: string };
}) {
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const columns: Column<Row>[] = [
        {
            key: 'title',
            label: 'Posisi',
            sortable: true,
            render: (r) => (
                <div>
                    <Text
                        size="sm"
                        fw={500}
                        component={Link}
                        href={r.candidates_url}
                    >
                        {r.title}
                    </Text>
                    <Text size="xs" c="dimmed">
                        {[
                            r.department,
                            `butuh ${r.headcount} orang`,
                            r.supervisor && `atasan ${r.supervisor}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </Text>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) => <StatusBadge value={r.status} map={STATUS} />,
        },
        {
            key: 'candidates',
            label: 'Kandidat',
            render: (r) => (
                <Text size="sm">
                    {r.active} berjalan dari {r.candidates}
                </Text>
            ),
        },
    ];

    return (
        <>
            <Head title="Rekrutmen" />
            <PageHeader
                title="Rekrutmen"
                description="Lowongan dan kandidat per tahap. Kandidat yang diterima otomatis menjadi data karyawan dengan daftar onboarding."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Rekrutmen' }]}
                actions={
                    <Button onClick={() => setEditing('new')}>
                        Buka lowongan
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari posisi…"
                emptyText="Belum ada lowongan."
                rowActions={(r) => (
                    <>
                        <Button
                            component={Link}
                            href={r.candidates_url}
                            size="compact-sm"
                            variant="default"
                        >
                            Kandidat
                        </Button>
                        <Button
                            size="compact-sm"
                            variant="default"
                            onClick={() => setEditing(r)}
                        >
                            Ubah
                        </Button>
                        <ActionButton
                            label={r.status === 'open' ? 'Tutup' : 'Buka lagi'}
                            url={r.toggle_url}
                            confirm={
                                r.status === 'open'
                                    ? 'Tutup lowongan ini? Kandidat baru tidak bisa ditambahkan.'
                                    : undefined
                            }
                        />
                    </>
                )}
            />
            {editing && (
                <OpeningModal
                    row={editing === 'new' ? null : editing}
                    storeUrl={urls.store}
                    departments={departments}
                    supervisors={supervisors}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
