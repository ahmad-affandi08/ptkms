import { Head, Link } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import {
    DataTable,
    DateText,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { Decisions, REQUEST_STATUS } from '../_parts/status';

type Row = {
    id: number;
    date: string;
    employee: string;
    time: string;
    reason: string;
    hours: number;
    day_label: string;
    weighted_hours: number;
    status: string;
    note: string | null;
    approve_url: string | null;
    reject_url: string | null;
    cancel_url: string | null;
};

const columns: Column<Row>[] = [
    {
        key: 'date',
        label: 'Tanggal',
        sortable: true,
        render: (r) => <DateText value={r.date} />,
    },
    { key: 'employee', label: 'Karyawan' },
    {
        key: 'time',
        label: 'Jam',
        render: (r) => (
            <div>
                <Text size="sm">{r.time}</Text>
                <Text size="xs" c="dimmed">
                    {r.reason}
                </Text>
            </div>
        ),
    },
    {
        key: 'hours',
        label: 'Jam lembur',
        sortable: true,
        render: (r) => (
            <div>
                <Text size="sm">{r.hours}</Text>
                <Text size="xs" c="dimmed">
                    {r.day_label} · setara {r.weighted_hours} jam
                </Text>
            </div>
        ),
    },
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

export default function OvertimeRequests({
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
            <Head title="Lembur" />
            <PageHeader
                title="Lembur"
                description="Pengajuan lembur (PP 35/2021: hari kerja paling banyak 4 jam sehari dan 18 jam seminggu; hari libur 11 jam sehari)."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Lembur' }]}
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Ajukan lembur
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
                    <Decisions row={r} approveConfirm="Setujui lembur ini?" />
                )}
                searchPlaceholder="Cari karyawan atau pekerjaan…"
                emptyText="Belum ada pengajuan lembur."
            />
        </>
    );
}
