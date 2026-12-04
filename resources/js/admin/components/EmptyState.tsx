import { Text } from '@mantine/core';
import type { ReactNode } from 'react';
import { EmptyIllustration } from './EmptyIllustration';

/**
 * Keadaan kosong yang ramah: ilustrasi, judul, keterangan, dan (opsional) tombol.
 * `variant="search"` untuk "tidak ada hasil"; `size="sm"` untuk kartu kecil (mis. tabel di dasbor).
 */
export function EmptyState({
    title = 'Belum ada data',
    description,
    variant = 'empty',
    size = 'md',
    action,
}: {
    title?: ReactNode;
    description?: ReactNode;
    variant?: 'empty' | 'search';
    size?: 'md' | 'sm';
    action?: ReactNode;
    /** @deprecated Diabaikan sejak ada ilustrasi; dibiarkan agar pemanggil lama tetap valid. */
    icon?: string;
}) {
    const small = size === 'sm';

    return (
        <div
            className={`flex flex-col items-center gap-1 px-4 text-center ${small ? 'py-5' : 'py-9'}`}
        >
            <EmptyIllustration variant={variant} width={small ? 112 : 168} />
            <Text fw={600} mt={small ? 0 : 4}>
                {title}
            </Text>
            {description && (
                <Text size={small ? 'xs' : 'sm'} c="dimmed" maw={420}>
                    {description}
                </Text>
            )}
            {action && <div className="mt-2">{action}</div>}
        </div>
    );
}
