import { Head, Link } from '@inertiajs/react';
import { Anchor, Badge, Button, Text } from '@mantine/core';
import { DataTable, DateText, PageHeader, PersonAvatar } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    employee_no: string;
    full_name: string;
    job_title: string | null;
    photo_url: string | null;
    department: string | null;
    manager: string | null;
    employment_label: string;
    join_date: string | null;
    status: string;
    status_label: string;
    url: string;
    edit_url: string | null;
};

const columns: Column<Row>[] = [
    { key: 'employee_no', label: 'NIK Karyawan', sortable: true, hideOnMobile: true },
    {
        key: 'full_name',
        label: 'Nama',
        sortable: true,
        render: (r) => (
            <div className="flex items-center gap-2.5">
                <PersonAvatar name={r.full_name} src={r.photo_url} size={34} />
                <div className="min-w-0">
                    <Anchor
                        component={Link}
                        href={r.url}
                        fw={600}
                        c="inherit"
                        underline="hover"
                    >
                        {r.full_name}
                    </Anchor>
                    {r.job_title && (
                        <Text size="xs" c="dimmed">
                            {r.job_title}
                        </Text>
                    )}
                </div>
            </div>
        ),
    },
    { key: 'department', label: 'Departemen' },
    {
        key: 'employment_label',
        label: 'Status kerja',
        render: (r) => (
            <Badge variant="light" color="gray">
                {r.employment_label}
            </Badge>
        ),
    },
    { key: 'manager', label: 'Atasan', hideOnMobile: true },
    {
        key: 'join_date',
        label: 'Masuk',
        sortable: true,
        render: (r) => <DateText value={r.join_date} />,
    },
    {
        key: 'status',
        label: 'Status',
        render: (r) => (
            <Badge color={r.status === 'active' ? 'green' : 'gray'} variant="light">
                {r.status_label}
            </Badge>
        ),
    },
];

export default function Employees({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        status: Record<string, string>;
        employment: Record<string, string>;
        departments: Record<string, string>;
    };
    urls: { create: string | null };
}) {
    return (
        <>
            <Head title="Karyawan" />
            <PageHeader
                title="Karyawan"
                description="Data induk karyawan, kontrak, dan dokumen."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Karyawan' }]}
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Tambah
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
                    {
                        name: 'department_id',
                        label: 'Departemen',
                        type: 'select',
                        options: filterOptions.departments,
                    },
                    {
                        name: 'employment_status',
                        label: 'Status kerja',
                        type: 'select',
                        options: filterOptions.employment,
                    },
                ]}
                rowActions={(r) =>
                    r.edit_url && (
                        <Button
                            component={Link}
                            href={r.edit_url}
                            size="xs"
                            variant="default"
                        >
                            Ubah
                        </Button>
                    )
                }
                searchPlaceholder="Cari NIK karyawan atau nama…"
                emptyText="Belum ada karyawan."
            />
        </>
    );
}
