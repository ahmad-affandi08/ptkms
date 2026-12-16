import { Head } from '@inertiajs/react';
import { Badge, Text } from '@mantine/core';
import { DataTable, DateText, PageHeader } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { OptionsInput, Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    time: string | null;
    causer: string | null;
    event: string | null;
    event_label: string | null;
    subject: string | null;
    subject_name: string | null;
    description: string | null;
    changes: string[];
};

const columns: Column<Row>[] = [
    {
        key: 'created_at',
        label: 'Waktu',
        sortable: true,
        render: (r) => <DateText value={r.time} time />,
    },
    {
        key: 'causer',
        label: 'Oleh',
        render: (r) =>
            r.causer ?? (
                <span className="text-stone-500">Sistem / pengunjung</span>
            ),
    },
    {
        key: 'event',
        label: 'Aksi',
        render: (r) =>
            r.event_label ? (
                // Badge bisa menyusut di kolom sempit (overflow hidden), jadi lebarnya dikunci ke isi teks.
                <Badge color="gray" radius="sm" miw="max-content">
                    {r.event_label}
                </Badge>
            ) : (
                '-'
            ),
    },
    {
        key: 'subject',
        label: 'Objek',
        render: (r) =>
            r.subject ? (
                <div>
                    <div>{r.subject}</div>
                    {r.subject_name && (
                        <Text size="xs" c="dimmed">
                            {r.subject_name}
                        </Text>
                    )}
                </div>
            ) : (
                '-'
            ),
    },
    {
        key: 'description',
        label: 'Keterangan',
        render: (r) => (
            <div>
                <div>{r.description ?? '-'}</div>
                {r.changes.length > 0 && (
                    <Text
                        size="xs"
                        c="dimmed"
                        className="break-words whitespace-pre-line"
                    >
                        {r.changes.join('\n')}
                    </Text>
                )}
            </div>
        ),
    },
];

export default function ActivityLogIndex({
    table,
    filterOptions,
}: {
    table: Paginated<Row>;
    filterOptions: {
        event: OptionsInput;
        subject_type: OptionsInput;
        causer_id: OptionsInput;
    };
}) {
    return (
        <>
            <Head title="Log audit" />
            <PageHeader
                title="Log audit"
                description="Siapa mengubah apa dan kapan. Hanya bisa dibaca."
            />
            <DataTable
                table={table}
                columns={columns}
                rowUrl={() => null}
                searchPlaceholder="Cari keterangan atau pelaku…"
                emptyText="Belum ada catatan."
                filters={[
                    {
                        name: 'event',
                        label: 'Aksi',
                        type: 'select',
                        options: filterOptions.event,
                    },
                    {
                        name: 'subject_type',
                        label: 'Objek',
                        type: 'select',
                        options: filterOptions.subject_type,
                    },
                    {
                        name: 'causer_id',
                        label: 'Oleh',
                        type: 'select',
                        options: filterOptions.causer_id,
                    },
                    { name: 'date', label: 'Periode', type: 'date-range' },
                ]}
            />
        </>
    );
}
