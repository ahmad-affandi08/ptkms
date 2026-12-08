import { Table } from '@mantine/core';
import { Money } from '@/admin/components';
import { formatNumber } from '@/admin/lib/format';
import type { StatusMap } from '@/admin/lib/types';

export const PO_STATUS: StatusMap = {
    draft: { label: 'Draf', color: 'gray' },
    pending_approval: { label: 'Menunggu persetujuan', color: 'orange' },
    approved: { label: 'Disetujui', color: 'blue' },
    partial: { label: 'Diterima sebagian', color: 'blue' },
    received: { label: 'Diterima lengkap', color: 'green' },
    closed: { label: 'Ditutup', color: 'red' },
    cancelled: { label: 'Dibatalkan', color: 'red' },
};

export const BILL_STATUS: StatusMap = {
    draft: { label: 'Draf', color: 'gray' },
    hold: { label: 'Ditahan', color: 'orange' },
    void: { label: 'Dibatalkan', color: 'gray' },
    unpaid: { label: 'Belum dibayar', color: 'blue' },
    partial: { label: 'Dibayar sebagian', color: 'orange' },
    paid: { label: 'Lunas', color: 'green' },
    overdue: { label: 'Lewat jatuh tempo', color: 'red' },
};

export const PAYMENT_STATUS: StatusMap = {
    pending: { label: 'Menunggu persetujuan', color: 'orange' },
    paid: { label: 'Dibayar', color: 'green' },
    cancelled: { label: 'Dibatalkan', color: 'gray' },
};

export type PricedLine = {
    description: string;
    qty: number;
    unit: string;
    unit_price: number;
    discount_pct: number;
    tax_rate: number;
    line_total: number;
};

/** Total jumlah, PPN, dan keseluruhan dari baris berharga (sama dengan hitungan model: jumlah x harga x (1 - diskon), pajak dari total baris). */
export function totalsOf(
    lines: {
        qty: number | '';
        unit_price: number | '';
        discount_pct: number | '';
        tax_rate: number | '';
    }[],
) {
    let net = 0;
    let tax = 0;

    for (const l of lines) {
        const base =
            Math.round(
                (Number(l.qty) || 0) *
                    (Number(l.unit_price) || 0) *
                    (1 - (Number(l.discount_pct) || 0) / 100) *
                    100,
            ) / 100;
        net += base;
        tax += (base * (Number(l.tax_rate) || 0)) / 100;
    }

    return {
        net,
        tax: Math.round(tax * 100) / 100,
        total: net + Math.round(tax * 100) / 100,
    };
}

/** Tabel baris dokumen yang sudah tersimpan (pesanan atau tagihan), dengan kolom tambahan opsional di ujung. */
export function LinesTable({
    lines,
    currency,
    extraHead,
    extraCells,
}: {
    lines: (PricedLine & { id: number })[];
    currency?: string;
    extraHead?: React.ReactNode;
    extraCells?: (l: PricedLine & { id: number }) => React.ReactNode;
}) {
    return (
        <Table verticalSpacing="xs" horizontalSpacing="md" striped>
            <Table.Thead>
                <Table.Tr>
                    <Table.Th>Deskripsi</Table.Th>
                    <Table.Th ta="right">Jumlah</Table.Th>
                    <Table.Th ta="right">Harga</Table.Th>
                    <Table.Th ta="right">Diskon</Table.Th>
                    <Table.Th ta="right">PPN</Table.Th>
                    <Table.Th ta="right">Total</Table.Th>
                    {extraHead}
                </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
                {lines.map((l) => (
                    <Table.Tr key={l.id}>
                        <Table.Td>{l.description}</Table.Td>
                        <Table.Td ta="right" className="tnum">
                            {formatNumber(l.qty)} {l.unit}
                        </Table.Td>
                        <Table.Td ta="right">
                            <Money value={l.unit_price} currency={currency} />
                        </Table.Td>
                        <Table.Td ta="right" className="tnum">
                            {l.discount_pct > 0
                                ? `${formatNumber(l.discount_pct)}%`
                                : '-'}
                        </Table.Td>
                        <Table.Td ta="right" className="tnum">
                            {l.tax_rate > 0
                                ? `${formatNumber(l.tax_rate)}%`
                                : '-'}
                        </Table.Td>
                        <Table.Td ta="right">
                            <Money value={l.line_total} currency={currency} />
                        </Table.Td>
                        {extraCells?.(l)}
                    </Table.Tr>
                ))}
            </Table.Tbody>
        </Table>
    );
}
