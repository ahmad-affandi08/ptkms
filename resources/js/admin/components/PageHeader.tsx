import { Link } from '@inertiajs/react';
import { Anchor, Breadcrumbs, Button, Group, Text, Title } from '@mantine/core';
import { IconPrinter } from '@tabler/icons-react';
import type { ReactNode } from 'react';

export type Crumb = { label: string; url?: string };

/** Judul halaman: breadcrumb, judul, deskripsi, dan slot tombol aksi di kanan (turun ke bawah di ponsel). */
export function PageHeader({
    title,
    description,
    breadcrumbs,
    actions,
    printable,
}: {
    title: ReactNode;
    description?: ReactNode;
    breadcrumbs?: Crumb[];
    actions?: ReactNode;
    /** Tambah tombol Cetak (laporan); kop laporan tampil saat dicetak. */
    printable?: boolean;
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
                {/* Deskripsi panjang menyempit dulu sebelum tombol aksi turun ke baris berikutnya. */}
                <div className="min-w-0 flex-[1_1_20rem]">
                    <Title order={1}>{title}</Title>
                    {description && (
                        <Text size="sm" c="dimmed" mt={2}>
                            {description}
                        </Text>
                    )}
                </div>
                {(actions || printable) && (
                    <Group gap="xs" wrap="wrap">
                        {actions}
                        {printable && (
                            <Button
                                variant="default"
                                leftSection={<IconPrinter size={16} />}
                                onClick={() => window.print()}
                            >
                                Cetak
                            </Button>
                        )}
                    </Group>
                )}
            </Group>
        </div>
    );
}
