import { Head } from '@inertiajs/react';
import { Anchor, Group, Text } from '@mantine/core';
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
import { Decisions, REQUEST_STATUS } from '../_parts/status';

type Row = {
    id: number;
    number: string;
    date: string;
    employee: string;
    category: string;
    description: string;
    amount: number;
    status: string;
    note: string | null;
    payment: string | null;
    receipts: { id: number; name: string; url: string }[];
    voucher_show_url: string | null;
    approve_url: string | null;
    reject_url: string | null;
    cancel_url: string | null;
    voucher_url: string | null;
};

const columns: Column<Row>[] = [
    {
        key: 'date',
        label: 'Tanggal',
        sortable: true,
        render: (r) => (
            <div>
                <DateText value={r.date} />
                <Text size="xs" c="dimmed">
                    {r.number}
                </Text>
            </div>
        ),
    },
    { key: 'employee', label: 'Karyawan' },
    {
        key: 'description',
        label: 'Klaim',
        render: (r) => (
            <div>
                <Text size="sm">{r.description}</Text>
                <Text size="xs" c="dimmed">
                    {r.category}
                </Text>
                <Group gap={8}>
                    {r.receipts.map((f, i) => (
                        <Anchor
                            key={f.id}
                            href={f.url}
                            target="_blank"
                            size="xs"
                        >
                            Bukti {i + 1}
                        </Anchor>
                    ))}
                </Group>
            </div>
        ),
    },
    {
        key: 'amount',
        label: 'Jumlah',
        sortable: true,
        render: (r) => <Money value={r.amount} />,
    },
    {
        key: 'status',
        label: 'Status',
        render: (r) => (
            <div>
                <StatusBadge value={r.status} map={REQUEST_STATUS} />
                {r.payment && (
                    <Text size="xs" c="dimmed" mt={2}>
                        {r.voucher_show_url ? (
                            <Anchor href={r.voucher_show_url} size="xs">
                                {r.payment}
                            </Anchor>
                        ) : (
                            r.payment
                        )}
                    </Text>
                )}
                {r.note && (
                    <Text size="xs" c="dimmed" mt={2}>
                        {r.note}
                    </Text>
                )}
            </div>
        ),
    },
];

export default function ExpenseClaims({
    table,
    filterOptions,
}: {
    table: Paginated<Row>;
    filterOptions: {
        status: Record<string, string>;
        category: Record<string, string>;
    };
}) {
    return (
        <>
            <Head title="Klaim Biaya" />
            <PageHeader
                title="Klaim Biaya"
                description="Klaim biaya karyawan di luar perjalanan dinas. Karyawan mengajukan dari aplikasi mobile (menu Pengajuan) dengan foto nota."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Klaim Biaya' }]}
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
                        name: 'category',
                        label: 'Jenis',
                        type: 'select',
                        options: filterOptions.category,
                    },
                ]}
                rowActions={(r) => (
                    <>
                        <Decisions
                            row={r}
                            approveConfirm="Setujui klaim ini?"
                        />
                        {r.voucher_url && (
                            <ActionButton
                                label="Buat voucher pembayaran"
                                url={r.voucher_url}
                                icon="receipt"
                                color="blue"
                                iconOnly
                                variant="filled"
                                confirm="Buat voucher pembayaran (draf) untuk klaim ini?"
                            />
                        )}
                    </>
                )}
                searchPlaceholder="Cari karyawan, nomor, atau keterangan…"
                emptyText="Belum ada klaim biaya."
            />
        </>
    );
}
