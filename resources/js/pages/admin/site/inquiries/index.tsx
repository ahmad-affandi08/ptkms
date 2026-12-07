import { Head } from '@inertiajs/react';
import { Anchor, Text } from '@mantine/core';
import {
    ActionButton,
    DataTable,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import { formatAgo } from '@/admin/lib/format';
import type { Paginated } from '@/admin/lib/types';
import { STATUS } from '@/pages/admin/site/_shared/parts';

type Row = {
    id: number;
    url: string;
    delete_url: string;
    created_at: string;
    name: string;
    institution: string | null;
    topic: string;
    product: string | null;
    phone: string | null;
    wa_url: string | null;
    email: string;
    status: string;
};

export default function Index({
    table,
    filterOptions,
}: {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string> };
}) {
    const columns: Column<Row>[] = [
        {
            key: 'name',
            label: 'Nama',
            render: (r) => (
                <div>
                    <Text fw={600} size="sm">
                        {r.name}
                    </Text>
                    {r.institution && (
                        <Text size="xs" c="dimmed">
                            {r.institution}
                        </Text>
                    )}
                </div>
            ),
        },
        {
            key: 'created_at',
            label: 'Masuk',
            sortable: true,
            render: (r) => formatAgo(r.created_at),
        },
        { key: 'topic', label: 'Keperluan', hideOnMobile: true },
        { key: 'product', label: 'Produk', hideOnMobile: true },
        {
            key: 'phone',
            label: 'WA',
            hideOnMobile: true,
            render: (r) =>
                r.wa_url ? (
                    <Anchor
                        href={r.wa_url}
                        target="_blank"
                        rel="noreferrer"
                        size="sm"
                    >
                        {r.phone}
                    </Anchor>
                ) : (
                    '-'
                ),
        },
        { key: 'email', label: 'Email', hideOnMobile: true },
        {
            key: 'status',
            label: 'Status',
            render: (r) => <StatusBadge value={r.status} map={STATUS} />,
        },
    ];

    return (
        <>
            <Head title="Pesan Masuk" />
            <PageHeader
                title="Pesan Masuk"
                description="Pesan dari formulir kontak di situs."
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'status',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.status,
                    },
                ]}
                rowActions={(r) => (
                    <ActionButton
                        label="Hapus"
                        url={r.delete_url}
                        method="delete"
                        iconOnly
                        icon="trash"
                        confirm="Hapus pesan ini?"
                    />
                )}
                searchPlaceholder="Cari nama, instansi, email, atau isi pesan…"
                emptyText="Belum ada pesan masuk."
            />
        </>
    );
}
