import { Head, useForm } from '@inertiajs/react';
import { Badge, Button, Group, Stack, Text } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    DateField,
    DateText,
    PageHeader,
    RowButton,
    SwitchField,
    TextField,
    TextareaField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { MasterModal } from '../_parts/MasterModal';

type Row = {
    id: number;
    title: string;
    body: string;
    pinned: boolean;
    expires_on: string | null;
    created_at: string;
    expired: boolean;
    update_url: string;
    destroy_url: string;
};

function AnnouncementModal({
    row,
    storeUrl,
    onClose,
}: {
    row: Row | null;
    storeUrl: string;
    onClose: () => void;
}) {
    const form = useForm({
        title: row?.title ?? '',
        body: row?.body ?? '',
        pinned: row?.pinned ?? false,
        expires_on: row?.expires_on ?? '',
        notify: true,
    });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <MasterModal
            title={row ? 'Ubah pengumuman' : 'Tulis pengumuman'}
            submitLabel={row ? 'Simpan' : 'Terbitkan'}
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                row ? form.put(row.update_url, done) : form.post(storeUrl, done)
            }
        >
            <TextField
                form={form}
                name="title"
                label="Judul"
                required
                maxLength={150}
            />
            <TextareaField
                form={form}
                name="body"
                label="Isi pengumuman"
                required
                minRows={6}
                autosize
                maxLength={5000}
                description="Teks biasa; baris baru dipertahankan."
            />
            <Stack gap="sm">
                <SwitchField
                    form={form}
                    name="pinned"
                    label="Sematkan di paling atas"
                />
                <DateField
                    form={form}
                    name="expires_on"
                    label="Tampil sampai (opsional)"
                    description="Kosong = tampil terus sampai dihapus."
                />
                {!row && (
                    <SwitchField
                        form={form}
                        name="notify"
                        label="Beri tahu semua pengguna sekarang"
                        description="Masuk ke notifikasi dan, bagi yang sudah mengaktifkannya, ke HP."
                    />
                )}
            </Stack>
        </MasterModal>
    );
}

export default function Announcements({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { store: string };
}) {
    const [mode, setMode] = useState<Row | 'new' | null>(null);
    const columns: Column<Row>[] = [
        {
            key: 'title',
            label: 'Pengumuman',
            sortable: true,
            render: (r) => (
                <div>
                    <Group gap={6}>
                        <Text size="sm" fw={500}>
                            {r.title}
                        </Text>
                        {r.pinned && <Badge color="red">Disematkan</Badge>}
                        {r.expired && <Badge color="gray">Berakhir</Badge>}
                    </Group>
                    <Text size="xs" c="dimmed" lineClamp={2}>
                        {r.body}
                    </Text>
                </div>
            ),
        },
        {
            key: 'created_at',
            label: 'Terbit',
            render: (r) => <DateText value={r.created_at} />,
        },
        {
            key: 'expires_on',
            label: 'Sampai',
            render: (r) =>
                r.expires_on ? (
                    <DateText value={r.expires_on} />
                ) : (
                    <Text size="sm" c="dimmed">
                        Terus
                    </Text>
                ),
        },
    ];

    return (
        <>
            <Head title="Pengumuman" />
            <PageHeader
                title="Pengumuman"
                description="Kabar untuk seluruh karyawan; muncul di Beranda aplikasi mobile dan bisa dikirim sebagai notifikasi."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Pengumuman' }]}
                actions={<Button onClick={() => setMode('new')}>Tulis</Button>}
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari pengumuman…"
                emptyText="Belum ada pengumuman."
                rowActions={(r) => (
                    <>
                        <RowButton label="Ubah" onClick={() => setMode(r)} />
                        <ActionButton
                            label="Hapus"
                            url={r.destroy_url}
                            method="delete"
                            iconOnly
                            icon="trash"
                            confirm={`Hapus pengumuman "${r.title}"?`}
                        />
                    </>
                )}
            />
            {mode && (
                <AnnouncementModal
                    key={mode === 'new' ? 'new' : mode.id}
                    row={mode === 'new' ? null : mode}
                    storeUrl={urls.store}
                    onClose={() => setMode(null)}
                />
            )}
        </>
    );
}
