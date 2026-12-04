import { formatRupiah } from '../lib/format';

/** `Rp 1.250.000`, angka rata kolom. `colorize` mewarnai negatif merah. `decimals` menampilkan sen. */
export function Money({
    value,
    decimals,
    colorize,
    className,
}: {
    value: string | number | null | undefined;
    decimals?: boolean;
    colorize?: boolean;
    className?: string;
}) {
    const negative = Number(value) < 0;

    return (
        <span
            className={`tnum whitespace-nowrap ${colorize && negative ? 'text-(--mantine-color-red-7)' : ''} ${className ?? ''}`}
        >
            {formatRupiah(value, decimals)}
        </span>
    );
}
