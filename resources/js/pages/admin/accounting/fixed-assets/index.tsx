import { Head, Link } from '@inertiajs/react';
import { Button, SimpleGrid, Text } from '@mantine/core';
import {
    DataTable,
    DateText,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated, StatusMap } from '@/admin/lib/types';

type Row = {
    id: number;
    code: string;
    name: string;
    category: string;
    acquired_on: string;
    cost: number;
    accumulated: number;
    book_value: number;
    status: string;
    url: string;
};

const STATUS: StatusMap = {
    active: { label: 'Aktif', color: 'green' },
    disposed: { label: 'Dilepas', color: 'gray' },
};

const columns: Column<Row>[] = [
    {
        key: 'name',
        label: 'Aset',
        sortable: true,
        render: (r) => (
            <div>
                <Text component={Link} href={r.url} fw={600} size="sm">
                    {r.name}
                </Text>
                <Text size="xs" c="dimmed">
                    {r.code} · {r.category}
                </Text>
            </div>
        ),
    },
    {
        key: 'acquired_on',
        label: 'Diperoleh',
        sortable: true,
        hideOnMobile: true,
        render: (r) => <DateText value={r.acquired_on} />,
    },
    {
        key: 'cost',
        label: 'Harga perolehan',
        align: 'right',
        sortable: true,
        render: (r) => <Money value={r.cost} />,
    },
    {
        key: 'accumulated',
        label: 'Akumulasi',
        align: 'right',
        hideOnMobile: true,
        render: (r) => <Money value={r.accumulated} />,
    },
    {
        key: 'book_value',
        label: 'Nilai buku',
        align: 'right',
        render: (r) => <Money value={r.book_value} />,
    },
    {
        key: 'status',
        label: 'Status',
        hideOnMobile: true,
        render: (r) => <StatusBadge value={r.status} map={STATUS} />,
    },
];

export default function FixedAssetsIndex({
    table,
    totals,
    filterOptions,
    can_manage,
    urls,
}: {
    table: Paginated<Row>;
    totals: { cost: number; accumulated: number; book_value: number };
    filterOptions: {
        status: Record<string, string>;
        category: Record<string, string>;
    };
    can_manage: boolean;
    urls: { create: string; depreciation: string };
}) {
    return (
        <>
            <Head title="Aset Tetap" />
            <PageHeader
                title="Aset Tetap"
                description="Daftar aset, nilai buku, dan penyusutan garis lurus bulanan."
                actions={
                    <>
                        <Button
                            component={Link}
                            href={urls.depreciation}
                            variant="default"
                        >
                            Penyusutan bulanan
                        </Button>
                        {can_manage && (
                            <Button component={Link} href={urls.create}>
                                Tambah aset
                            </Button>
                        )}
                    </>
                }
            />
            <Section title="Aset aktif">
                <SimpleGrid cols={{ base: 1, sm: 3 }}>
                    {[
                        ['Harga perolehan', totals.cost],
                        ['Akumulasi penyusutan', totals.accumulated],
                        ['Nilai buku', totals.book_value],
                    ].map(([label, value]) => (
                        <div key={label as string}>
                            <Text size="xs" c="dimmed" tt="uppercase" fw={600}>
                                {label}
                            </Text>
                            <Text size="lg" fw={700} className="tnum">
                                <Money value={value as number} />
                            </Text>
                        </div>
                    ))}
                </SimpleGrid>
            </Section>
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
                    {
                        name: 'category',
                        label: 'Kategori',
                        type: 'select',
                        options: filterOptions.category,
                    },
                ]}
                emptyText="Belum ada aset tetap."
                searchPlaceholder="Cari kode, nama, nomor seri, atau lokasi…"
            />
        </>
    );
}
