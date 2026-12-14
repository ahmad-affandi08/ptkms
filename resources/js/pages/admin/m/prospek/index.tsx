import { Head, Link } from '@inertiajs/react';
import { IconFilter, IconPlus } from '@tabler/icons-react';
import {
    Btn,
    Card,
    Chip,
    Empty,
    Section,
    Title,
    cx,
    mobileLayout,
    rupiah,
    tglPendek,
} from '@/admin/mobile';

type Stage = { key: string; label: string; count: number; total: number };
type Item = {
    id: number;
    title: string;
    customer: string;
    stage: string;
    amount: number;
    expected_close: string | null;
    overdue: boolean;
    owner: string | null;
    url: string;
};

export default function Prospek({
    stage,
    funnel,
    items,
    more,
    urls,
}: {
    stage: string | null;
    funnel: Stage[];
    items: Item[];
    more: boolean;
    urls: { index: string; create: string | null };
}) {
    const running = funnel.filter((s) => s.key !== 'won' && s.key !== 'lost');
    const max = Math.max(1, ...running.map((s) => s.count));
    const selected = funnel.find((s) => s.key === stage);

    return (
        <>
            <Head title="Prospek" />
            <Title
                title="Prospek"
                subtitle={`${running.reduce((n, s) => n + s.count, 0)} berjalan · ${rupiah(running.reduce((n, s) => n + s.total, 0))}`}
            />
            {urls.create && (
                <Btn href={urls.create} icon={IconPlus} className="m-mt16">
                    Prospek baru
                </Btn>
            )}

            <Card flat className="m-mt16">
                {funnel.map((s) => (
                    <Link
                        key={s.key}
                        href={
                            s.key === stage
                                ? urls.index
                                : `${urls.index}?tahap=${s.key}`
                        }
                        preserveScroll
                        className="m-line"
                        aria-current={s.key === stage ? 'true' : undefined}
                    >
                        <div className="m-grow">
                            <div className="m-row m-between m-gap10">
                                <span
                                    className={cx(
                                        'm-h3',
                                        s.key === stage && 'm-on-stage',
                                    )}
                                >
                                    {s.label}
                                </span>
                                <span className="m-xs">{rupiah(s.total)}</span>
                            </div>
                            {s.key !== 'won' && s.key !== 'lost' && (
                                <div className="m-funnel">
                                    <i
                                        style={{
                                            width: `${(s.count / max) * 100}%`,
                                        }}
                                    />
                                </div>
                            )}
                        </div>
                        <span className="m-num m-funnel-n">{s.count}</span>
                    </Link>
                ))}
            </Card>

            <Section
                title={selected ? selected.label : 'Yang sedang berjalan'}
                action={
                    stage ? (
                        <Link href={urls.index} preserveScroll>
                            Semua berjalan
                        </Link>
                    ) : undefined
                }
            >
                {items.length === 0 ? (
                    <Empty
                        icon={IconFilter}
                        title="Belum ada prospek"
                        text="Prospek yang Anda catat muncul di sini."
                    />
                ) : (
                    <div className="m-col m-gap10">
                        {items.map((i) => (
                            <Card key={i.id} href={i.url}>
                                <div className="m-row m-between m-gap10">
                                    <span className="m-h3 m-trunc">
                                        {i.customer}
                                    </span>
                                    <Chip tone={i.overdue ? 'red' : 'blue'}>
                                        {i.stage}
                                    </Chip>
                                </div>
                                <div className="m-s m-mt4">{i.title}</div>
                                <div className="m-xs m-mt6">
                                    {rupiah(i.amount)}
                                    {i.expected_close &&
                                        ` · target ${tglPendek(i.expected_close)}${i.overdue ? ' (lewat)' : ''}`}
                                    {i.owner && ` · ${i.owner}`}
                                </div>
                            </Card>
                        ))}
                        {more && (
                            <div className="m-xs">
                                Hanya 100 teratas. Pilih tahap untuk
                                mempersempit.
                            </div>
                        )}
                    </div>
                )}
            </Section>
        </>
    );
}

Prospek.layout = mobileLayout();
