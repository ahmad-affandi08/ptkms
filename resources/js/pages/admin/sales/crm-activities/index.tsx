import { Head, Link } from '@inertiajs/react';
import { Badge, Button } from '@mantine/core';
import {
    ActionButton,
    DataTable,
    DateText,
    PageHeader,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    happened_at: string;
    customer: string;
    type: string;
    summary: string;
    next_follow_up: string | null;
    follow_up_done: boolean;
    overdue: boolean;
    user: string | null;
    done_url: string | null;
};

type Props = {
    table: Paginated<Row>;
    filterOptions: {
        type: Record<string, string>;
        due: Record<string, string>;
    };
    urls: { create: string | null };
};

export default function CrmActivitiesIndex({
    table,
    filterOptions,
    urls,
}: Props) {
    const types = filterOptions.type;
    const columns: Column<Row>[] = [
        {
            key: 'happened_at',
            label: 'Waktu',
            sortable: true,
            render: (r) => <DateText value={r.happened_at} time />,
        },
        { key: 'customer', label: 'Pelanggan' },
        {
            key: 'type',
            label: 'Jenis',
            render: (r) => (
                <Badge variant="light" color="gray">
                    {types[r.type] ?? r.type}
                </Badge>
            ),
        },
        { key: 'summary', label: 'Ringkasan' },
        {
            key: 'next_follow_up',
            label: 'Tindak lanjut',
            sortable: true,
            render: (r) =>
                r.next_follow_up ? (
                    <span
                        className={
                            r.overdue ? 'text-(--mantine-color-red-7)' : ''
                        }
                    >
                        <DateText value={r.next_follow_up} />
                        {r.follow_up_done && (
                            <span className="block text-xs text-stone-500">
                                selesai
                            </span>
                        )}
                    </span>
                ) : (
                    '—'
                ),
        },
        { key: 'user', label: 'Oleh', hideOnMobile: true },
    ];

    return (
        <>
            <Head title="Aktivitas & Tindak Lanjut" />
            <PageHeader
                title="Aktivitas & Tindak Lanjut"
                description="Catatan kontak dengan pelanggan dan pengingat tindak lanjutnya."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Catat aktivitas
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'type',
                        label: 'Jenis',
                        type: 'select',
                        options: filterOptions.type,
                    },
                    {
                        name: 'due',
                        label: 'Perlu tindak lanjut',
                        type: 'select',
                        options: filterOptions.due,
                    },
                ]}
                rowUrl={() => null}
                rowActions={(r) =>
                    r.done_url && (
                        <ActionButton
                            label="Selesai"
                            url={r.done_url}
                            icon="check"
                            color="green"
                            iconOnly
                            confirm="Tandai tindak lanjut ini selesai?"
                        />
                    )
                }
                searchPlaceholder="Cari ringkasan atau pelanggan…"
                emptyText="Belum ada aktivitas."
            />
        </>
    );
}
