import { Head, Link } from '@inertiajs/react';
import { Paper, SimpleGrid, Text } from '@mantine/core';
import { usePage } from '@inertiajs/react';
import { EmptyState, PageHeader } from '@/admin/components';
import type { AdminPageProps, DashboardCard } from '@/admin/lib/types';

type Section = { title: string; cards: DashboardCard[] };

// Nama warna gaya Filament dari server → palet Mantine.
const COLORS: Record<string, string> = {
    primary: 'signal',
    success: 'green',
    warning: 'orange',
    danger: 'red',
    info: 'cyan',
};

function StatCard({ card }: { card: DashboardCard }) {
    const body = (
        <Paper
            p="md"
            h="100%"
            className="relative overflow-hidden transition-shadow hover:shadow-[0_2px_8px_rgb(28_27_26/0.1)]"
        >
            <span
                aria-hidden
                className="absolute inset-y-0 left-0 w-[3px]"
                style={{
                    background: `var(--mantine-color-${COLORS[card.color ?? ''] ?? card.color ?? 'signal'}-6)`,
                }}
            />
            <Text size="xs" fw={600} c="dimmed" tt="uppercase" lts="0.05em">
                {card.label}
            </Text>
            <Text
                mt={4}
                fz={28}
                lh={1.1}
                fw={600}
                ff="var(--mantine-font-family-headings)"
                className="tnum"
            >
                {card.value}
            </Text>
            {card.description && (
                <Text size="xs" c="dimmed" mt={4}>
                    {card.description}
                </Text>
            )}
        </Paper>
    );

    return card.url ? (
        <Link href={card.url} className="block text-inherit no-underline">
            {body}
        </Link>
    ) : (
        body
    );
}

export default function Dashboard({ sections }: { sections: Section[] }) {
    const { auth } = usePage<AdminPageProps>().props;
    const visible = sections.filter((s) => s.cards.length > 0);

    return (
        <>
            <Head title="Dasbor" />
            <PageHeader
                title="Dasbor"
                description={
                    auth.user ? `Selamat datang, ${auth.user.name}.` : undefined
                }
            />
            {visible.length === 0 ? (
                <Paper>
                    <EmptyState
                        icon="layout-dashboard"
                        title="Belum ada ringkasan"
                        description="Ringkasan akan muncul di sini sesuai menu yang dapat Anda akses."
                    />
                </Paper>
            ) : (
                visible.map((s) => (
                    <section key={s.title} className="mb-6">
                        <h2 className="mb-2 font-display text-[0.8125rem] font-semibold tracking-[0.08em] text-(--color-steel) uppercase">
                            {s.title}
                        </h2>
                        <SimpleGrid
                            cols={{ base: 1, xs: 2, md: 3, xl: 4 }}
                            spacing="sm"
                        >
                            {s.cards.map((c) => (
                                <StatCard key={c.label} card={c} />
                            ))}
                        </SimpleGrid>
                    </section>
                ))
            )}
        </>
    );
}
