import { Link } from '@inertiajs/react';
import { Anchor, Table, Text } from '@mantine/core';
import type { ReactNode } from 'react';
import { Money } from '@/admin/components';
import type { StatusMap } from '@/admin/lib/types';

export const CUSTOMER_STATUS: StatusMap = {
    prospect: { label: 'Prospek', color: 'orange' },
    active: { label: 'Aktif', color: 'green' },
    inactive: { label: 'Tidak aktif', color: 'gray' },
};

export const STAGE_STATUS: StatusMap = {
    lead: { label: 'Prospek baru', color: 'gray' },
    qualified: { label: 'Dikualifikasi', color: 'gray' },
    proposal: { label: 'Penawaran', color: 'gray' },
    negotiation: { label: 'Negosiasi', color: 'orange' },
    won: { label: 'Menang', color: 'green' },
    lost: { label: 'Kalah', color: 'red' },
};

export const QUOTATION_STATUS: StatusMap = {
    draft: { label: 'Draf', color: 'gray' },
    pending_approval: { label: 'Menunggu persetujuan', color: 'orange' },
    approved: { label: 'Disetujui', color: 'blue' },
    sent: { label: 'Terkirim', color: 'blue' },
    accepted: { label: 'Diterima pelanggan', color: 'green' },
    rejected: { label: 'Ditolak pelanggan', color: 'red' },
    expired: { label: 'Kedaluwarsa', color: 'red' },
    cancelled: { label: 'Dibatalkan', color: 'red' },
};

export const ORDER_STATUS: StatusMap = {
    confirmed: { label: 'Dikonfirmasi', color: 'gray' },
    partial: { label: 'Terkirim sebagian', color: 'orange' },
    delivered: { label: 'Terkirim semua', color: 'blue' },
    closed: { label: 'Selesai', color: 'green' },
    cancelled: { label: 'Dibatalkan', color: 'red' },
};

export const DELIVERY_STATUS: StatusMap = {
    draft: { label: 'Draf', color: 'gray' },
    shipped: { label: 'Terkirim', color: 'green' },
};

export const PAYMENT_STATUS: StatusMap = {
    unpaid: { label: 'Belum dibayar', color: 'blue' },
    partial: { label: 'Dibayar sebagian', color: 'orange' },
    paid: { label: 'Lunas', color: 'green' },
    overdue: { label: 'Lewat jatuh tempo', color: 'red' },
    void: { label: 'Dibatalkan', color: 'gray' },
};

export type Option = { value: string; label: string };

/** Sel judul tabel: tautan tebal dengan keterangan kecil di bawahnya. */
export function TitleCell({
    href,
    title,
    sub,
}: {
    href?: string | null;
    title: ReactNode;
    sub?: ReactNode;
}) {
    return (
        <div>
            {href ? (
                <Anchor
                    component={Link}
                    href={href}
                    fw={600}
                    c="inherit"
                    underline="hover"
                >
                    {title}
                </Anchor>
            ) : (
                <Text fw={600}>{title}</Text>
            )}
            {sub && (
                <Text size="xs" c="dimmed">
                    {sub}
                </Text>
            )}
        </div>
    );
}

export type DocColumn<T> = {
    label: string;
    align?: 'right' | 'center';
    render: (row: T) => ReactNode;
};

/** Tabel baris dokumen (barang, kontak, pembayaran…) yang bisa digulir mendatar di ponsel. */
export function DocTable<T extends { id: number | string }>({
    rows,
    columns,
    empty = 'Belum ada data.',
}: {
    rows: T[];
    columns: DocColumn<T>[];
    empty?: string;
}) {
    return (
        <Table.ScrollContainer minWidth={560}>
            <Table verticalSpacing="xs" highlightOnHover={false}>
                <Table.Thead>
                    <Table.Tr>
                        {columns.map((c) => (
                            <Table.Th key={c.label} ta={c.align}>
                                {c.label}
                            </Table.Th>
                        ))}
                    </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                    {rows.length === 0 ? (
                        <Table.Tr>
                            <Table.Td colSpan={columns.length}>
                                <Text size="sm" c="dimmed">
                                    {empty}
                                </Text>
                            </Table.Td>
                        </Table.Tr>
                    ) : (
                        rows.map((r) => (
                            <Table.Tr key={r.id}>
                                {columns.map((c) => (
                                    <Table.Td key={c.label} ta={c.align}>
                                        {c.render(r)}
                                    </Table.Td>
                                ))}
                            </Table.Tr>
                        ))
                    )}
                </Table.Tbody>
            </Table>
        </Table.ScrollContainer>
    );
}

/** Ringkasan angka di bawah baris dokumen, rata kanan. */
export function Totals({
    rows,
    currency,
}: {
    rows: { label: string; value: number | string; strong?: boolean }[];
    currency?: string;
}) {
    return (
        <dl className="m-0 ml-auto grid max-w-sm grid-cols-[1fr_auto] gap-x-6 gap-y-1 px-3 py-3 text-sm md:px-4">
            {rows.map((r) => (
                <div key={r.label} className="contents">
                    <dt
                        className={
                            r.strong ? 'font-semibold' : 'text-stone-500'
                        }
                    >
                        {r.label}
                    </dt>
                    <dd
                        className={`m-0 text-right ${r.strong ? 'font-semibold' : ''}`}
                    >
                        <Money value={r.value} currency={currency} />
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** Jumlah barang: ribuan dengan titik, hingga dua desimal. */
export const qty = (v: number | string) =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(
        Number(v),
    );
