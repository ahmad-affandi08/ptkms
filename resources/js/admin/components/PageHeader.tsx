import { Link } from '@inertiajs/react';
import { Anchor, Breadcrumbs, Group, Text, Title } from '@mantine/core';
import type { ReactNode } from 'react';

export type Crumb = { label: string; url?: string };

/** Judul halaman: breadcrumb, judul, deskripsi, dan slot tombol aksi di kanan (turun ke bawah di ponsel). */
export function PageHeader({
    title,
    description,
    breadcrumbs,
    actions,
}: {
    title: ReactNode;
    description?: ReactNode;
    breadcrumbs?: Crumb[];
    actions?: ReactNode;
}) {
    return (
        <div className="mb-4 border-b border-(--mantine-color-gray-2) pb-3 print:hidden">
            {breadcrumbs && breadcrumbs.length > 0 && (
                <Breadcrumbs
                    separator="/"
                    mb={4}
                    styles={{ separator: { margin: '0 6px' } }}
                >
                    {breadcrumbs.map((c) =>
                        c.url ? (
                            <Anchor
                                key={c.label}
                                component={Link}
                                href={c.url}
                                size="xs"
                                c="dimmed"
                            >
                                {c.label}
                            </Anchor>
                        ) : (
                            <Text key={c.label} size="xs" c="dimmed">
                                {c.label}
                            </Text>
                        ),
                    )}
                </Breadcrumbs>
            )}
            <Group
                justify="space-between"
                align="flex-end"
                gap="sm"
                wrap="wrap"
            >
                <div className="min-w-0">
                    <Title order={1}>{title}</Title>
                    {description && (
                        <Text size="sm" c="dimmed" mt={2}>
                            {description}
                        </Text>
                    )}
                </div>
                {actions && (
                    <Group gap="xs" wrap="wrap">
                        {actions}
                    </Group>
                )}
            </Group>
        </div>
    );
}
