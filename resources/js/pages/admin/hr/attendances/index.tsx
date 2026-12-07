import { Head, Link } from '@inertiajs/react';
import { Anchor, Badge, Button, Text } from '@mantine/core';
import { DataTable, DateText, PageHeader } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    date: string;
    employee: string;
    in: string | null;
    in_note: string | null;
    out: string | null;
    out_note: string | null;
    work: string | null;
    mode_label: string;
    source_label: string;
    url: string;
};

export default function Attendances({
    table,
    filterOptions,
    showEmployee,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        employees: Record<string, string>;
        no_checkout: Record<string, string>;
        late: Record<string, string>;
    };
    showEmployee: boolean;
    urls: { correction: string };
}) {
    const cell = (time: string | null, note: string | null) => (
        <div>
            <Text size="sm">{time ?? '-'}</Text>
            {note && (
                <Text size="xs" c="red.7">
                    {note}
                </Text>
            )}
        </div>
    );
    const columns: Column<Row>[] = [
        {
            key: 'date',
            label: 'Tanggal',
            sortable: true,
            render: (r) => (
                <Anchor
                    component={Link}
                    href={r.url}
                    fw={600}
                    c="inherit"
                    underline="hover"
                >
                    <DateText value={r.date} />
                </Anchor>
            ),
        },
        ...(showEmployee
            ? [{ key: 'employee', label: 'Karyawan' } as Column<Row>]
            : []),
        { key: 'in', label: 'Masuk', render: (r) => cell(r.in, r.in_note) },
        { key: 'out', label: 'Pulang', render: (r) => cell(r.out, r.out_note) },
        { key: 'work', label: 'Jam kerja', sortable: true, hideOnMobile: true },
        {
            key: 'mode_label',
            label: 'Tipe',
            render: (r) => <Badge color="gray">{r.mode_label}</Badge>,
        },
        { key: 'source_label', label: 'Sumber', hideOnMobile: true },
    ];

    return (
        <>
            <Head title="Riwayat Absensi" />
            <PageHeader
                title="Riwayat Absensi"
                description="Catatan kehadiran tidak diubah dari sini; perbaikan lewat Koreksi Absen."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Riwayat Absensi' }]}
                actions={
                    <Button
                        component={Link}
                        href={urls.correction}
                        variant="default"
                    >
                        Koreksi absen
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchable={showEmployee}
                searchPlaceholder="Cari karyawan…"
                filters={[
                    { name: 'date', label: 'Periode', type: 'date-range' },
                    ...(showEmployee
                        ? [
                              {
                                  name: 'employee_id',
                                  label: 'Karyawan',
                                  type: 'select' as const,
                                  options: filterOptions.employees,
                              },
                          ]
                        : []),
                    {
                        name: 'no_checkout',
                        label: 'Belum absen pulang',
                        type: 'select',
                        options: filterOptions.no_checkout,
                    },
                    {
                        name: 'late',
                        label: 'Terlambat',
                        type: 'select',
                        options: filterOptions.late,
                    },
                ]}
                emptyText="Belum ada absensi."
            />
        </>
    );
}
