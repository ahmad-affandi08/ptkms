import { formatDate } from '../lib/format';

/** `4 Des 2026`; `long` menulis nama bulan penuh; `time` menambahkan jam. */
export function DateText({
    value,
    long,
    time,
}: {
    value: string | Date | null | undefined;
    long?: boolean;
    time?: boolean;
}) {
    return (
        <span className="whitespace-nowrap">
            {formatDate(value, { long, time })}
        </span>
    );
}
