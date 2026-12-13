import { Head, router } from '@inertiajs/react';
import { IconExternalLink, IconPaperclip } from '@tabler/icons-react';
import { useState } from 'react';
import {
    Btn,
    Card,
    Chip,
    Dock,
    Header,
    Section,
    mobileLayout,
} from '@/admin/mobile';
import { ConfirmSheet, KINDS, RejectSheet } from './_parts';
import type { Kind, Tone } from './_parts';

type Props = {
    kind: Exclude<Kind, 'sign'>;
    title: string;
    who: string | null;
    status_label: string;
    tone: Tone;
    since: string | null;
    hero: { label: string; value: string; sub: string | null } | null;
    rows: [string, string][];
    lines_title: string | null;
    lines: { name: string; sub: string | null; amount: string }[];
    totals: { label: string; value: string; strong: boolean }[];
    attachments: { id: number; name: string; url: string }[];
    history: {
        label: string;
        at: string | null;
        by: string | null;
        note: string | null;
    }[];
    confirm: string | null;
    note_max: number;
    decision: { reject: string; note: string };
    urls: { index: string; approve: string; reject: string; desktop: string };
};

export default function PersetujuanShow({
    kind,
    title,
    who,
    status_label,
    tone,
    since,
    hero,
    rows,
    lines_title,
    lines,
    totals,
    attachments,
    history,
    confirm,
    note_max,
    decision,
    urls,
}: Props) {
    const [approving, setApproving] = useState(false);
    const [rejecting, setRejecting] = useState(false);
    const [busy, setBusy] = useState<'approve' | 'reject' | null>(null);
    const [note, setNote] = useState('');
    const [error, setError] = useState<string | undefined>();

    const approve = () =>
        router.post(
            urls.approve,
            {},
            {
                onStart: () => setBusy('approve'),
                onFinish: () => {
                    setBusy(null);
                    setApproving(false);
                },
            },
        );

    const reject = () => {
        setError(undefined);
        router.post(
            urls.reject,
            { note },
            {
                preserveScroll: true,
                onStart: () => setBusy('reject'),
                onError: (e) => setError(e.note),
                onFinish: () => setBusy(null),
            },
        );
    };

    return (
        <>
            <Head title={title} />
            <Header
                title={title}
                subtitle={who ?? KINDS[kind].label}
                back={urls.index}
                right={<Chip tone={tone}>{status_label}</Chip>}
            />
            {hero && (
                <Card>
                    <div className="m-xs">{hero.label}</div>
                    <div
                        className="m-h1 m-mt4"
                        style={{ fontVariantNumeric: 'tabular-nums' }}
                    >
                        {hero.value}
                    </div>
                    {hero.sub && <div className="m-s m-mt4">{hero.sub}</div>}
                </Card>
            )}
            <div className={hero ? 'm-mt12' : undefined}>
                <Card>
                    {who && (
                        <>
                            <div className="m-xs">{KINDS[kind].label}</div>
                            <div className="m-h3 m-mt4">{who}</div>
                            {since && (
                                <div className="m-xs m-mt4">
                                    Menunggu sejak {since}
                                </div>
                            )}
                            <div className="m-hr" />
                        </>
                    )}
                    {rows.map(([k, v]) => (
                        <div
                            className="m-kv"
                            key={k}
                            style={{ alignItems: 'flex-start', gap: 16 }}
                        >
                            <span
                                style={{
                                    color: 'var(--s5)',
                                    fontWeight: 400,
                                    flex: 'none',
                                }}
                            >
                                {k}
                            </span>
                            <span
                                style={{
                                    minWidth: 0,
                                    overflowWrap: 'anywhere',
                                }}
                            >
                                {v}
                            </span>
                        </div>
                    ))}
                </Card>
            </div>
            {lines.length > 0 && (
                <>
                    <Section title={lines_title ?? 'Rincian'} />
                    <Card>
                        {lines.map((l, i) => (
                            <div
                                key={`${l.name}-${i}`}
                                className="m-row m-gap12"
                                style={{
                                    alignItems: 'flex-start',
                                    padding: '8px 0',
                                    borderTop:
                                        i > 0
                                            ? '1px solid var(--s2)'
                                            : undefined,
                                }}
                            >
                                <div className="m-grow" style={{ minWidth: 0 }}>
                                    <div
                                        style={{
                                            fontWeight: 600,
                                            overflowWrap: 'anywhere',
                                        }}
                                    >
                                        {l.name}
                                    </div>
                                    {l.sub && (
                                        <div className="m-xs">{l.sub}</div>
                                    )}
                                </div>
                                <span
                                    style={{
                                        fontWeight: 600,
                                        flex: 'none',
                                        fontVariantNumeric: 'tabular-nums',
                                    }}
                                >
                                    {l.amount}
                                </span>
                            </div>
                        ))}
                        {totals.length > 0 && <div className="m-hr" />}
                        {totals.map((t) => (
                            <div
                                key={t.label}
                                className={`m-kv${t.strong ? ' m-total' : ''}`}
                                style={
                                    t.strong
                                        ? { fontSize: 17, fontWeight: 700 }
                                        : undefined
                                }
                            >
                                <span
                                    style={{
                                        color: t.strong
                                            ? undefined
                                            : 'var(--s5)',
                                        fontWeight: t.strong ? 700 : 400,
                                    }}
                                >
                                    {t.label}
                                </span>
                                <span>{t.value}</span>
                            </div>
                        ))}
                    </Card>
                </>
            )}
            {attachments.length > 0 && (
                <>
                    <Section title="Lampiran" />
                    <Card flat>
                        {attachments.map((a) => (
                            <a
                                key={a.id}
                                className="m-line"
                                href={a.url}
                                target="_blank"
                                rel="noopener"
                            >
                                <IconPaperclip size={20} />
                                <span className="m-grow m-trunc">{a.name}</span>
                            </a>
                        ))}
                    </Card>
                </>
            )}
            {history.length > 0 && (
                <>
                    <Section title="Riwayat" />
                    <Card>
                        {history.map((h, i) => (
                            <div
                                key={`${h.label}-${i}`}
                                className="m-row m-gap12"
                                style={{
                                    alignItems: 'flex-start',
                                    padding: '6px 0',
                                }}
                            >
                                <span
                                    style={{
                                        width: 10,
                                        height: 10,
                                        borderRadius: 5,
                                        background:
                                            i === history.length - 1
                                                ? 'var(--red)'
                                                : 'var(--s3)',
                                        marginTop: 6,
                                        flex: 'none',
                                    }}
                                />
                                <div className="m-grow">
                                    <div style={{ fontWeight: 600 }}>
                                        {h.label}
                                    </div>
                                    <div className="m-xs">
                                        {[h.by, h.at]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </div>
                                    {h.note && (
                                        <div className="m-s m-mt4">
                                            {h.note}
                                        </div>
                                    )}
                                </div>
                            </div>
                        ))}
                    </Card>
                </>
            )}
            <div className="m-mt16 m-row" style={{ justifyContent: 'center' }}>
                <a className="m-btn m-line m-sm m-auto" href={urls.desktop}>
                    <IconExternalLink size={18} /> Buka di tampilan lengkap
                </a>
            </div>
            <Dock>
                <div className="m-row">
                    <Btn
                        variant="line"
                        disabled={busy !== null}
                        onClick={() => {
                            setError(undefined);
                            setRejecting(true);
                        }}
                    >
                        {decision.reject}
                    </Btn>
                    <Btn
                        loading={busy === 'approve' && !approving}
                        disabled={busy !== null}
                        onClick={() =>
                            confirm ? setApproving(true) : approve()
                        }
                    >
                        Setujui
                    </Btn>
                </div>
            </Dock>
            <ConfirmSheet
                open={approving}
                title="Setujui sekarang?"
                text={confirm ?? ''}
                action="Ya, setujui"
                busy={busy === 'approve'}
                onClose={() => setApproving(false)}
                onConfirm={approve}
            />
            <RejectSheet
                open={rejecting}
                title={`${decision.reject} pengajuan`}
                label={decision.note}
                action={decision.reject}
                max={note_max}
                value={note}
                error={error}
                busy={busy === 'reject'}
                onChange={setNote}
                onConfirm={reject}
                onClose={() => setRejecting(false)}
            />
        </>
    );
}

PersetujuanShow.layout = mobileLayout({ nav: false, dock: true });
