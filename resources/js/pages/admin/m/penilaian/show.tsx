import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Btn,
    Card,
    Chip,
    Header,
    Note,
    Section,
    TextArea,
    mobileLayout,
} from '@/admin/mobile';

type Review = {
    id: number;
    employee: string;
    job_title: string | null;
    cycle: string;
    period: string;
    status: 'pending' | 'submitted' | 'acknowledged';
    average: number | null;
    reviewer: string | null;
    strengths: string | null;
    improvements: string | null;
    reply: string | null;
    scores: { key: string; label: string; value: number | null }[];
};

export default function PenilaianShow({
    review,
    scale,
    can_submit,
    can_ack,
    urls,
}: {
    review: Review;
    scale: Record<string, string>;
    can_submit: boolean;
    can_ack: boolean;
    urls: { submit: string; ack: string; back: string };
}) {
    const [scores, setScores] = useState<Record<string, number>>({});
    const [strengths, setStrengths] = useState('');
    const [improvements, setImprovements] = useState('');
    const [reply, setReply] = useState('');
    const [busy, setBusy] = useState(false);
    const complete = review.scores.every((s) => scores[s.key]);
    const done = () => setBusy(false);

    return (
        <>
            <Head title={`Penilaian ${review.employee}`} />
            <Header
                title={review.employee}
                subtitle={review.cycle}
                back={urls.back}
            />
            <div className="m-xs m-mt8">
                {[review.job_title, review.period].filter(Boolean).join(' · ')}
            </div>

            {can_submit ? (
                <>
                    <Section title="Nilai (1 sampai 5)" />
                    <div className="m-list">
                        {review.scores.map((s) => (
                            <Card key={s.key} flat>
                                <div className="m-h3">{s.label}</div>
                                <div className="m-row m-gap8 m-mt8">
                                    {[1, 2, 3, 4, 5].map((n) => (
                                        <button
                                            key={n}
                                            type="button"
                                            aria-pressed={scores[s.key] === n}
                                            aria-label={`${s.label} ${n}: ${scale[n]}`}
                                            className={`m-btn m-small${scores[s.key] === n ? '' : ' m-line'}`}
                                            style={{ flex: 1 }}
                                            onClick={() =>
                                                setScores({
                                                    ...scores,
                                                    [s.key]: n,
                                                })
                                            }
                                        >
                                            {n}
                                        </button>
                                    ))}
                                </div>
                                <div className="m-xs m-mt4">
                                    {scores[s.key]
                                        ? scale[scores[s.key]]
                                        : '1 = ' +
                                          scale[1] +
                                          ', 5 = ' +
                                          scale[5]}
                                </div>
                            </Card>
                        ))}
                    </div>
                    <div className="m-mt12">
                        <TextArea
                            label="Kekuatan"
                            value={strengths}
                            onChange={setStrengths}
                            maxLength={2000}
                            rows={3}
                        />
                    </div>
                    <div className="m-mt8">
                        <TextArea
                            label="Yang perlu ditingkatkan"
                            value={improvements}
                            onChange={setImprovements}
                            maxLength={2000}
                            rows={3}
                        />
                    </div>
                    <div className="m-mt16">
                        <Btn
                            loading={busy}
                            disabled={!complete}
                            onClick={() => {
                                setBusy(true);
                                router.post(
                                    urls.submit,
                                    { scores, strengths, improvements },
                                    { onFinish: done },
                                );
                            }}
                        >
                            Kirim penilaian
                        </Btn>
                    </div>
                    <div className="m-xs m-mt8">
                        Karyawan akan diberi tahu dan dapat membaca penilaian
                        ini.
                    </div>
                </>
            ) : review.status === 'pending' ? (
                <div className="m-mt12">
                    <Note tone="amber">
                        Penilaian ini belum diisi atau siklusnya sudah ditutup.
                    </Note>
                </div>
            ) : (
                <>
                    <Card className="m-mt12">
                        <div className="m-row m-between">
                            <div>
                                <div className="m-xs">Nilai rata-rata</div>
                                <div className="m-h1">
                                    {review.average?.toFixed(2)}
                                </div>
                            </div>
                            <Chip tone="green">
                                {review.status === 'acknowledged'
                                    ? 'Sudah dibaca'
                                    : 'Menunggu dibaca'}
                            </Chip>
                        </div>
                        {review.reviewer && (
                            <div className="m-xs m-mt4">
                                Dinilai oleh {review.reviewer}
                            </div>
                        )}
                    </Card>
                    <Section title="Per kriteria" />
                    <Card flat>
                        {review.scores.map((s) => (
                            <div
                                key={s.key}
                                className="m-row m-between"
                                style={{ padding: '6px 0' }}
                            >
                                <span>{s.label}</span>
                                <strong>
                                    {s.value}{' '}
                                    <span className="m-xs">
                                        {s.value ? scale[s.value] : ''}
                                    </span>
                                </strong>
                            </div>
                        ))}
                    </Card>
                    {review.strengths && (
                        <>
                            <Section title="Kekuatan" />
                            <Card flat>
                                <div style={{ whiteSpace: 'pre-wrap' }}>
                                    {review.strengths}
                                </div>
                            </Card>
                        </>
                    )}
                    {review.improvements && (
                        <>
                            <Section title="Yang perlu ditingkatkan" />
                            <Card flat>
                                <div style={{ whiteSpace: 'pre-wrap' }}>
                                    {review.improvements}
                                </div>
                            </Card>
                        </>
                    )}
                    {review.reply && (
                        <>
                            <Section title="Tanggapan karyawan" />
                            <Card flat>
                                <div style={{ whiteSpace: 'pre-wrap' }}>
                                    {review.reply}
                                </div>
                            </Card>
                        </>
                    )}
                    {can_ack && (
                        <div className="m-mt16">
                            <TextArea
                                label="Tanggapan Anda (opsional)"
                                value={reply}
                                onChange={setReply}
                                maxLength={2000}
                                rows={3}
                            />
                            <div className="m-mt12">
                                <Btn
                                    loading={busy}
                                    onClick={() => {
                                        setBusy(true);
                                        router.post(
                                            urls.ack,
                                            { reply },
                                            { onFinish: done },
                                        );
                                    }}
                                >
                                    Saya sudah membaca
                                </Btn>
                            </div>
                        </div>
                    )}
                </>
            )}
        </>
    );
}

PenilaianShow.layout = mobileLayout();
