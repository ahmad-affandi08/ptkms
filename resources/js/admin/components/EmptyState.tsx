import { Text } from '@mantine/core';
import type { ReactNode } from 'react';
import { Icon } from './icon';

/** Keadaan kosong yang ramah: ikon, judul, keterangan, dan (opsional) tombol. */
export function EmptyState({
    title = 'Belum ada data',
    description,
    icon = 'inbox',
    action,
}: {
    title?: ReactNode;
    description?: ReactNode;
    icon?: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-1 px-4 py-10 text-center">
            <span className="mb-1 grid size-11 place-items-center rounded-full bg-(--mantine-color-gray-1) text-(--mantine-color-gray-6)">
                <Icon name={icon} size={22} />
            </span>
            <Text fw={600}>{title}</Text>
            {description && (
                <Text size="sm" c="dimmed" maw={420}>
                    {description}
                </Text>
            )}
            {action && <div className="mt-2">{action}</div>}
        </div>
    );
}
