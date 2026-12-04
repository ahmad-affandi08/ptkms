import { Text } from '@mantine/core';
import type { ReactNode } from 'react';

export type KeyValueItem = { label: string; value: ReactNode; wide?: boolean };

/** Daftar label-nilai untuk detail dokumen; `columns` (1-4) per layar lebar, satu kolom di ponsel. Nilai kosong tampil `-`. */
export function KeyValue({
    items,
    columns = 2,
}: {
    items: KeyValueItem[];
    columns?: 1 | 2 | 3 | 4;
}) {
    const cols = {
        1: 'md:grid-cols-1',
        2: 'md:grid-cols-2',
        3: 'md:grid-cols-3',
        4: 'md:grid-cols-4',
    }[columns];

    return (
        <dl className={`grid grid-cols-1 gap-x-6 gap-y-3 ${cols}`}>
            {items.map((it) => (
                <div
                    key={it.label}
                    className={it.wide ? 'md:col-span-full' : ''}
                >
                    <Text
                        component="dt"
                        size="xs"
                        c="dimmed"
                        tt="uppercase"
                        fw={600}
                        lts="0.04em"
                    >
                        {it.label}
                    </Text>
                    <dd className="m-0 mt-0.5 text-[0.875rem] break-words">
                        {it.value === null ||
                        it.value === undefined ||
                        it.value === '' ? (
                            <span className="text-stone-400">-</span>
                        ) : (
                            it.value
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
