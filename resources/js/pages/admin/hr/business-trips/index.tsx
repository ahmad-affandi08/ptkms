import { Head, Link } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import {
    DataTable,
    DateText,
    Money,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { TRIP_STATUS } from '../_parts/status';

type Row = {
    id: number;
    number: string | null;
    url: string;
    employee: string;
    destination: string;
    depart_on: string;
    return_on: string;
    total: number;
    status: string;
    waiting_for: string | null;
};

const columns: Column<Row>[] = [
    {
        key: 'employee',
        label: 'Pemohon',
        render: (r) => (
            <div>
                <Text size="sm" fw={600}>
                    {r.employee}
                </Text>
                <Text size="xs" c="dimmed">
                    {r.number ?? 'Draf'}
                </Text>
            </div>
        ),
    },
    { key: 'destination', label: 'Tujuan' },
    {
        key: 'depart_on',
        label: 'Tanggal',
        sortable: true,
        render: (r) => (
            <span className="whitespace-nowrap">
                <DateText value={r.depart_on} /> –{' '}
                <DateText value={r.return_on} />
            </span>
        ),
    },
    {
        key: 'total_advance',
        label: 'Uang muka',
        align: 'right',
        sortable: true,
        render: (r) => <Money value={r.total} />,
    },
    {
        key: 'status',
        label: 'Status',
        render: (r) => (
            <div>
                <StatusBadge value={r.status} map={TRIP_STATUS} />
                {r.waiting_for && (
                    <Text size="xs" c="dimmed" mt={2}>
                        Menunggu {r.waiting_for}
                    </Text>
                )}
            </div>
        ),
    },
];

export default function BusinessTrips({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        status: Record<string, string>;
        scope: Record<string, string>;
    };
    urls: { create: string | null };
}) {
    return (
        <>
            <Head title="Perjalanan Dinas" />
            <PageHeader
                title="Perjalanan Dinas"
                description="Pengajuan perjalanan dinas dan uang muka, dengan persetujuan atasan."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Perjalanan Dinas' }]}
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Ajukan perjalanan
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'scope',
                        label: 'Tampilkan',
                        type: 'select',
                        options: filterOptions.scope,
                    },
                    {
                        name: 'status',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.status,
                    },
                ]}
                searchPlaceholder="Cari nomor, nama, kota, atau customer…"
                emptyText="Belum ada pengajuan perjalanan dinas."
            />
        </>
    );
}
