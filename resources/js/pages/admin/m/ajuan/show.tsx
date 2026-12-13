import { Head, router } from '@inertiajs/react';
import { IconAlertCircle, IconPaperclip } from '@tabler/icons-react';
import { useState } from 'react';
import {
    Btn,
    Card,
    Chip,
    Dock,
    Header,
    Note,
    Section,
    mobileLayout,
} from '@/admin/mobile';
import { ConfirmSheet, KINDS } from './_parts';
import type { Kind, Tone } from './_parts';

type Props = {
    kind: Exclude<Kind, 'trip'>;
    title: string;
    label: string;
    tone: Tone;
    status_label: string;
    rows: [string, string][];
    rejection: { by: string | null; note: string | null } | null;
    history: {
        label: string;
        at: string | null;
        by: string | null;
        note: string | null;
    }[];
    attachments: { id: number; name: string; url: string }[];
    cancel_url: string | null;
    urls: { index: string };
};

export default function AjuanShow({
    kind,
    title,
    label,
    tone,
    status_label,
    rows,
    rejection,
    history,
    attachments,
    cancel_url,
    urls,
}: Props) {
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);

    return (
        <>
            <Head title={title} />
            <Header
                title={title}
                subtitle={KINDS[kind].label}
                back={urls.index}
                right={<Chip tone={tone}>{label}</Chip>}
            />
            <Card>
                <div className="m-xs">Status</div>
                <div className="m-h3 m-mt4">{status_label}</div>
                <div className="m-hr" />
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
                        <span style={{ minWidth: 0, overflowWrap: 'anywhere' }}>
                            {v}
                        </span>
                    </div>
                ))}
            </Card>
            {rejection && (
                <div className="m-mt12">
                    <Note tone="red" icon={IconAlertCircle}>
                        Ditolak{rejection.by ? ` oleh ${rejection.by}` : ''}
                        {rejection.note ? `: ${rejection.note}` : ''}
                    </Note>
                </div>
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
            <Section title="Riwayat" />
            <Card>
                {history.map((h, i) => (
                    <div
                        key={`${h.label}-${i}`}
                        className="m-row m-gap12"
                        style={{ alignItems: 'flex-start', padding: '6px 0' }}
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
                            <div style={{ fontWeight: 600 }}>{h.label}</div>
                            <div className="m-xs">
                                {[h.by, h.at].filter(Boolean).join(' · ')}
                            </div>
                            {h.note && (
                                <div className="m-s m-mt4">{h.note}</div>
                            )}
                        </div>
                    </div>
                ))}
            </Card>
            {cancel_url && (
                <Dock>
                    <Btn variant="line" onClick={() => setConfirm(true)}>
                        Batalkan pengajuan
                    </Btn>
                </Dock>
            )}
            <ConfirmSheet
                open={confirm}
                title="Batalkan pengajuan?"
                text="Pengajuan yang dibatalkan tidak bisa dibuka kembali. Anda bisa membuat pengajuan baru."
                action="Ya, batalkan"
                busy={busy}
                onClose={() => setConfirm(false)}
                onConfirm={() =>
                    cancel_url &&
                    router.post(
                        cancel_url,
                        {},
                        {
                            onStart: () => setBusy(true),
                            onFinish: () => {
                                setBusy(false);
                                setConfirm(false);
                            },
                        },
                    )
                }
            />
        </>
    );
}

AjuanShow.layout = mobileLayout({ nav: false, dock: true });
