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
    clock_in: string | null;
    clock_out: string | null;
    reason: string;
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
    { key: 'clock_in', label: 'Masuk' },
    { key: 'clock_out', label: 'Pulang' },
    { key: 'reason', label: 'Alasan' },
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

export default function AttendanceCorrections({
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
            <Head title="Koreksi Absen" />
            <PageHeader
                title="Koreksi Absen"
                description="Perbaikan catatan absen yang terlewat atau salah, dengan alasan dan persetujuan."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Koreksi Absen' }]}
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Ajukan koreksi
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
                        approveConfirm="Setujui koreksi ini? Catatan absensi akan diperbarui."
                    />
                )}
                searchPlaceholder="Cari karyawan atau alasan…"
                emptyText="Belum ada pengajuan koreksi."
            />
        </>
    );
}
