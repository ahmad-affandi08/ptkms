import { Head, router } from '@inertiajs/react';
import { IconInbox, IconPlus } from '@tabler/icons-react';
import { useEffect, useState } from 'react';
import {
    Btn,
    Card,
    Chip,
    Empty,
    Seg,
    Sheet,
    Tile,
    Title,
    mobileLayout,
    tglPendek,
} from '@/admin/mobile';
import { RequestForm } from './_form';
import type { FormKind, FormProps, FormUrls } from './_form';
import { DesktopLink, KINDS, ProgressRing, num, rentang } from './_parts';
import type { Kind, Tone } from './_parts';

type Item = {
    key: string;
    kind: Kind;
    title: string;
    from: string;
    to: string | null;
    detail: string | null;
    note: string | null;
    label: string;
    tone: Tone;
    url: string;
};
type Filter = 'all' | Kind;
type LeaveCard = {
    remaining: number;
    total: number | null;
    until: string | null;
} | null;

const SHEET_TITLE: Record<FormKind, string> = {
    leave: 'Ajukan cuti',
    overtime: 'Ajukan lembur',
    correction: 'Koreksi absensi',
    claim: 'Klaim biaya',
    loan: 'Ajukan pinjaman',
};

function LeaveSummary({ leave }: { leave: NonNullable<LeaveCard> }) {
    const { remaining, total, until } = leave;
    const expiry = until ? `, berlaku sampai ${tglPendek(until)}` : '';
    const text =
        total === null
            ? 'Belum ada hak cuti tahunan yang berlaku.'
            : remaining > total
              ? `${num(remaining)} hari, termasuk sisa tahun lalu${expiry}`
              : `${num(remaining)} dari ${num(total)} hari${expiry}`;

    return (
        <Card>
            <div className="m-row m-gap14">
                <ProgressRing value={total ? remaining / total : 0}>
                    <span
                        className="m-h1"
                        style={{ fontSize: 25, lineHeight: 1 }}
                    >
                        {num(remaining)}
                    </span>
                    <span className="m-xs" style={{ fontSize: 11 }}>
                        hari
                    </span>
                </ProgressRing>
                <div className="m-grow">
                    <div className="m-h3">Sisa cuti tahunan</div>
                    <div className="m-s m-mt4">{text}</div>
                </div>
            </div>
        </Card>
    );
}

function Row({ item }: { item: Item }) {
    const k = KINDS[item.kind];
    const sub = [rentang(item.from, item.to), item.detail, item.note]
        .filter(Boolean)
        .join(' · ');

    return (
        <Card href={item.url}>
            <div className="m-row m-gap12">
                <Tile icon={k.icon} tone={k.tone} />
                <div className="m-grow">
                    <div className="m-h3 m-trunc">{item.title}</div>
                    <div className="m-s m-mt4 m-trunc">{sub}</div>
                </div>
                <Chip tone={item.tone}>{item.label}</Chip>
            </div>
        </Card>
    );
}

export default function AjuanIndex({
    kind,
    limit,
    feed,
    leave,
    open,
    form,
    urls,
}: {
    kind: Filter;
    limit: number;
    feed: { items: Item[]; more: boolean };
    leave: LeaveCard;
    open: FormKind | null;
    form: FormProps;
    urls: FormUrls & { index: string };
}) {
    const [sheet, setSheet] = useState(open !== null);
    const [tab, setTab] = useState<FormKind>(open ?? 'leave');
    const [busy, setBusy] = useState(false);

    // Tautan dari Beranda/Absen (`?buat=`) membuka lembar langsung; query dibuang supaya tidak terbuka lagi saat kembali.
    useEffect(() => {
        if (open === null) {
            return;
        }

        const url = new URL(window.location.href);
        url.searchParams.delete('buat');
        router.replace({
            url: `${url.pathname}${url.search}`,
            preserveState: true,
            preserveScroll: true,
        });
    }, [open]);

    const visit = (data: Record<string, string | number>) =>
        router.get(urls.index, data, {
            only: ['kind', 'limit', 'feed'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });

    return (
        <>
            <Head title="Pengajuan" />
            <Title title="Pengajuan" />
            {leave && (
                <div className="m-mt12">
                    <LeaveSummary leave={leave} />
                </div>
            )}
            <div className="m-mt12">
                <Seg<Filter>
                    options={[
                        { value: 'all', label: 'Semua' },
                        { value: 'leave', label: 'Cuti' },
                        { value: 'overtime', label: 'Lembur' },
                        { value: 'correction', label: 'Koreksi' },
                        { value: 'trip', label: 'Dinas' },
                        { value: 'claim', label: 'Klaim' },
                        { value: 'loan', label: 'Pinjaman' },
                    ]}
                    value={kind}
                    onChange={(v) => visit(v === 'all' ? {} : { kind: v })}
                />
            </div>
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
                    icon={IconInbox}
                    title={
                        kind === 'all'
                            ? 'Belum ada pengajuan'
                            : `Belum ada pengajuan ${KINDS[kind].label.toLowerCase()}`
                    }
                    text="Ketuk Buat pengajuan untuk mengajukan cuti, lembur, koreksi absensi, klaim biaya, atau pinjaman."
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
            {(kind === 'trip' || kind === 'all') && (
                <div
                    className="m-mt16 m-row"
                    style={{ justifyContent: 'center' }}
                >
                    <DesktopLink href={urls.trip_create}>
                        Ajukan dinas di versi lengkap
                    </DesktopLink>
                </div>
            )}
            {/* Ruang agar baris terakhir tidak tertutup tombol melayang */}
            <div style={{ height: 72 }} />
            <button
                type="button"
                className="m-fab"
                onClick={() => setSheet(true)}
            >
                <IconPlus size={20} stroke={2.2} /> Buat pengajuan
            </button>
            <Sheet
                open={sheet}
                onClose={() => setSheet(false)}
                title={SHEET_TITLE[tab]}
            >
                <RequestForm
                    kind={tab}
                    onKind={setTab}
                    props={form}
                    urls={urls}
                    onDone={() => setSheet(false)}
                />
                <div
                    className="m-mt16 m-s m-center"
                    style={{ textAlign: 'center' }}
                >
                    Perjalanan dinas diajukan di versi lengkap.{' '}
                    <a
                        href={urls.trip_create}
                        style={{ color: 'var(--red)', fontWeight: 600 }}
                    >
                        Buka
                    </a>
                </div>
            </Sheet>
        </>
    );
}

AjuanIndex.layout = mobileLayout({ nav: true });
