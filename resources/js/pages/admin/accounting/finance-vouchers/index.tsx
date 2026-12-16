import { Head, Link } from '@inertiajs/react';
import { Button, Text } from '@mantine/core';
import {
    ActionButton,
    DataTable,
    DateText,
    Money,
    PageHeader,
    Section,
    StatusBadge,
    useCan,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { voucherStatusMap } from '../shared';

type Row = {
    id: number;
    voucher_no: string;
    voucher_date: string;
    pay_to: string;
    total_amount: string;
    maker: string | null;
    status: string;
    url: string;
    submit_url: string | null;
    approve_url: string | null;
    reject_url: string | null;
    can_sign: boolean;
};

type Props = {
    table: Paginated<Row>;
    statuses: Record<string, string>;
    sees_all: boolean;
    monthly: { label: string; count: number }[];
    urls: { create: string };
};

export default function FinanceVouchers({
    table,
    statuses,
    sees_all,
    monthly,
    urls,
}: Props) {
    const { can } = useCan();
    const map = voucherStatusMap(statuses);
    const max = Math.max(1, ...monthly.map((m) => m.count));

    const columns: Column<Row>[] = [
        { key: 'voucher_no', label: 'No. voucher', sortable: true },
        {
            key: 'voucher_date',
            label: 'Tanggal',
            sortable: true,
            hideOnMobile: true,
            render: (r) => <DateText value={r.voucher_date} />,
        },
        { key: 'pay_to', label: 'Dibayarkan kepada' },
        {
            key: 'total_amount',
            label: 'Jumlah',
            align: 'right',
            sortable: true,
            render: (r) => <Money value={r.total_amount} />,
        },
        ...(sees_all
            ? [{ key: 'maker', label: 'Dibuat oleh', hideOnMobile: true }]
            : []),
        {
            key: 'status',
            label: 'Status',
            render: (r) => <StatusBadge value={r.status} map={map} />,
        },
    ];

    return (
        <>
            <Head title="Voucher Pembayaran" />
            <PageHeader
                title="Voucher Pembayaran"
                description="Voucher pembayaran bank: dibuat, diperiksa, lalu ditandatangani oleh orang yang berbeda."
                actions={
                    can('voucher.buat') && (
                        <Button component={Link} href={urls.create}>
                            Buat voucher
                        </Button>
                    )
                }
            />
            <Section title="Pengajuan voucher per bulan">
                <div className="flex h-24 items-end gap-3">
                    {monthly.map((m) => (
                        <div
                            key={m.label}
                            className="flex h-full flex-1 flex-col items-center justify-end gap-1"
                        >
                            <Text size="xs" className="tnum">
                                {m.count}
                            </Text>
                            <div
                                className="w-full max-w-12 rounded-t bg-(--mantine-color-signal-6)"
                                style={{
                                    height: `${Math.max(4, (m.count / max) * 56)}px`,
                                }}
                            />
                            <Text size="xs" c="dimmed">
                                {m.label}
                            </Text>
                        </div>
                    ))}
                </div>
            </Section>
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'status',
                        label: 'Status',
                        type: 'select',
                        options: statuses,
                    },
                ]}
                searchPlaceholder="Cari nomor voucher atau penerima…"
                emptyText="Belum ada voucher."
                rowActions={(r) => (
                    <>
                        {r.submit_url && (
                            <ActionButton
                                label="Ajukan"
                                url={r.submit_url}
                                icon="send"
                                iconOnly
                                confirm="Setelah diajukan, voucher tidak bisa diubah sampai ditolak pemeriksa."
                            />
                        )}
                        {r.approve_url && (
                            <ActionButton
                                label="Setujui"
                                url={r.approve_url}
                                icon="check"
                                color="green"
                                iconOnly
                                confirm="Setujui voucher ini? (QR pemeriksa bisa diunggah dari halaman voucher.)"
                            />
                        )}
                        {r.reject_url && (
                            <ActionButton
                                label="Tolak"
                                url={r.reject_url}
                                icon="x"
                                color="red"
                                iconOnly
                                fields={[
                                    {
                                        name: 'note',
                                        label: 'Alasan penolakan',
                                        type: 'textarea',
                                        required: true,
                                    },
                                ]}
                            />
                        )}
                        {r.can_sign && (
                            <ActionButton
                                label="Tandatangani"
                                url={r.url}
                                method="get"
                                icon="pencil"
                                color="green"
                                iconOnly
                            />
                        )}
                    </>
                )}
            />
        </>
    );
}
