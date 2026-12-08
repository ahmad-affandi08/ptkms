import { formatCurrency } from '../lib/format';

/** `Rp 1.250.000` (atau `USD 1.250,50` bila `currency` valuta asing), angka rata kolom. `colorize` mewarnai negatif merah. `decimals` menampilkan sen rupiah. */
export function Money({
    value,
    decimals,
    colorize,
    currency,
    className,
}: {
    value: string | number | null | undefined;
    decimals?: boolean;
    colorize?: boolean;
    currency?: string | null;
    className?: string;
}) {
    const negative = Number(value) < 0;

    return (
        <span
            className={`tnum whitespace-nowrap ${colorize && negative ? 'text-(--mantine-color-red-7)' : ''} ${className ?? ''}`}
        >
            {formatCurrency(value, currency, decimals)}
        </span>
    );
}
