import type { FormLike } from '@/admin/components';
import { DateField } from '@/admin/components';
import type { StatusMap } from '@/admin/lib/types';
import { Button, Table } from '@mantine/core';
import type { ReactNode } from 'react';

const VOUCHER_COLORS: Record<string, string> = {
    draft: 'gray',
    submitted: 'orange',
    approved: 'blue',
    rejected: 'red',
    signed: 'green',
};

/** Peta status voucher (label dari server, warna di sini). */
export function voucherStatusMap(statuses: Record<string, string>): StatusMap {
    return Object.fromEntries(
        Object.entries(statuses).map(([value, label]) => [
            value,
            { label, color: VOUCHER_COLORS[value] ?? 'gray' },
        ]),
    );
}

/** Bilah rentang tanggal laporan: menulis `from`/`to` (dan isian lain di `form`) ke query string halaman. */
export function RangeBar({
    form,
    url,
    asOf,
    children,
}: {
    form: FormLike & { get: (url: string, options?: object) => void };
    url: string;
    /** Hanya "per tanggal" (neraca): tanpa tanggal awal. */
    asOf?: boolean;
    children?: ReactNode;
}) {
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.get(url, { preserveState: true, preserveScroll: true });
            }}
            className="mb-3 flex flex-wrap items-end gap-3 print:hidden"
        >
            {children}
            {!asOf && <DateField form={form} name="from" label="Dari" />}
            <DateField
                form={form}
                name="to"
                label={asOf ? 'Per tanggal' : 'Sampai'}
            />
            <Button type="submit" loading={form.processing}>
                Terapkan
            </Button>
        </form>
    );
}

/** Tabel laporan: kolom angka rata kanan, bergulir ke samping di layar sempit. */
export function ReportTable({
    children,
    minWidth = 560,
}: {
    children: ReactNode;
    minWidth?: number;
}) {
    return (
        <Table.ScrollContainer minWidth={minWidth}>
            <Table verticalSpacing={6} horizontalSpacing="sm">
                {children}
            </Table>
        </Table.ScrollContainer>
    );
}

export const RIGHT = { textAlign: 'right' } as const;
