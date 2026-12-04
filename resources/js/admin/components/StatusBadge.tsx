import { Badge } from '@mantine/core';
import type { StatusMap } from '../lib/types';

/** Lencana status dari peta `{nilai: {label, color}}`; nilai yang tak ada di peta tampil abu-abu apa adanya. */
export function StatusBadge({
    value,
    map,
    size = 'sm',
}: {
    value: string | null | undefined;
    map: StatusMap;
    size?: 'xs' | 'sm' | 'md';
}) {
    if (value === null || value === undefined || value === '') {
        return <span className="text-stone-400">-</span>;
    }

    const s = map[value] ?? { label: value, color: 'gray' };

    return (
        <Badge variant="light" color={s.color} size={size} radius="sm">
            {s.label}
        </Badge>
    );
}
