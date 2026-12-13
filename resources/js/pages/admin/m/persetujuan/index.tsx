import { Head, router } from '@inertiajs/react';
import { IconChecks, IconExternalLink } from '@tabler/icons-react';
import { useState } from 'react';
import {
    Btn,
    Card,
    Chip,
    Empty,
    Tile,
    Title,
    mobileLayout,
} from '@/admin/mobile';
import { FilterBar, KINDS } from './_parts';
import type { Kind } from './_parts';

type Item = {
    key: string;
    kind: Kind;
    title: string;
    who: string | null;
    sub: string | null;
    amount: string | null;
    age: string;
    late: boolean;
    url: string;
    external: boolean;
};
type Filter = { value: string; label: string; count: number };

function Row({ item }: { item: Item }) {
    const k = KINDS[item.kind];
    const body = (
        <div className="m-row m-gap12" style={{ alignItems: 'flex-start' }}>
            <Tile icon={k.icon} tone={k.tone} />
            <div className="m-grow" style={{ minWidth: 0 }}>
                <div className="m-h3 m-trunc">{item.title}</div>
                {item.who && (
                    <div className="m-s m-mt4 m-trunc">{item.who}</div>
                )}
                {item.sub && <div className="m-xs m-trunc">{item.sub}</div>}
                <div
                    className="m-xs m-mt4"
                    style={{
                        color: item.late ? 'var(--red)' : undefined,
                        fontWeight: item.late ? 600 : undefined,
                    }}
                >
                    Menunggu {item.age}
                </div>
            </div>
            <div
                className="m-col"
                style={{ alignItems: 'flex-end', gap: 6, flex: 'none' }}
            >
                {item.amount && (
                    <span
                        style={{
                            fontWeight: 700,
                            fontSize: 15,
                            fontVariantNumeric: 'tabular-nums',
                        }}
                    >
                        {item.amount}
                    </span>
                )}
                {item.external && (
                    <IconExternalLink
                        size={18}
                        color="var(--s5)"
                        aria-label="Dibuka di tampilan lengkap"
                    />
                )}
            </div>
        </div>
    );

    // Tanda tangan voucher butuh unggah QR: dibuka di tampilan desktop (muat ulang penuh).
    return item.external ? (
        <a className="m-card" href={item.url}>
            {body}
        </a>
    ) : (
        <Card href={item.url}>{body}</Card>
    );
}

export default function PersetujuanIndex({
    kind,
    limit,
    total,
    filters,
    feed,
    urls,
}: {
    kind: string;
    limit: number;
    total: number;
    filters: Filter[];
    feed: { items: Item[]; more: boolean };
    urls: { index: string };
}) {
    const [busy, setBusy] = useState(false);

    const visit = (data: Record<string, string | number>) =>
        router.get(urls.index, data, {
            only: ['kind', 'limit', 'feed', 'filters', 'total'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });

    const current = filters.find((f) => f.value === kind);

    return (
        <>
            <Head title="Persetujuan" />
            <Title
                title="Persetujuan"
                subtitle={
                    total > 0
                        ? `${total} menunggu keputusan Anda, yang paling lama menunggu di atas`
                        : 'Tidak ada yang menunggu keputusan Anda'
                }
                right={
                    total > 0 ? (
                        <Chip tone="amber" large>
                            {total}
                        </Chip>
                    ) : undefined
                }
            />
            {filters.length > 1 && (
                <div className="m-mt12">
                    <FilterBar
                        options={[
                            { value: 'all', label: 'Semua', count: total },
                            ...filters,
                        ]}
                        value={kind}
                        onChange={(v) => visit(v === 'all' ? {} : { kind: v })}
                    />
                </div>
            )}
            <div
                className="m-list m-mt12"
                style={{ opacity: busy ? 0.6 : 1 }}
                aria-busy={busy}
            >
                {feed.items.map((item) => (
                    <Row key={item.key} item={item} />
                ))}
            </div>
            {feed.items.length === 0 && (
                <Empty
                    icon={IconChecks}
                    title={
                        kind === 'all' || !current
                            ? 'Semua sudah diputuskan'
                            : `Tidak ada ${current.label.toLowerCase()} yang menunggu`
                    }
                    text="Pengajuan baru muncul di sini dan Anda mendapat notifikasi."
                />
            )}
            {feed.more && (
                <div className="m-mt16">
                    <Btn
                        variant="line"
                        loading={busy}
                        onClick={() =>
                            visit({
                                ...(kind === 'all' ? {} : { kind }),
                                limit: limit + 40,
                            })
                        }
                    >
                        Muat lebih banyak
                    </Btn>
                </div>
            )}
            <div style={{ height: 16 }} />
        </>
    );
}

PersetujuanIndex.layout = mobileLayout({ nav: true });
