import { Head } from '@inertiajs/react';
import { Badge, Group, Text, Tooltip } from '@mantine/core';
import { DataTable, Money, PageHeader, RowButton } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    employee_no: string | null;
    full_name: string;
    department: string | null;
    filled: boolean;
    base_salary: string | null;
    allowances: number | null;
    tax_status: string | null;
    bpjs: string[];
    url: string | null;
};

const BPJS: Record<string, string> = {
    kes: 'Kesehatan',
    jht: 'Jaminan Hari Tua',
    jp: 'Jaminan Pensiun',
    jkk: 'Jaminan Kecelakaan Kerja',
    jkm: 'Jaminan Kematian',
};

function BpjsBadges({ active }: { active: string[] }) {
    return (
        <Group gap={4}>
            {Object.entries(BPJS).map(([key, label]) =>
                active.includes(key) ? (
                    <Tooltip key={key} label={`BPJS ${label}`}>
                        <Badge size="sm" color="teal">
                            {key.toUpperCase()}
                        </Badge>
                    </Tooltip>
                ) : null,
            )}
            {active.length === 0 && <Text size="sm">-</Text>}
        </Group>
    );
}

const unfilled = <Badge color="orange">Belum diisi</Badge>;

const columns: Column<Row>[] = [
    { key: 'employee_no', label: 'No. induk', sortable: true },
    { key: 'full_name', label: 'Nama', sortable: true },
    { key: 'department', label: 'Departemen', hideOnMobile: true },
    {
        key: 'base_salary',
        label: 'Gaji pokok',
        align: 'right',
        render: (r) => (r.filled ? <Money value={r.base_salary} /> : unfilled),
    },
    {
        key: 'allowances',
        label: 'Tunjangan',
        align: 'right',
        hideOnMobile: true,
        render: (r) => (r.filled ? <Money value={r.allowances} /> : '-'),
    },
    {
        key: 'tax_status',
        label: 'PTKP',
        hideOnMobile: true,
        render: (r) => r.tax_status ?? '-',
    },
    {
        key: 'bpjs',
        label: 'BPJS',
        hideOnMobile: true,
        render: (r) => (r.filled ? <BpjsBadges active={r.bpjs} /> : '-'),
    },
];

export default function Compensations({
    table,
    filterOptions,
    can,
}: {
    table: Paginated<Row>;
    filterOptions: { filled: Record<string, string> };
    can: { manage: boolean };
}) {
    return (
        <>
            <Head title="Gaji Karyawan" />
            <PageHeader
                title="Gaji Karyawan"
                description="Gaji pokok, tunjangan tetap, status PTKP, dan program BPJS tiap karyawan aktif."
                breadcrumbs={[
                    { label: 'Penggajian' },
                    { label: 'Gaji Karyawan' },
                ]}
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'filled',
                        label: 'Data gaji',
                        type: 'select',
                        options: filterOptions.filled,
                    },
                ]}
                searchPlaceholder="Cari nama atau nomor induk…"
                emptyText="Belum ada karyawan aktif."
                rowActions={(r) =>
                    can.manage &&
                    r.url && (
                        <RowButton
                            label={r.filled ? 'Ubah' : 'Isi gaji'}
                            icon={r.filled ? 'edit' : 'plus'}
                            variant="filled"
                            color={r.filled ? undefined : 'signal'}
                            href={r.url}
                        />
                    )
                }
            />
        </>
    );
}
