import { Head, Link, usePage } from '@inertiajs/react';
import { Anchor, Button, Paper, Text, Title } from '@mantine/core';
import { IconBrandWhatsapp } from '@tabler/icons-react';
import { PageHeader } from '@/admin/components';
import { ArticleBody } from '@/admin/help/ArticleBody';
import type { FullArticle } from '@/admin/help/ArticleBody';
import { waLink } from '@/admin/help/rich';
import type { AdminPageProps } from '@/admin/lib/types';

export default function HelpShow({
    article,
    related,
    whatsapp,
    urls,
}: {
    article: FullArticle & { category_label: string };
    related: { title: string; url: string }[];
    whatsapp: string | null;
    urls: { index: string; feedback: string };
}) {
    const { auth } = usePage<AdminPageProps>().props;

    return (
        <>
            <Head title={article.title} />
            <PageHeader
                title={article.title}
                description={article.summary ?? undefined}
                breadcrumbs={[
                    { label: 'Pusat Bantuan', url: urls.index },
                    { label: article.category_label },
                ]}
            />
            <div className="grid max-w-5xl gap-4 lg:grid-cols-[1fr_300px]">
                <Paper withBorder radius="md" p="lg">
                    <ArticleBody
                        article={article}
                        feedbackUrl={urls.feedback}
                    />
                </Paper>
                <div className="flex flex-col gap-4">
                    {related.length > 0 && (
                        <Paper withBorder radius="md" p="md">
                            <Title order={3} mb="xs">
                                Artikel terkait
                            </Title>
                            {related.map((r) => (
                                <Anchor
                                    key={r.url}
                                    component={Link}
                                    href={r.url}
                                    size="sm"
                                    display="block"
                                    py={4}
                                >
                                    {r.title}
                                </Anchor>
                            ))}
                        </Paper>
                    )}
                    {whatsapp && (
                        <Paper withBorder radius="md" p="md">
                            <Text size="sm" mb="sm">
                                Masih bingung?
                            </Text>
                            <Button
                                component="a"
                                href={waLink(
                                    whatsapp,
                                    `Halo admin, saya ${auth.user?.name ?? ''} butuh bantuan.\nArtikel: ${article.title}`,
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
                </div>
            </div>
        </>
    );
}
