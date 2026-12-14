import { Head, Link, usePage } from '@inertiajs/react';
import {
    Anchor,
    Badge,
    Button,
    Chip,
    Group,
    Paper,
    Stack,
    Text,
    TextInput,
    Title,
} from '@mantine/core';
import {
    IconBrandWhatsapp,
    IconChevronRight,
    IconSearch,
} from '@tabler/icons-react';
import { useState } from 'react';
import { DateText, PageHeader } from '@/admin/components';
import { waLink } from '@/admin/help/rich';
import type { AdminPageProps } from '@/admin/lib/types';

type Card = {
    slug: string;
    title: string;
    category: string;
    category_label: string;
    steps_count: number;
    starter: boolean;
    common: boolean;
    problem: boolean;
    text: string;
    url: string;
};
type News = {
    title: string;
    summary: string | null;
    date: string | null;
    url: string;
};

function List({
    title,
    items,
    empty,
}: {
    title: string;
    items: Card[];
    empty?: string;
}) {
    if (items.length === 0 && !empty) {
        return null;
    }

    return (
        <Paper withBorder radius="md" p="md">
            <Title order={3} mb="xs">
                {title}
            </Title>
            {items.length === 0 && (
                <Text size="sm" c="dimmed">
                    {empty}
                </Text>
            )}
            {items.map((a) => (
                <Link
                    key={a.slug}
                    href={a.url}
                    className="flex items-center gap-3 border-t border-(--color-line) py-2.5 no-underline first:border-t-0"
                >
                    <span className="min-w-0 flex-1">
                        <Text size="sm" fw={500} c="dark">
                            {a.title}
                        </Text>
                        <Text size="xs" c="dimmed">
                            {a.category_label} · {a.steps_count} langkah
                        </Text>
                    </span>
                    <IconChevronRight
                        size={16}
                        className="text-(--color-steel)"
                    />
                </Link>
            ))}
        </Paper>
    );
}

export default function HelpIndex({
    articles,
    news,
    categories,
    whatsapp,
    manage_url,
}: {
    articles: Card[];
    news: News[];
    categories: Record<string, string>;
    whatsapp: string | null;
    manage_url: string | null;
}) {
    const { auth } = usePage<AdminPageProps>().props;
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState('semua');
    const words = search.trim().toLowerCase().split(/\s+/).filter(Boolean);
    const filtered = articles.filter(
        (a) =>
            (category === 'semua' || a.category === category) &&
            words.every((w) => a.text.includes(w)),
    );
    const browsing = words.length === 0 && category === 'semua';

    return (
        <>
            <Head title="Pusat Bantuan" />
            <PageHeader
                title="Pusat Bantuan"
                description="Jawaban singkat untuk pekerjaan sehari-hari, dipilih menurut hak akses Anda."
                actions={
                    manage_url && (
                        <Button
                            component={Link}
                            href={manage_url}
                            variant="default"
                        >
                            Kelola artikel
                        </Button>
                    )
                }
            />
            <TextInput
                size="md"
                leftSection={<IconSearch size={18} />}
                placeholder="Cari: faktur, rekonsiliasi, cuti, retur…"
                value={search}
                onChange={(e) => setSearch(e.currentTarget.value)}
                aria-label="Cari panduan"
                mb="sm"
            />
            <Chip.Group
                multiple={false}
                value={category}
                onChange={(v) => setCategory(v)}
            >
                <Group gap="xs" mb="md">
                    <Chip value="semua">Semua</Chip>
                    {Object.entries(categories).map(([key, label]) => (
                        <Chip key={key} value={key}>
                            {label}
                        </Chip>
                    ))}
                </Group>
            </Chip.Group>
            <div className="grid gap-4 lg:grid-cols-[1fr_1fr_320px]">
                {browsing ? (
                    <>
                        <Stack gap="md">
                            <List
                                title="Mulai dari sini"
                                items={articles.filter((a) => a.starter)}
                            />
                            <List
                                title="Masalah yang sering"
                                items={articles.filter((a) => a.problem)}
                            />
                        </Stack>
                        <Stack gap="md">
                            <List
                                title="Paling sering dicari"
                                items={articles.filter((a) => a.common)}
                            />
                            <List
                                title="Semua artikel"
                                items={articles.filter(
                                    (a) =>
                                        !a.starter && !a.common && !a.problem,
                                )}
                            />
                        </Stack>
                    </>
                ) : (
                    <div className="lg:col-span-2">
                        <List
                            title={`${filtered.length} artikel`}
                            items={filtered}
                            empty="Tidak ada artikel yang cocok. Coba kata lain atau tanya admin."
                        />
                    </div>
                )}
                <Stack gap="md">
                    {news.length > 0 && (
                        <Paper withBorder radius="md" p="md">
                            <Group gap="xs" mb="xs">
                                <Title order={3}>Yang baru</Title>
                                <Badge>{news.length}</Badge>
                            </Group>
                            {news.map((n) => (
                                <div
                                    key={n.url}
                                    className="border-t border-(--color-line) py-2 first:border-t-0"
                                >
                                    <Anchor
                                        component={Link}
                                        href={n.url}
                                        size="sm"
                                        fw={600}
                                    >
                                        {n.title}
                                    </Anchor>
                                    <Text size="xs" c="dimmed">
                                        {n.summary}{' '}
                                        {n.date && <DateText value={n.date} />}
                                    </Text>
                                </div>
                            ))}
                        </Paper>
                    )}
                    {whatsapp && (
                        <Paper withBorder radius="md" p="md">
                            <Title order={3} mb={4}>
                                Belum ketemu?
                            </Title>
                            <Text size="sm" c="dimmed" mb="sm">
                                Kirim pertanyaan ke admin lewat WhatsApp.
                            </Text>
                            <Button
                                component="a"
                                href={waLink(
                                    whatsapp,
                                    `Halo admin, saya ${auth.user?.name ?? ''} butuh bantuan.\nSaya mencari: ${search.trim() || '-'}`,
                                )}
                                target="_blank"
                                rel="noopener"
                                color="green"
                                leftSection={<IconBrandWhatsapp size={17} />}
                            >
                                Tanya admin
                            </Button>
                        </Paper>
                    )}
                </Stack>
            </div>
        </>
    );
}
