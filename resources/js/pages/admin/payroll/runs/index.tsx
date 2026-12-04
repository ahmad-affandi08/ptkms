import { Head } from '@inertiajs/react';
import {
    ActionButton,
    DataTable,
    Money,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { RUN_STATUS } from './shared';

type Row = {
    id: number;
    period: string;
    title: string;
    status: string;
    employee_count: number;
    total_gross: number;
    total_pph21: number;
    total_net: number;
    creator: string | null;
    url: string;
};

const columns: Column<Row>[] = [
    { key: 'period', label: 'Periode' },
    { key: 'title', label: 'Judul', hideOnMobile: true },
    {
        key: 'status',
        label: 'Status',
        render: (r) => <StatusBadge value={r.status} map={RUN_STATUS} />,
    },
    {
        key: 'employee_count',
        label: 'Karyawan',
        align: 'right',
        hideOnMobile: true,
    },
    {
        key: 'total_gross',
        label: 'Penghasilan tunai',
        align: 'right',
        hideOnMobile: true,
        render: (r) => <Money value={r.total_gross} />,
    },
    {
        key: 'total_pph21',
        label: 'PPh 21',
        align: 'right',
        hideOnMobile: true,
        render: (r) => <Money value={r.total_pph21} />,
    },
    {
        key: 'total_net',
        label: 'Gaji bersih',
        align: 'right',
        render: (r) => <Money value={r.total_net} />,
    },
    { key: 'creator', label: 'Dibuat oleh', hideOnMobile: true },
];

export default function PayrollRunsIndex({
    table,
    filterOptions,
    months,
    defaults,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        status: Record<string, string>;
        year: Record<string, string>;
    };
    months: Record<string, string>;
    defaults: { year: number; month: string };
    urls: { store: string | null };
}) {
    return (
        <>
            <Head title="Periode Gaji" />
            <PageHeader
                title="Periode Gaji"
                description="Satu periode per bulan: dihitung oleh SDM, disetujui Keuangan atau Direktur, lalu ditandai dibayar."
                actions={
                    urls.store && (
                        <ActionButton
                            label="Buat periode"
                            url={urls.store}
                            icon="plus"
                            variant="filled"
                            modalTitle="Buat periode gaji"
                            fields={[
                                {
                                    name: 'year',
                                    label: 'Tahun',
                                    type: 'number',
                                    required: true,
                                    defaultValue: defaults.year,
                                },
                                {
                                    name: 'month',
                                    label: 'Bulan',
                                    type: 'select',
                                    options: months,
                                    required: true,
                                    defaultValue: defaults.month,
                                },
                                {
                                    name: 'title',
                                    label: 'Judul (opsional)',
                                    description:
                                        'Kosongkan untuk memakai "Gaji Bulan Tahun".',
                                },
                            ]}
                        />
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
                    {
                        name: 'year',
                        label: 'Tahun',
                        type: 'select',
                        options: filterOptions.year,
                    },
                ]}
                emptyText="Belum ada periode gaji."
                searchPlaceholder="Cari judul periode…"
            />
        </>
    );
}
