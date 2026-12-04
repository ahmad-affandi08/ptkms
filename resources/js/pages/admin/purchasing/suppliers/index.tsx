import { Head, Link } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import { DataTable, Money, PageHeader, StatusBadge } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated, StatusMap } from '@/admin/lib/types';

type Row = {
    id: number;
    code: string;
    name: string;
    contact: string;
    terms: number;
    outstanding: number | null;
    is_active: boolean;
    url: string | null;
};

const ACTIVE: StatusMap = {
    true: { label: 'Aktif', color: 'green' },
    false: { label: 'Nonaktif', color: 'gray' },
};

export default function SuppliersIndex({
    table,
    filterOptions,
    show_debt,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { active: Record<string, string> };
    show_debt: boolean;
    urls: { create: string | null };
}) {
    const columns: Column<Row>[] = [
        { key: 'code', label: 'Kode', sortable: true },
        {
            key: 'name',
            label: 'Pemasok',
            sortable: true,
            render: (r) => (
                <div>
                    <Text size="sm" fw={600}>
                        {r.name}
                    </Text>
                    {r.contact && (
                        <Text size="xs" c="dimmed">
                            {r.contact}
                        </Text>
                    )}
                </div>
            ),
        },
        {
            key: 'terms',
            label: 'Termin',
            hideOnMobile: true,
            render: (r) => `${r.terms} hari`,
        },
        ...(show_debt
            ? [
                  {
                      key: 'outstanding',
                      label: 'Utang',
                      align: 'right' as const,
                      render: (r: Row) =>
                          (r.outstanding ?? 0) > 0 ? (
                              <Money value={r.outstanding} />
                          ) : (
                              '-'
                          ),
                  },
              ]
            : []),
        {
            key: 'is_active',
            label: 'Status',
            hideOnMobile: true,
            render: (r) => (
                <StatusBadge value={String(r.is_active)} map={ACTIVE} />
            ),
        },
    ];

    return (
        <>
            <Head title="Pemasok" />
            <PageHeader
                title="Pemasok"
                description="Daftar pemasok barang dan jasa."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Tambah pemasok
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                rowUrl={(r) => r.url}
                filters={[
                    {
                        name: 'active',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.active,
                    },
                ]}
                emptyText="Belum ada pemasok."
                searchPlaceholder="Cari kode, nama, kontak, atau telepon…"
            />
        </>
    );
}
