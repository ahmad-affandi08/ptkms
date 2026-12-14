import { Head, Link, useForm } from '@inertiajs/react';
import { Badge, Button, Group, Text } from '@mantine/core';
import { DataTable, PageHeader, Section, TextField } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    title: string;
    category: string;
    platform: string;
    is_published: boolean;
    yes: number;
    no: number;
    url: string;
};

const columns: Column<Row>[] = [
    { key: 'title', label: 'Judul', sortable: true },
    { key: 'category', label: 'Kategori', hideOnMobile: true },
    { key: 'platform', label: 'Tampil di', hideOnMobile: true },
    {
        key: 'yes',
        label: 'Membantu / tidak',
        render: (r) => (
            <Text size="sm">
                {r.yes} /{' '}
                <Text
                    component="span"
                    size="sm"
                    c={r.no > r.yes ? 'red.8' : undefined}
                >
                    {r.no}
                </Text>
            </Text>
        ),
    },
    {
        key: 'is_published',
        label: 'Status',
        render: (r) => (
            <Badge color={r.is_published ? 'green' : 'gray'} variant="light">
                {r.is_published ? 'Terbit' : 'Disembunyikan'}
            </Badge>
        ),
    },
];

export default function HelpManage({
    table,
    filterOptions,
    whatsapp,
    effective_whatsapp,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        category: Record<string, string>;
        platform: Record<string, string>;
    };
    whatsapp: string;
    effective_whatsapp: string | null;
    urls: { index: string; create: string; settings: string };
}) {
    const form = useForm({ whatsapp });

    return (
        <>
            <Head title="Kelola artikel panduan" />
            <PageHeader
                title="Kelola artikel panduan"
                description="Perubahan langsung tampil di back office dan aplikasi HP. Angka “tidak” yang tinggi berarti artikelnya perlu ditulis ulang."
                breadcrumbs={[
                    { label: 'Pusat Bantuan', url: urls.index },
                    { label: 'Kelola' },
                ]}
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah artikel
                    </Button>
                }
            />
            <Section title="Tombol Tanya admin">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(urls.settings, { preserveScroll: true });
                    }}
                >
                    <Group align="flex-end" gap="sm">
                        <TextField
                            form={form}
                            name="whatsapp"
                            label="Nomor WhatsApp admin"
                            placeholder="0812 3456 7890"
                            type="tel"
                            w={260}
                        />
                        <Button type="submit" loading={form.processing}>
                            Simpan nomor
                        </Button>
                    </Group>
                    <Text size="xs" c="dimmed" mt="xs">
                        Kosong: memakai nomor WhatsApp perusahaan di Pengaturan
                        Situs
                        {effective_whatsapp
                            ? ` (saat ini +${effective_whatsapp})`
                            : ' (belum diisi, tombol disembunyikan)'}
                        .
                    </Text>
                </form>
            </Section>
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'category',
                        label: 'Kategori',
                        type: 'select',
                        options: filterOptions.category,
                    },
                    {
                        name: 'platform',
                        label: 'Tampil di',
                        type: 'select',
                        options: filterOptions.platform,
                    },
                ]}
                emptyText="Belum ada artikel."
                searchPlaceholder="Cari judul…"
            />
        </>
    );
}
