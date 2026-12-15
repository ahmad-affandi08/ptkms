import { Head } from '@inertiajs/react';
import { Anchor, Text } from '@mantine/core';
import {
    ActionButton,
    DataTable,
    Money,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated, StatusMap } from '@/admin/lib/types';
import { Decisions } from '../_parts/status';

type Row = {
    id: number;
    number: string;
    employee: string;
    reason: string;
    amount: number;
    installments: number;
    monthly: number;
    paid_count: number;
    remaining: number | null;
    start: string | null;
    stage: string;
    stage_label: string;
    note: string | null;
    voucher_show_url: string | null;
    approve_url: string | null;
    reject_url: string | null;
    cancel_url: string | null;
    voucher_url: string | null;
    postpone_url: string | null;
    postpone_label: string | null;
    leaving: boolean;
};

const STAGE: StatusMap = {
    pending: { label: 'Menunggu', color: 'orange' },
    disbursing: { label: 'Menunggu pencairan', color: 'yellow' },
    running: { label: 'Dicicil', color: 'blue' },
    settled: { label: 'Lunas', color: 'green' },
    rejected: { label: 'Ditolak', color: 'red' },
    cancelled: { label: 'Dibatalkan', color: 'gray' },
};

const columns: Column<Row>[] = [
    {
        key: 'employee',
        label: 'Karyawan',
        render: (r) => (
            <div>
                <Text size="sm">{r.employee}</Text>
                <Text size="xs" c="dimmed">
                    {r.number}
                </Text>
            </div>
        ),
    },
    {
        key: 'reason',
        label: 'Keperluan',
        render: (r) => <Text size="sm">{r.reason}</Text>,
    },
    {
        key: 'amount',
        label: 'Pinjaman',
        sortable: true,
        render: (r) => (
            <div>
                <Money value={r.amount} />
                <Text size="xs" c="dimmed">
                    {r.installments}× <Money value={r.monthly} />
                </Text>
            </div>
        ),
    },
    {
        key: 'remaining',
        label: 'Cicilan',
        render: (r) =>
            r.remaining === null ? (
                <Text size="sm" c="dimmed">
                    –
                </Text>
            ) : (
                <div>
                    <Text size="sm">
                        {r.paid_count} dari {r.installments}
                    </Text>
                    <Text size="xs" c="dimmed">
                        sisa <Money value={r.remaining} />
                        {r.start ? ` · mulai ${r.start}` : ''}
                    </Text>
                </div>
            ),
    },
    {
        key: 'stage',
        label: 'Status',
        render: (r) => (
            <div>
                <StatusBadge value={r.stage} map={STAGE} />
                {r.voucher_show_url && (
                    <div>
                        <Anchor href={r.voucher_show_url} size="xs">
                            Lihat voucher
                        </Anchor>
                    </div>
                )}
                {r.leaving && (
                    <Text size="xs" c="orange" mt={2}>
                        Karyawan keluar: sisa dilunasi dari gaji terakhir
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

export default function EmployeeLoans({
    table,
    filterOptions,
}: {
    table: Paginated<Row>;
    filterOptions: { status: Record<string, string> };
}) {
    return (
        <>
            <Head title="Pinjaman Karyawan" />
            <PageHeader
                title="Pinjaman Karyawan"
                description="Karyawan mengajukan dari aplikasi mobile (menu Pengajuan). Setelah disetujui dan dicairkan Keuangan, cicilan dipotong otomatis dari slip gaji."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Pinjaman Karyawan' }]}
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
                    <>
                        <Decisions
                            row={r}
                            approveConfirm="Setujui pinjaman ini? Cicilan mulai dipotong dari gaji bulan depan."
                        />
                        {r.postpone_url && (
                            <ActionButton
                                label={r.postpone_label ?? 'Tunda cicilan'}
                                url={r.postpone_url}
                                icon="clock"
                                iconOnly
                                confirm={`${r.postpone_label}? Bulan itu tidak dipotong dan cicilan mundur sebulan (paling banyak 2 kali).`}
                            />
                        )}
                        {r.voucher_url && (
                            <ActionButton
                                label="Buat voucher pencairan"
                                url={r.voucher_url}
                                icon="receipt"
                                color="blue"
                                iconOnly
                                variant="filled"
                                confirm="Buat voucher pencairan (draf) untuk pinjaman ini?"
                            />
                        )}
                    </>
                )}
                searchPlaceholder="Cari karyawan, nomor, atau keperluan…"
                emptyText="Belum ada pinjaman karyawan."
            />
        </>
    );
}
