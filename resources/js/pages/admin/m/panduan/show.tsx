import { Head, Link, router } from '@inertiajs/react';
import {
    IconAlertTriangle,
    IconChevronRight,
    IconMessage,
    IconThumbDown,
    IconThumbUp,
} from '@tabler/icons-react';
import { useState } from 'react';
import { Rich } from '@/admin/help/rich';
import {
    AskAdmin,
    Btn,
    Card,
    Chip,
    Dock,
    Header,
    mobileLayout,
    Note,
    Section,
} from '@/admin/mobile';
import type { Contact } from '@/admin/mobile';

type Article = {
    slug: string;
    title: string;
    summary: string | null;
    category_label: string;
    steps: string[];
    tip: string | null;
    helpful: boolean | null;
};

export default function PanduanArticle({
    article,
    related,
    contact,
    urls,
}: {
    article: Article;
    related: { title: string; url: string }[];
    contact: Contact;
    urls: { index: string; feedback: string };
}) {
    const [ask, setAsk] = useState(false);
    const rate = (helpful: boolean) =>
        router.post(
            urls.feedback,
            { helpful },
            { preserveScroll: true, preserveState: true },
        );

    return (
        <>
            <Head title={article.title} />
            <Header
                title={article.category_label}
                subtitle="Panduan"
                back={urls.index}
            />
            <h1 className="m-h1" style={{ fontSize: 26, margin: 0 }}>
                {article.title}
            </h1>
            {article.summary && (
                <p className="m-s m-mt6" style={{ marginBottom: 0 }}>
                    {article.summary}
                </p>
            )}

            <ol style={{ listStyle: 'none', padding: 0, margin: '16px 0 0' }}>
                {article.steps.map((step, i) => (
                    <li
                        key={i}
                        className="m-row m-gap12 m-mt12"
                        style={{ alignItems: 'flex-start' }}
                    >
                        <span className="m-stepn" aria-hidden>
                            {i + 1}
                        </span>
                        <span style={{ fontSize: 16, lineHeight: 1.45 }}>
                            <Rich text={step} />
                        </span>
                    </li>
                ))}
            </ol>

            {article.tip && (
                <div className="m-mt16">
                    <Note tone="amber" icon={IconAlertTriangle}>
                        <Rich text={article.tip} />
                    </Note>
                </div>
            )}

            <Card className="m-mt16">
                <div className="m-row m-between m-gap8">
                    <span className="m-h3" style={{ fontSize: 15 }}>
                        Apakah ini membantu?
                    </span>
                    <span className="m-row m-gap8">
                        <button
                            type="button"
                            aria-pressed={article.helpful === true}
                            onClick={() => rate(true)}
                        >
                            <Chip
                                large
                                tone={
                                    article.helpful === true ? 'green' : 'gray'
                                }
                            >
                                <IconThumbUp size={16} /> Ya
                            </Chip>
                        </button>
                        <button
                            type="button"
                            aria-pressed={article.helpful === false}
                            onClick={() => rate(false)}
                        >
                            <Chip
                                large
                                tone={
                                    article.helpful === false ? 'red' : 'gray'
                                }
                            >
                                <IconThumbDown size={16} /> Tidak
                            </Chip>
                        </button>
                    </span>
                </div>
            </Card>

            {related.length > 0 && (
                <Section title="Terkait">
                    <Card flat>
                        {related.map((r) => (
                            <Link key={r.url} href={r.url} className="m-line">
                                <span className="m-grow">{r.title}</span>
                                <IconChevronRight size={18} color="#a8a29e" />
                            </Link>
                        ))}
                    </Card>
                </Section>
            )}

            {contact.whatsapp && (
                <Dock>
                    <Btn
                        variant="line"
                        icon={IconMessage}
                        onClick={() => setAsk(true)}
                    >
                        Masih bingung? Tanya admin
                    </Btn>
                </Dock>
            )}
            <AskAdmin
                open={ask}
                onClose={() => setAsk(false)}
                contact={contact}
                context={`Artikel: ${article.title}`}
            />
        </>
    );
}

PanduanArticle.layout = mobileLayout({ nav: false, dock: true });
