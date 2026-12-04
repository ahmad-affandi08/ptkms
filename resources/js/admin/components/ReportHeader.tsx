import { usePage } from '@inertiajs/react';
import { Button } from '@mantine/core';
import { IconPrinter } from '@tabler/icons-react';
import { formatDate } from '../lib/format';
import type { AdminPageProps } from '../lib/types';

/**
 * Kop laporan yang sama di semua laporan layar: perusahaan, judul, periode, dan tanggal cetak, hitam putih.
 * Halaman yang memuatnya otomatis tampil abu-abu/hitam putih dan bisa dicetak (menu, filter, dan tombol disembunyikan saat cetak).
 * Periode: `from` + `to` (rentang), `to` saja (per tanggal), atau `label` bebas; kosong = per hari ini.
 */
export function ReportHeader({
    title,
    from,
    to,
    label,
}: {
    title: string;
    from?: string;
    to?: string;
    label?: string;
}) {
    const { admin } = usePage<AdminPageProps>().props;
    const today = new Date();
    const period =
        label ??
        (from && to
            ? `${formatDate(from, { long: true })} s.d. ${formatDate(to, { long: true })}`
            : `Per ${formatDate(to ?? today, { long: true })}`);

    return (
        <div className="report-head mb-3">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <div className="text-[0.8125rem] font-bold">
                        {admin.company ?? 'PT Kanda Medical Solutions Indonesia'}
                    </div>
                    <div className="mt-0.5 text-[1.375rem] leading-tight font-extrabold tracking-[0.08em] uppercase">
                        {title}
                    </div>
                    <div className="mt-0.5 text-[0.8125rem]">{period}</div>
                </div>
                <div className="flex flex-col items-end gap-1.5 text-right text-[0.75rem]">
                    <span>Dicetak {formatDate(today, { time: true })}</span>
                    <Button
                        className="print:hidden"
                        size="xs"
                        variant="default"
                        leftSection={<IconPrinter size={14} />}
                        onClick={() => window.print()}
                    >
                        Cetak
                    </Button>
                </div>
            </div>
        </div>
    );
}
