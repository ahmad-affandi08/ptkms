import { Head, Link } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import {
    ActionButton,
    DataTable,
    DateText,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { REPORT_STATUS } from '../parts/types';

type Row = {
    id: number;
    dispatch_no: string;
    opened_at: string;
    customer_name: string;
    device: string;
    technician: string | null;
    status: string;
    url: string;
    assign_url: string | null;
    progress_url: string | null;
    reopen_url: string | null;
    pdf_url: string;
    action_taken: string | null;
};

const columns: Column<Row>[] = [
    {
        key: 'customer_name',
        label: 'Pelanggan',
        sortable: true,
        render: (r) => (
            <div>
                <Text fw={600} size="sm">
                    {r.customer_name}
                </Text>
                <Text size="xs" c="dimmed">
                    {r.device}
                </Text>
            </div>
        ),
    },
    {
        key: 'dispatch_no',
        label: 'No. dispatch',
        sortable: true,
        hideOnMobile: true,
    },
    {
        key: 'opened_at',
        label: 'Tanggal',
        sortable: true,
        hideOnMobile: true,
        render: (r) => <DateText value={r.opened_at} />,
    },
    {
        key: 'technician',
        label: 'Teknisi',
        hideOnMobile: true,
        render: (r) =>
            r.technician ?? (
                <Text size="sm" c="dimmed">
                    Belum ditugaskan
                </Text>
            ),
    },
    {
        key: 'status',
        label: 'Status',
        sortable: true,
        render: (r) => <StatusBadge value={r.status} map={REPORT_STATUS} />,
    },
];

export default function Index({
    table,
    filterOptions,
    technicians,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        status: Record<string, string>;
        technician: Record<string, string>;
    };
    technicians: Record<string, string>;
    urls: { create: string | null; recap: string | null };
}) {
    const hasTechnicians = Object.keys(filterOptions.technician).length > 0;

    return (
        <>
            <Head title="Laporan Servis" />
            <PageHeader
                title="Laporan Servis"
                description="Dispatch servis alat dan hasil pekerjaan teknisi."
                breadcrumbs={[{ label: 'Servis' }, { label: 'Laporan Servis' }]}
                actions={
                    <div className="flex flex-wrap gap-2">
                        {urls.recap && (
                            <Button
                                component={Link}
                                href={urls.recap}
                                variant="default"
                            >
                                Rekap per teknisi
                            </Button>
                        )}
                        {urls.create && (
                            <Button component={Link} href={urls.create}>
                                Tambah laporan
                            </Button>
                        )}
                    </div>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari no. dispatch, pelanggan, alat…"
                emptyText="Belum ada laporan servis."
                filters={[
                    {
                        name: 'status',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.status,
                    },
                    {
                        name: 'opened',
                        label: 'Tanggal dispatch',
                        type: 'date-range',
                    },
                    ...(hasTechnicians
                        ? [
                              {
                                  name: 'technician_id',
                                  label: 'Teknisi',
                                  type: 'select' as const,
                                  options: filterOptions.technician,
                              },
                          ]
                        : []),
                ]}
                rowActions={(r) => (
                    <div className="flex justify-end gap-1">
                        {r.assign_url && (
                            <ActionButton
                                label="Tugaskan"
                                iconOnly
                                icon="user-plus"
                                url={r.assign_url}
                                fields={[
                                    {
                                        name: 'technician_id',
                                        label: 'Teknisi',
                                        type: 'select',
                                        options: technicians,
                                        required: true,
                                    },
                                ]}
                            />
                        )}
                        {r.progress_url && (
                            <ActionButton
                                label="Update status"
                                iconOnly
                                icon="refresh"
                                url={r.progress_url}
                                fields={[
                                    {
                                        name: 'status',
                                        label: 'Status',
                                        type: 'select',
                                        options: {
                                            progress: 'Dikerjakan',
                                            done: 'Selesai',
                                        },
                                        required: true,
                                    },
                                    {
                                        name: 'job_summary',
                                        label: 'Ringkasan pekerjaan',
                                        type: 'textarea',
                                        required: true,
                                    },
                                    {
                                        name: 'action_taken',
                                        label: 'Tindakan',
                                        type: 'textarea',
                                        required: true,
                                        defaultValue: r.action_taken ?? '',
                                    },
                                ]}
                            />
                        )}
                        {r.reopen_url && (
                            <ActionButton
                                label="Buka kembali"
                                iconOnly
                                icon="lock-open"
                                color="orange"
                                url={r.reopen_url}
                                confirm="Laporan akan kembali ke status Dikerjakan dan bisa diubah lagi. Alasannya dicatat di riwayat."
                                fields={[
                                    {
                                        name: 'note',
                                        label: 'Alasan membuka kembali',
                                        type: 'textarea',
                                        required: true,
                                    },
                                ]}
                            />
                        )}
                        <ActionButton
                            label="Cetak PDF"
                            iconOnly
                            icon="printer"
                            method="get"
                            newTab
                            url={r.pdf_url}
                        />
                    </div>
                )}
            />
        </>
    );
}
