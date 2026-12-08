const nf = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const rp = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const nf2 = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

type Value = string | number | null | undefined;

function toNumber(value: Value): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const n = typeof value === 'number' ? value : Number(value);

    return Number.isFinite(n) ? n : null;
}

/** `Rp 1.250.000`; negatif jadi `-Rp 1.250.000`; kosong jadi `-`. Desimal dibulatkan seperti App\Support\Money::rp. */
export function formatRupiah(value: Value, decimals = false): string {
    const n = toNumber(value);

    if (n === null) {
        return '-';
    }

    const body = (decimals ? nf : rp).format(Math.abs(n));

    return `${n < 0 ? '-' : ''}Rp ${body}`;
}

/** Rupiah `Rp 1.250.000`; valuta asing `USD 1.250,50` (dua desimal). Selaras dengan App\Support\Money::in. */
export function formatCurrency(
    value: Value,
    currency: string | null | undefined,
    decimals = false,
): string {
    if (!currency || currency === 'IDR') {
        return formatRupiah(value, decimals);
    }

    const n = toNumber(value);

    if (n === null) {
        return '-';
    }

    return `${n < 0 ? '-' : ''}${currency} ${nf2.format(Math.abs(n))}`;
}

/** `1.250.000,5`; kosong jadi `-`. */
export function formatNumber(value: Value): string {
    const n = toNumber(value);

    return n === null ? '-' : nf.format(n);
}

function toDate(value: string | Date | null | undefined): Date | null {
    if (!value) {
        return null;
    }

    // `2026-12-04` murni (tanggal tanpa jam) dibaca lokal agar tidak bergeser zona waktu.
    const d =
        typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            ? new Date(`${value}T00:00:00`)
            : new Date(value);

    return Number.isNaN(d.getTime()) ? null : d;
}

/** `4 Des 2026` (atau `4 Desember 2026` bila `long`); dengan `time` ditambah `09.30`. */
export function formatDate(
    value: string | Date | null | undefined,
    opts: { long?: boolean; time?: boolean } = {},
): string {
    const d = toDate(value);

    if (!d) {
        return '-';
    }

    return d.toLocaleString('id-ID', {
        day: 'numeric',
        month: opts.long ? 'long' : 'short',
        year: 'numeric',
        ...(opts.time ? { hour: '2-digit', minute: '2-digit' } : {}),
    });
}

/** Waktu relatif singkat untuk notifikasi: `baru saja`, `5 menit lalu`, `2 jam lalu`, atau tanggal. */
export function formatAgo(value: string | null | undefined): string {
    const d = toDate(value);

    if (!d) {
        return '';
    }

    const s = (Date.now() - d.getTime()) / 1000;

    if (s < 60) return 'baru saja';
    if (s < 3600) return `${Math.floor(s / 60)} menit lalu`;
    if (s < 86400) return `${Math.floor(s / 3600)} jam lalu`;
    if (s < 604800) return `${Math.floor(s / 86400)} hari lalu`;

    return formatDate(d);
}

/** `Date` → `YYYY-MM-DD` lokal (nilai yang dikirim ke server). */
export function toIsoDate(d: Date): string {
    const p = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}
