import { usePage } from "@inertiajs/react";
import { formatDate } from "../lib/format";
import type { AdminPageProps } from "../lib/types";

/**
 * Kop laporan yang sama di semua laporan layar: perusahaan, judul, periode, dan tanggal cetak, hitam putih.
 * Hanya tampil saat dicetak (hitam putih); di layar halaman memakai judul halaman seperti biasa. Tombol Cetak ada di `PageHeader printable`.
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
        <div className="report-head mb-3 hidden print:block">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <div className="text-[0.8125rem] font-bold">
                        {admin.company ??
                            "PT Kanda Medical Solutions Indonesia"}
                    </div>
                    <div className="mt-0.5 text-[1.375rem] leading-tight font-extrabold tracking-[0.08em] uppercase">
                        {title}
                    </div>
                    <div className="mt-0.5 text-[0.8125rem]">{period}</div>
                </div>
                <span className="text-right text-[0.75rem]">
                    Dicetak {formatDate(today, { time: true })}
                </span>
            </div>
        </div>
    );
}
