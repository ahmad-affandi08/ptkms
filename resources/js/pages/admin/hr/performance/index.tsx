import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    DateField,
    PageHeader,
    StatusBadge,
    TextField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated, StatusMap } from '@/admin/lib/types';
import { MasterModal } from '../_parts/MasterModal';

type Row = {
    id: number;
    name: string;
    period: string;
    status: 'open' | 'closed';
    total: number;
    done: number;
    average: number | null;
    show_url: string;
    close_url: string | null;
};

const STATUS: StatusMap = {
    open: { label: 'Berjalan', color: 'blue' },
    closed: { label: 'Ditutup', color: 'gray' },
};

function NewCycle({
    storeUrl,
    onClose,
}: {
    storeUrl: string;
    onClose: () => void;
}) {
    const form = useForm({ name: '', period_start: '', period_end: '' });

    return (
        <MasterModal
            title="Buka siklus penilaian"
            submitLabel="Buka siklus"
            processing={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(storeUrl, { onSuccess: onClose })}
        >
            <TextField
                form={form}
                name="name"
                label="Nama siklus"
                required
                placeholder="Semester II 2026"
            />
            <DateField
                form={form}
                name="period_start"
                label="Awal periode yang dinilai"
                required
            />
            <DateField
                form={form}
                name="period_end"
                label="Akhir periode yang dinilai"
                required
            />
            <Text size="sm" c="dimmed">
                Setiap karyawan aktif mendapat lembar penilaian yang diisi
                atasan langsungnya. Atasan diberi tahu lewat aplikasi. Karyawan
                tanpa atasan diisi oleh pemegang izin kinerja.
            </Text>
        </MasterModal>
    );
}

export default function Cycles({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { store: string };
}) {
    const [opening, setOpening] = useState(false);
    const columns: Column<Row>[] = [
        {
            key: 'name',
            label: 'Siklus',
            render: (r) => (
                <div>
                    <Text size="sm" fw={500} component={Link} href={r.show_url}>
                        {r.name}
                    </Text>
                    <Text size="xs" c="dimmed">
                        {r.period}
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
            key: 'done',
            label: 'Sudah dinilai',
            render: (r) => (
                <Text size="sm">
                    {r.done} dari {r.total}
                </Text>
            ),
        },
        {
            key: 'average',
            label: 'Rata-rata',
            render: (r) => (
                <Text size="sm">
                    {r.average !== null ? r.average.toFixed(2) : '–'}
                </Text>
            ),
        },
    ];

    return (
        <>
            <Head title="Penilaian Kinerja" />
            <PageHeader
                title="Penilaian Kinerja"
                description="Buka siklus, pantau siapa yang sudah dinilai, lalu tutup. Atasan mengisi dari aplikasi mobile; karyawan membaca hasilnya di sana."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Penilaian Kinerja' }]}
                actions={
                    <Button onClick={() => setOpening(true)}>
                        Buka siklus
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari siklus…"
                emptyText="Belum ada siklus penilaian."
                rowActions={(r) => (
                    <>
                        <Button
                            component={Link}
                            href={r.show_url}
                            size="compact-sm"
                            variant="default"
                        >
                            Lihat
                        </Button>
                        {r.close_url && (
                            <ActionButton
                                label="Tutup siklus"
                                url={r.close_url}
                                icon="lock"
                                iconOnly
                                confirm="Tutup siklus ini? Lembar yang belum diisi tidak bisa diisi lagi."
                            />
                        )}
                    </>
                )}
            />
            {opening && (
                <NewCycle
                    storeUrl={urls.store}
                    onClose={() => setOpening(false)}
                />
            )}
        </>
    );
}
