import { Head, Link } from '@inertiajs/react';
import { Anchor, Button, Text } from '@mantine/core';
import { DataTable, PageHeader, StatusBadge } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { Decisions, REQUEST_STATUS } from '../_parts/status';

type Row = {
    id: number;
    employee: string;
    type: string;
    reason: string | null;
    period: string;
    start_date: string;
    days: number;
    status: string;
    note: string | null;
    url: string;
    approve_url: string | null;
    reject_url: string | null;
    cancel_url: string | null;
};

const columns: Column<Row>[] = [
    {
        key: 'employee',
        label: 'Karyawan',
        render: (r) => (
            <Anchor
                component={Link}
                href={r.url}
                fw={600}
                c="inherit"
                underline="hover"
            >
                {r.employee}
            </Anchor>
        ),
    },
    {
        key: 'type',
        label: 'Jenis',
        render: (r) => (
            <div>
                <Text size="sm">{r.type}</Text>
                {r.reason && (
                    <Text size="xs" c="dimmed">
                        {r.reason}
                    </Text>
                )}
            </div>
        ),
    },
    { key: 'period', label: 'Tanggal', sortable: true },
    { key: 'days', label: 'Hari', sortable: true, align: 'right' },
    {
        key: 'status',
        label: 'Status',
        render: (r) => (
            <div>
                <StatusBadge value={r.status} map={REQUEST_STATUS} />
                {r.note && (
                    <Text size="xs" c="dimmed" mt={2}>
                        {r.note}
                    </Text>
                )}
            </div>
        ),
    },
];

export default function LeaveRequests({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string> };
    urls: { create: string | null };
}) {
    return (
        <>
            <Head title="Cuti & Izin" />
            <PageHeader
                title="Cuti & Izin"
                description="Pengajuan cuti dan izin: atasan menyetujui lebih dulu, lalu SDM."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Cuti & Izin' }]}
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Ajukan cuti / izin
                        </Button>
                    )
                }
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
                    <Decisions
                        row={r}
                        approveFields={[
                            { name: 'note', label: 'Catatan (opsional)' },
                        ]}
                    />
                )}
                searchPlaceholder="Cari karyawan atau jenis…"
                emptyText="Belum ada pengajuan."
            />
        </>
    );
}
