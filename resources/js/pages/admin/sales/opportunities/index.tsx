import { Head, Link } from '@inertiajs/react';
import { Button } from '@mantine/core';
import {
    ActionButton,
    DataTable,
    DateText,
    Money,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { STAGE_STATUS, TitleCell } from '../shared';

type Row = {
    id: number;
    title: string;
    customer: string;
    stage: string;
    amount: number;
    expected_close: string | null;
    overdue: boolean;
    owner: string | null;
    url: string;
    quote_url: string | null;
    stage_url: string | null;
    edit_url: string | null;
};

type Props = {
    table: Paginated<Row>;
    filterOptions: {
        stage: Record<string, string>;
        open: Record<string, string>;
    };
    stages: Record<string, string>;
    urls: { create: string | null };
};

export default function OpportunitiesIndex({
    table,
    filterOptions,
    stages,
    urls,
}: Props) {
    const columns: Column<Row>[] = [
        {
            key: 'title',
            label: 'Prospek',
            render: (r) => (
                <TitleCell href={r.url} title={r.title} sub={r.customer} />
            ),
        },
        {
            key: 'stage',
            label: 'Tahap',
            render: (r) => <StatusBadge value={r.stage} map={STAGE_STATUS} />,
        },
        {
            key: 'amount',
            label: 'Nilai',
            sortable: true,
            align: 'right',
            render: (r) => <Money value={r.amount} />,
        },
        {
            key: 'expected_close',
            label: 'Closing',
            sortable: true,
            render: (r) =>
                r.expected_close ? (
                    <span
                        className={
                            r.overdue ? 'text-(--mantine-color-red-7)' : ''
                        }
                    >
                        <DateText value={r.expected_close} />
                    </span>
                ) : (
                    '—'
                ),
        },
        { key: 'owner', label: 'Sales', hideOnMobile: true },
    ];

    return (
        <>
            <Head title="Prospek & Pipeline" />
            <PageHeader
                title="Prospek & Pipeline"
                description="Peluang penjualan dari prospek sampai menang atau kalah."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Tambah prospek
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'stage',
                        label: 'Tahap',
                        type: 'select',
                        options: filterOptions.stage,
                    },
                    {
                        name: 'open',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.open,
                    },
                ]}
                rowActions={(r) => (
                    <>
                        {r.quote_url && (
                            <ActionButton
                                label="Buat penawaran"
                                url={r.quote_url}
                                method="get"
                                icon="file-text"
                                iconOnly
                            />
                        )}
                        {r.stage_url && (
                            <ActionButton
                                label="Pindah tahap"
                                url={r.stage_url}
                                icon="arrows-exchange"
                                iconOnly
                                fields={[
                                    {
                                        name: 'stage',
                                        label: 'Tahap baru',
                                        type: 'select',
                                        required: true,
                                        options: Object.fromEntries(
                                            Object.entries(stages).filter(
                                                ([k]) => k !== r.stage,
                                            ),
                                        ),
                                    },
                                    {
                                        name: 'lost_reason',
                                        label: 'Alasan kalah',
                                        description:
                                            'Wajib bila tahap barunya Kalah.',
                                    },
                                ]}
                            />
                        )}
                        {r.edit_url && (
                            <ActionButton
                                label="Ubah"
                                url={r.edit_url}
                                method="get"
                                icon="pencil"
                                iconOnly
                            />
                        )}
                    </>
                )}
                searchPlaceholder="Cari prospek atau pelanggan…"
                emptyText="Belum ada prospek."
            />
        </>
    );
}
