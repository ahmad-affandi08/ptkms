import { Head, Link } from '@inertiajs/react';
import { Button, Collapse, Paper, SimpleGrid, Text } from '@mantine/core';
import { IconChevronDown } from '@tabler/icons-react';
import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { EmptyState, PageHeader } from '@/admin/components';
import {
    ChartCard,
    KpiCard,
    TableCard,
    TaskList,
} from '@/admin/dashboard/Widgets';
import type {
    AdminPageProps,
    DashboardCard,
    DashChart,
    DashKpi,
    DashTable,
    DashTask,
} from '@/admin/lib/types';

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

export default function Dashboard({
    kpis,
    tasks,
    charts,
    tables,
    sections,
}: {
    kpis: DashKpi[];
    tasks: DashTask[];
    charts: DashChart[];
    tables: DashTable[];
    sections: Section[];
}) {
    const { auth } = usePage<AdminPageProps>().props;
    const [showCards, setShowCards] = useState(false);
    const visible = sections.filter((s) => s.cards.length > 0);
    const top = kpis.slice(0, 4);
    const [lead, ...restCharts] = charts;
    const empty =
        top.length + tasks.length + charts.length + tables.length === 0 &&
        visible.length === 0;
    const today = new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'full',
    }).format(new Date());

    return (
        <>
            <Head title="Dasbor" />
            <PageHeader
                title="Dasbor"
                description={
                    auth.user
                        ? `Selamat datang, ${auth.user.name}. ${today}.`
                        : today
                }
            />
            {empty ? (
                <Paper>
                    <EmptyState
                        icon="layout-dashboard"
                        title="Belum ada ringkasan"
                        description="Ringkasan akan muncul di sini sesuai menu yang dapat Anda akses."
                    />
                </Paper>
            ) : (
                <div className="grid gap-4">
                    {top.length > 0 && (
                        <SimpleGrid
                            cols={{ base: 1, xs: 2, lg: 4 }}
                            spacing="sm"
                        >
                            {top.map((k) => (
                                <KpiCard key={k.label} kpi={k} />
                            ))}
                        </SimpleGrid>
                    )}

                    {(tasks.length > 0 || lead) && (
                        <div className="grid gap-4 lg:grid-cols-3">
                            {(tasks.length > 0 || charts.length > 0) && (
                                <TaskList tasks={tasks} />
                            )}
                            {lead && (
                                <div className="lg:col-span-2">
                                    <ChartCard chart={lead} />
                                </div>
                            )}
                        </div>
                    )}

                    {restCharts.length > 0 && (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {restCharts.map((c) => (
                                <ChartCard key={c.key} chart={c} />
                            ))}
                        </div>
                    )}

                    {tables.length > 0 && (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {tables.map((t) => (
                                <TableCard key={t.title} table={t} />
                            ))}
                        </div>
                    )}

                    {visible.length > 0 && (
                        <div>
                            <Button
                                variant="subtle"
                                color="gray"
                                size="xs"
                                onClick={() => setShowCards((o) => !o)}
                                rightSection={
                                    <IconChevronDown
                                        size={14}
                                        className={
                                            showCards ? 'rotate-180' : ''
                                        }
                                    />
                                }
                            >
                                Ringkasan per modul
                            </Button>
                            <Collapse expanded={showCards}>
                                {visible.map((s) => (
                                    <section key={s.title} className="mt-3">
                                        <h2 className="mb-2 font-display text-[0.8125rem] font-semibold tracking-[0.08em] text-(--color-steel) uppercase">
                                            {s.title}
                                        </h2>
                                        <SimpleGrid
                                            cols={{
                                                base: 1,
                                                xs: 2,
                                                md: 3,
                                                xl: 4,
                                            }}
                                            spacing="sm"
                                        >
                                            {s.cards.map((c) => (
                                                <StatCard
                                                    key={c.label}
                                                    card={c}
                                                />
                                            ))}
                                        </SimpleGrid>
                                    </section>
                                ))}
                            </Collapse>
                        </div>
                    )}
                </div>
            )}
        </>
    );
}
