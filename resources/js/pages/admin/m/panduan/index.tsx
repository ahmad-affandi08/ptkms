import { Head, Link, usePage } from '@inertiajs/react';
import {
    IconBook,
    IconCamera,
    IconCheck,
    IconChevronRight,
    IconClock,
    IconDeviceMobile,
    IconFileText,
    IconHelp,
    IconMessage,
    IconSearch,
    IconTool,
    IconWallet,
    IconX,
} from '@tabler/icons-react';
import { useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import {
    AskAdmin,
    Btn,
    Card,
    Chip,
    Empty,
    Header,
    isInstalled,
    mobileLayout,
    Section,
    Tile,
    usePermission,
} from '@/admin/mobile';
import type { Contact, MobileProps } from '@/admin/mobile';

type Article = {
    slug: string;
    title: string;
    category: string;
    category_label: string;
    steps_count: number;
    starter: boolean;
    common: boolean;
    problem: boolean;
    announced_on: string | null;
    text: string;
    url: string;
};

type Icon = ComponentType<{ size?: number; stroke?: number }>;

const ICONS: Record<
    string,
    [Icon, 'red' | 'green' | 'amber' | 'blue' | 'gray']
> = {
    absen: [IconClock, 'red'],
    servis: [IconTool, 'blue'],
    pengajuan: [IconFileText, 'amber'],
    gaji: [IconWallet, 'green'],
    mulai: [IconDeviceMobile, 'gray'],
    gudang: [IconCamera, 'blue'],
};

/** Judul dengan kata yang dicari disorot. */
function Marked({ text, words }: { text: string; words: string[] }) {
    if (words.length === 0) {
        return <>{text}</>;
    }

    const pattern = new RegExp(
        `(${words.map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})`,
        'gi',
    );

    return (
        <>
            {text
                .split(pattern)
                .map((part, i) =>
                    i % 2 === 1 ? <mark key={i}>{part}</mark> : part,
                )}
        </>
    );
}

function Lines({ items, words = [] }: { items: Article[]; words?: string[] }) {
    return (
        <Card flat>
            {items.map((a) => (
                <Link key={a.slug} href={a.url} className="m-line">
                    <span className="m-grow">
                        <span style={{ display: 'block', fontWeight: 500 }}>
                            <Marked text={a.title} words={words} />
                        </span>
                        <span className="m-xs">
                            {a.category_label} · {a.steps_count} langkah
                        </span>
                    </span>
                    <IconChevronRight size={18} color="#a8a29e" />
                </Link>
            ))}
        </Card>
    );
}

function Check({
    done,
    label,
    action,
}: {
    done: boolean;
    label: string;
    action?: ReactNode;
}) {
    return (
        <div className="m-line">
            <span
                className={done ? 'm-ck m-on' : 'm-ck'}
                aria-label={done ? 'Sudah' : 'Belum'}
            >
                {done && <IconCheck size={15} stroke={3} />}
            </span>
            <span
                className="m-grow"
                style={{
                    fontSize: 15.5,
                    fontWeight: 500,
                    color: done ? 'var(--s5)' : undefined,
                }}
            >
                {label}
            </span>
            {!done && action}
        </div>
    );
}

export default function Panduan({
    articles,
    role,
    has_clocked,
    contact,
    urls,
}: {
    articles: Article[];
    role: string | null;
    has_clocked: boolean | null;
    contact: Contact;
    urls: { check: string; absen: string | null };
}) {
    const { mobile } = usePage<{ mobile: MobileProps }>().props;
    const [search, setSearch] = useState('');
    const [ask, setAsk] = useState(false);
    const [location] = usePermission('geolocation');
    const [installed] = useState(isInstalled);
    const words = search.trim().toLowerCase().split(/\s+/).filter(Boolean);
    const found = articles.filter((a) =>
        words.every((w) => a.text.includes(w)),
    );

    const checks = [
        { done: installed, label: 'Pasang di layar utama', slug: 'pasang' },
        ...(has_clocked === null
            ? []
            : [
                  {
                      done: location === 'granted',
                      label: 'Izinkan lokasi',
                      slug: 'lokasi',
                  },
                  {
                      done: has_clocked,
                      label: 'Coba absen pertama',
                      slug: 'absen',
                  },
              ]),
    ];
    const done = checks.filter((c) => c.done).length;
    const starters = articles.filter((a) => a.starter);
    const common = articles.filter((a) => a.common);
    const problems = articles.filter((a) => a.problem);
    const rest = articles.filter((a) => !a.starter && !a.common && !a.problem);
    const home =
        mobile.tabs.find((t) => t.key === 'saya')?.url ?? mobile.tabs[0]?.url;

    return (
        <>
            <Head title="Panduan" />
            <Header
                title="Panduan"
                subtitle={role ? `Untuk peran Anda: ${role}` : null}
                back={home}
            />

            <div
                className="m-field"
                style={{ display: 'flex', alignItems: 'center', gap: 10 }}
            >
                <IconSearch size={20} color="#a8a29e" />
                <input
                    type="search"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Cari: absen, cuti, slip…"
                    aria-label="Cari panduan"
                    style={{ margin: 0 }}
                />
                {search && (
                    <button
                        type="button"
                        aria-label="Hapus pencarian"
                        onClick={() => setSearch('')}
                    >
                        <IconX size={18} color="#a8a29e" />
                    </button>
                )}
            </div>

            {words.length > 0 ? (
                <div className="m-mt12">
                    <div className="m-s">
                        {found.length} hasil untuk “{search.trim()}”
                    </div>
                    <div className="m-mt8">
                        {found.length > 0 ? (
                            <Lines items={found} words={words} />
                        ) : (
                            <Empty
                                icon={IconHelp}
                                title="Tidak ketemu"
                                text="Coba kata lain, atau tanya admin."
                            />
                        )}
                    </div>
                </div>
            ) : (
                <>
                    <Card className="m-mt12">
                        <div className="m-row m-between">
                            <div className="m-h3">Mulai dari sini</div>
                            <Chip
                                tone={
                                    done === checks.length ? 'green' : 'amber'
                                }
                            >
                                {done} dari {checks.length}
                            </Chip>
                        </div>
                        <div className="m-mt6">
                            {checks.map((c) => (
                                <Check
                                    key={c.slug}
                                    done={c.done}
                                    label={c.label}
                                    action={
                                        c.slug === 'absen' && urls.absen ? (
                                            <Link href={urls.absen}>
                                                <Chip tone="red">Buka</Chip>
                                            </Link>
                                        ) : (
                                            <Link href={urls.check}>
                                                <Chip tone="red">Atur</Chip>
                                            </Link>
                                        )
                                    }
                                />
                            ))}
                        </div>
                    </Card>

                    <Link
                        href={urls.check}
                        className="m-card m-row m-gap12 m-mt12"
                        style={{ padding: '13px 14px' }}
                    >
                        <Tile icon={IconDeviceMobile} tone="green" />
                        <span className="m-grow">
                            <span className="m-h3" style={{ display: 'block' }}>
                                Cek HP saya
                            </span>
                            <span className="m-xs">
                                Internet, lokasi, kamera, pemasangan
                            </span>
                        </span>
                        <IconChevronRight size={18} color="#a8a29e" />
                    </Link>

                    {starters.length > 0 && (
                        <Section title="Untuk pemula">
                            <Lines items={starters} />
                        </Section>
                    )}
                    {common.length > 0 && (
                        <Section title="Tugas umum">
                            <div className="m-tg2">
                                {common.map((a) => {
                                    const [icon, tone] = ICONS[a.category] ?? [
                                        IconBook,
                                        'gray',
                                    ];

                                    return (
                                        <Link key={a.slug} href={a.url}>
                                            <Tile
                                                icon={icon}
                                                tone={tone}
                                                size="sm"
                                            />
                                            {a.title}
                                        </Link>
                                    );
                                })}
                            </div>
                        </Section>
                    )}
                    {problems.length > 0 && (
                        <Section title="Masalah yang sering">
                            <Lines items={problems} />
                        </Section>
                    )}
                    {rest.length > 0 && (
                        <Section title="Lainnya">
                            <Lines items={rest} />
                        </Section>
                    )}
                </>
            )}

            {contact.whatsapp && (
                <div className="m-mt16">
                    <Btn
                        variant="line"
                        icon={IconMessage}
                        onClick={() => setAsk(true)}
                    >
                        Masih bingung? Tanya admin
                    </Btn>
                </div>
            )}
            <AskAdmin
                open={ask}
                onClose={() => setAsk(false)}
                contact={contact}
                context={`Halaman: Panduan${search.trim() ? `, mencari "${search.trim()}"` : ''}`}
            />
        </>
    );
}

Panduan.layout = mobileLayout();
