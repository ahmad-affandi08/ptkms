const ID = 'id-ID';

/** `Rp 1.250.000` (tanpa sen). */
export function rupiah(value: number | string | null | undefined): string {
    return `Rp ${new Intl.NumberFormat(ID, { maximumFractionDigits: 0 }).format(Number(value) || 0)}`;
}

/** Angka berpemisah ribuan tanpa awalan, untuk rincian slip. */
export function angka(value: number | string | null | undefined): string {
    return new Intl.NumberFormat(ID, { maximumFractionDigits: 0 }).format(
        Number(value) || 0,
    );
}

/** `Senin, 14 Desember` dari `YYYY-MM-DD` (atau ISO). */
export function hariTanggal(
    iso: string,
    opts: Intl.DateTimeFormatOptions = {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    },
): string {
    return new Intl.DateTimeFormat(ID, { timeZone: 'UTC', ...opts }).format(
        new Date(`${iso.slice(0, 10)}T00:00:00Z`),
    );
}

/** `14 Des` */
export function tglPendek(iso: string): string {
    return new Intl.DateTimeFormat(ID, {
        timeZone: 'UTC',
        day: 'numeric',
        month: 'short',
    }).format(new Date(`${iso.slice(0, 10)}T00:00:00Z`));
}

/** `4j 12m` dari menit. */
export function durasi(minutes: number | null | undefined): string {
    const m = Math.max(0, Math.round(minutes ?? 0));

    return `${Math.floor(m / 60)}j ${String(m % 60).padStart(2, '0')}m`;
}

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');
}
