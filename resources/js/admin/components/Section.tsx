import { Group, Paper, Text } from '@mantine/core';
import type { ReactNode } from 'react';

/** Kartu berjudul untuk mengelompokkan isi halaman (detail dokumen, bagian formulir). `flush` membuang padding isi (untuk tabel). */
export function Section({
    title,
    description,
    actions,
    flush,
    children,
}: {
    title?: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    flush?: boolean;
    children: ReactNode;
}) {
    return (
        <Paper mb="md" radius="md">
            {(title || actions) && (
                <Group
                    justify="space-between"
                    px="md"
                    py="xs"
                    className="border-b border-(--mantine-color-gray-2)"
                    wrap="nowrap"
                >
                    <div className="min-w-0">
                        <Text
                            fw={600}
                            ff="var(--mantine-font-family-headings)"
                            fz="md"
                        >
                            {title}
                        </Text>
                        {description && (
                            <Text size="xs" c="dimmed">
                                {description}
                            </Text>
                        )}
                    </div>
                    {actions && <Group gap="xs">{actions}</Group>}
                </Group>
            )}
            <div className={flush ? '' : 'p-3 md:p-4'}>{children}</div>
        </Paper>
    );
}
