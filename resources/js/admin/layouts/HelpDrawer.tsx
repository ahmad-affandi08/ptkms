import { Link, usePage } from '@inertiajs/react';
import {
    ActionIcon,
    Anchor,
    Button,
    Divider,
    Drawer,
    Loader,
    Text,
    Title,
    Tooltip,
} from '@mantine/core';
import { IconHelp } from '@tabler/icons-react';
import { useState } from 'react';
import { ArticleBody } from '../help/ArticleBody';
import type { FullArticle } from '../help/ArticleBody';

type Item = FullArticle & { url: string; feedback_url: string };
type Payload = { articles: Item[]; index_url: string };

/** Tombol "?" di header: panel kanan berisi artikel untuk halaman yang sedang dibuka, tanpa meninggalkan halaman. */
export function HelpDrawer({
    contextUrl,
    indexUrl,
}: {
    contextUrl: string;
    indexUrl: string;
}) {
    const { component } = usePage();
    const [opened, setOpened] = useState(false);
    const [data, setData] = useState<Payload | null>(null);
    const [failed, setFailed] = useState(false);

    const open = async () => {
        setOpened(true);
        setData(null);
        setFailed(false);

        try {
            const res = await fetch(
                `${contextUrl}?${new URLSearchParams({ page: component })}`,
                {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );

            if (!res.ok) {
                throw new Error(String(res.status));
            }

            setData((await res.json()) as Payload);
        } catch {
            setFailed(true);
        }
    };

    return (
        <>
            <Tooltip label="Bantuan halaman ini">
                <ActionIcon
                    variant="subtle"
                    color="gray"
                    size="lg"
                    aria-label="Bantuan halaman ini"
                    onClick={() => void open()}
                >
                    <IconHelp size={21} />
                </ActionIcon>
            </Tooltip>
            <Drawer
                opened={opened}
                onClose={() => setOpened(false)}
                position="right"
                size="md"
                title="Bantuan halaman ini"
            >
                {!data && !failed && <Loader size="sm" />}
                {failed && (
                    <Text size="sm" c="red.8">
                        Panduan tidak bisa dimuat. Periksa sambungan, lalu coba
                        lagi.
                    </Text>
                )}
                {data && data.articles.length === 0 && (
                    <Text size="sm" c="dimmed" mb="md">
                        Belum ada panduan khusus untuk halaman ini. Cari di
                        Pusat Bantuan.
                    </Text>
                )}
                {data?.articles.map((a, i) => (
                    <div key={a.slug}>
                        {i > 0 && <Divider my="lg" />}
                        <Title order={3} mb="sm">
                            {a.title}
                        </Title>
                        <ArticleBody
                            article={a}
                            feedbackUrl={a.feedback_url}
                            onRated={(helpful) =>
                                setData(
                                    (d) =>
                                        d && {
                                            ...d,
                                            articles: d.articles.map((x) =>
                                                x.slug === a.slug
                                                    ? { ...x, helpful }
                                                    : x,
                                            ),
                                        },
                                )
                            }
                        />
                        <Anchor
                            component={Link}
                            href={a.url}
                            size="sm"
                            mt="sm"
                            display="inline-block"
                            onClick={() => setOpened(false)}
                        >
                            Buka halaman artikel
                        </Anchor>
                    </div>
                ))}
                <Button
                    component={Link}
                    href={data?.index_url ?? indexUrl}
                    variant="default"
                    fullWidth
                    mt="xl"
                    onClick={() => setOpened(false)}
                >
                    Buka Pusat Bantuan
                </Button>
            </Drawer>
        </>
    );
}
