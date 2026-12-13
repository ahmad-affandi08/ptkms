import { Head, router } from '@inertiajs/react';
import type { FormDataConvertible } from '@inertiajs/core';
import {
    IconActivity,
    IconCheck,
    IconDownload,
    IconLock,
    IconNavigation,
    IconShare,
    IconTrash,
} from '@tabler/icons-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import type {
    MediaCollection,
    ReportDetail,
} from '@/pages/admin/field-service/parts/types';
import {
    Btn,
    Card,
    Chip,
    Dock,
    Header,
    Note,
    Photos,
    Section,
    SelectField,
    Sheet,
    StepBar,
    Tile,
    TextArea,
    TextField,
    durasi,
    hariTanggal,
    mobileLayout,
} from '@/admin/mobile';
import {
    SignaturePad,
    localDate,
    localTime,
    minutesBetween,
    shrinkImage,
} from './_parts';

type Report = ReportDetail & {
    maps_url: string;
    phone_href: string | null;
    base: Record<string, string | null> | null;
};

type Props = {
    report: Report;
    me: string;
    urls: { index: string; update: string; start: string; finish: string };
};

type Sparepart = {
    qty: string;
    part_no: string;
    description: string;
    status: string;
};

/** Isian yang bisa diubah di ponsel (sisanya dari desktop dipertahankan server). */
type Draft = {
    service_description: string;
    action_taken: string;
    conclusion: string;
    recommendation: string;
    work_start: string;
    work_finish: string;
    spareparts: Sparepart[];
    approved_by: string;
    approved_signature: string | null;
    carried_by: string;
    carried_signature: string | null;
};

type SaveState = 'saved' | 'dirty' | 'saving' | 'error';

const STEPS = ['Info', 'Pemeriksaan', 'Foto', 'Tanda tangan'];
const PHOTOS: { key: MediaCollection; label: string; max: number }[] = [
    { key: 'before', label: 'Foto sebelum', max: 6 },
    { key: 'after', label: 'Foto sesudah', max: 6 },
    { key: 'problem', label: 'Foto masalah', max: 4 },
];
const SPAREPART_STATUS = [
    { value: 'Implemented', label: 'Terpasang' },
    { value: 'Recommendation', label: 'Rekomendasi' },
];

const text = (v: unknown) =>
    typeof v === 'string' || typeof v === 'number' ? String(v) : '';
const key = (v: unknown) => JSON.stringify(v);
const firstError = (errors: Record<string, string>) => Object.values(errors)[0];

function initialDraft(r: Report, me: string): Draft {
    const d = r.details;
    const rows = (d.device_rows ?? []) as Record<string, unknown>[];

    return {
        service_description: text(d.service_description),
        action_taken: text(r.action_taken),
        conclusion: text(d.conclusion),
        recommendation: text(d.recommendation),
        work_start: text(rows[0]?.work_start).slice(0, 5),
        work_finish: text(rows[0]?.work_finish).slice(0, 5),
        spareparts: ((d.spareparts ?? []) as Record<string, unknown>[]).map(
            (s) => ({
                qty: text(s.qty),
                part_no: text(s.part_no),
                description: text(s.description),
                status: text(s.status),
            }),
        ),
        approved_by: text(d.approved_by),
        approved_signature: d.approved_signature || null,
        carried_by: text(d.carried_by) || text(d.fse_name) || me,
        carried_signature: d.carried_signature || null,
    };
}

/** Isi permintaan ke endpoint update: tanda tangan hanya ikut bila berubah (data besar), `details` lain dipertahankan server. */
function toPayload(d: Draft, saved: Draft, r: Report) {
    const old = r.details;
    const rows = (old.device_rows ?? []) as Record<string, unknown>[];
    const details: Record<string, FormDataConvertible> = {
        service_description: d.service_description,
        conclusion: d.conclusion,
        recommendation: d.recommendation,
        // Baris sparepart tanpa deskripsi ditolak validasi; ia tetap ada di layar tetapi belum disimpan.
        spareparts: d.spareparts.filter((s) => s.description.trim() !== ''),
        approved_by: d.approved_by,
        approved_date: d.approved_signature
            ? text(old.approved_date).slice(0, 10) || localDate()
            : null,
        carried_by: d.carried_by,
        carried_date:
            d.carried_by || d.carried_signature
                ? text(old.carried_date).slice(0, 10) || localDate()
                : null,
    };

    if (d.approved_signature !== saved.approved_signature) {
        details.approved_signature = d.approved_signature;
    }

    if (d.carried_signature !== saved.carried_signature) {
        details.carried_signature = d.carried_signature;
    }

    if (rows.length > 0 || d.work_start || d.work_finish) {
        const first = {
            ...rows[0],
            work_start: d.work_start,
            work_finish: d.work_finish,
        };
        details.device_rows = [first, ...rows.slice(1)] as FormDataConvertible;
    }

    return { ...r.base, action_taken: d.action_taken, details };
}

function missingItems(d: Draft): string[] {
    const list: string[] = [];

    if (!d.service_description.trim() && !d.conclusion.trim()) {
        list.push('Ringkasan pekerjaan belum diisi (Pemeriksaan)');
    }

    if (!d.action_taken.trim()) {
        list.push('Tindakan yang dilakukan belum diisi (Pemeriksaan)');
    }

    if (
        d.spareparts.some(
            (s) => !s.description.trim() && (s.qty || s.part_no || s.status),
        )
    ) {
        list.push('Ada sparepart tanpa deskripsi (Pemeriksaan)');
    }

    if (!d.approved_by.trim()) {
        list.push('Nama penandatangan pelanggan belum diisi');
    }

    if (!d.approved_signature) {
        list.push('Tanda tangan pelanggan belum ada');
    }

    return list;
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="m-line">
            <div className="m-grow">
                <div className="m-xs">{label}</div>
                <div
                    style={{
                        fontWeight: 600,
                        overflowWrap: 'anywhere',
                        whiteSpace: 'pre-line',
                    }}
                >
                    {children}
                </div>
            </div>
        </div>
    );
}

/** Data permintaan (hanya baca): sama di langkah Info dan di tampilan laporan selesai. */
function InfoCards({ report }: { report: Report }) {
    return (
        <>
            <Card>
                <div className="m-row m-gap12">
                    <Tile icon={IconActivity} tone="red" />
                    <div className="m-grow">
                        <div className="m-h3 m-trunc">{report.device_name}</div>
                        <div className="m-s m-trunc">
                            {[
                                report.serial_number &&
                                    `SN ${report.serial_number}`,
                                report.customer_name,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </div>
                    </div>
                </div>
            </Card>
            <div className="m-card m-flat m-mt12">
                <Fact label="Pelanggan">{report.customer_name}</Fact>
                {report.customer_phone && (
                    <Fact label="Telepon">
                        <a
                            href={report.phone_href ?? undefined}
                            style={{ color: 'var(--red)' }}
                        >
                            {report.customer_phone}
                        </a>
                    </Fact>
                )}
                {report.customer_address && (
                    <div className="m-line">
                        <div className="m-grow">
                            <div className="m-xs">Alamat</div>
                            <div
                                style={{
                                    fontWeight: 600,
                                    overflowWrap: 'anywhere',
                                }}
                            >
                                {report.customer_address}
                            </div>
                        </div>
                        <Btn
                            small
                            auto
                            variant="soft"
                            icon={IconNavigation}
                            href={report.maps_url}
                            external
                        >
                            Peta
                        </Btn>
                    </div>
                )}
                {report.device_location && (
                    <Fact label="Lokasi alat">{report.device_location}</Fact>
                )}
                <Fact label="Keluhan">{report.complaint}</Fact>
                <Fact label="Tanggal dispatch">
                    {hariTanggal(report.opened_at, {
                        weekday: 'long',
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                    })}
                </Fact>
                {report.technician && (
                    <Fact label="Teknisi">{report.technician}</Fact>
                )}
            </div>
        </>
    );
}

function SaveChip({
    state,
    onRetry,
}: {
    state: SaveState;
    onRetry: () => void;
}) {
    if (state === 'error') {
        return (
            <button
                type="button"
                onClick={onRetry}
                aria-label="Coba simpan lagi"
            >
                <Chip tone="red">Gagal, ketuk ulang</Chip>
            </button>
        );
    }

    if (state === 'saved') {
        return (
            <Chip tone="green">
                <IconCheck size={13} stroke={3} /> Tersimpan
            </Chip>
        );
    }

    return (
        <Chip tone={state === 'dirty' ? 'amber' : undefined}>
            {state === 'saving' ? 'Menyimpan…' : 'Belum disimpan'}
        </Chip>
    );
}

function Editor({ report, me, urls }: Props) {
    const [step, setStep] = useState(0);
    const [data, setData] = useState<Draft>(() => initialDraft(report, me));
    const [saveState, setSaveState] = useState<SaveState>('saved');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [photoNote, setPhotoNote] = useState<string | null>(null);
    const [uploading, setUploading] = useState<MediaCollection | null>(null);
    const [removing, setRemoving] = useState<string | null>(null);
    const [starting, setStarting] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [finishing, setFinishing] = useState(false);
    const [finishError, setFinishError] = useState<string | null>(null);
    const [showMissing, setShowMissing] = useState(false);

    const dataRef = useRef(data);
    const reportRef = useRef(report);
    const savedRef = useRef(data);
    const queue = useRef<Promise<boolean>>(Promise.resolve(true));
    dataRef.current = data;
    reportRef.current = report;

    const isDirty = () => key(dataRef.current) !== key(savedRef.current);
    const syncState = (ok: boolean) =>
        setSaveState(!ok ? 'error' : isDirty() ? 'dirty' : 'saved');

    const send = useCallback(
        () =>
            new Promise<boolean>((resolve) => {
                const snapshot = dataRef.current;

                if (key(snapshot) === key(savedRef.current)) {
                    resolve(true);

                    return;
                }

                let ok = false;
                // `async`: tidak membatalkan (dan tidak dibatalkan oleh) unggahan foto yang sedang berjalan.
                router.put(
                    urls.update,
                    toPayload(snapshot, savedRef.current, reportRef.current),
                    {
                        async: true,
                        preserveScroll: true,
                        preserveState: true,
                        onStart: () => setSaveState('saving'),
                        onSuccess: () => {
                            ok = true;
                            savedRef.current = snapshot;
                            setErrors({});
                        },
                        onError: (e) => setErrors(e),
                        onFinish: () => {
                            syncState(ok);
                            resolve(ok);
                        },
                    },
                );
            }),
        [urls.update], // eslint-disable-line react-hooks/exhaustive-deps
    );
    const save = useCallback(
        () => (queue.current = queue.current.then(send)),
        [send],
    );

    // Simpan otomatis sebentar setelah berhenti mengetik.
    useEffect(() => {
        if (!isDirty()) {
            return;
        }

        setSaveState((s) => (s === 'saving' ? s : 'dirty'));
        const timer = setTimeout(() => void save(), 1200);

        return () => clearTimeout(timer);
    }, [data, save]); // eslint-disable-line react-hooks/exhaustive-deps

    // Jangan kehilangan isian: pindah halaman menunggu simpanan selesai (bila gagal, ketukan kedua tetap keluar).
    useEffect(() => {
        let bypass = false;
        const off = router.on('before', (event) => {
            const visit = event.detail.visit;

            if (visit.method !== 'get' || bypass || !isDirty()) {
                return;
            }

            void save().then((ok) =>
                ok ? router.visit(String(visit.url)) : (bypass = true),
            );

            return false;
        });
        const warn = (e: BeforeUnloadEvent) => isDirty() && e.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => {
            off();
            window.removeEventListener('beforeunload', warn);
        };
    }, [save]); // eslint-disable-line react-hooks/exhaustive-deps

    const set = (patch: Partial<Draft>) => setData((d) => ({ ...d, ...patch }));
    const setPart = (i: number, patch: Partial<Sparepart>) =>
        set({
            spareparts: data.spareparts.map((s, n) =>
                n === i ? { ...s, ...patch } : s,
            ),
        });
    const missing = missingItems(data);
    const incompleteParts = data.spareparts.map(
        (s) => !s.description.trim() && !!(s.qty || s.part_no || s.status),
    );
    const minutes = minutesBetween(data.work_start, data.work_finish);

    const go = (next: number) => {
        // Langkah Pemeriksaan tidak ditinggalkan dengan sparepart yang belum lengkap, supaya tidak hilang diam-diam.
        if (step === 1 && next > 1 && incompleteParts.some(Boolean)) {
            setShowMissing(true);

            return;
        }

        setStep(next);
        window.scrollTo({ top: 0 });
        void save();
    };

    const start = () =>
        router.post(
            urls.start,
            {},
            {
                preserveScroll: true,
                onStart: () => setStarting(true),
                onSuccess: (page) =>
                    (page.props.report as Report).status !== 'open' &&
                    setStep(1),
                onFinish: () => setStarting(false),
            },
        );

    const upload = async (
        collection: MediaCollection,
        files: File[],
        max: number,
    ) => {
        const room = max - report.media[collection].length;
        const picked = files.slice(0, Math.max(room, 0));

        if (picked.length === 0) {
            return;
        }

        setPhotoNote(
            files.length > picked.length
                ? `Hanya ${picked.length} foto yang muat (maks. ${max}); sisanya tidak diunggah.`
                : null,
        );
        setUploading(collection);
        const shrunk = await Promise.all(picked.map((f) => shrinkImage(f)));
        router.post(
            report.urls.media,
            { collection, files: shrunk },
            {
                forceFormData: true,
                async: true,
                preserveScroll: true,
                onError: (e) =>
                    setPhotoNote(firstError(e) ?? 'Foto gagal diunggah.'),
                onFinish: () => setUploading(null),
            },
        );
    };

    const finish = async () => {
        setFinishing(true);
        setFinishError(null);

        // Draf disimpan lebih dulu: server menyelesaikan dari draf tersimpan.
        if (await save()) {
            router.post(
                urls.finish,
                {},
                {
                    preserveScroll: true,
                    onError: (e) =>
                        setFinishError(
                            firstError(e) ?? 'Laporan belum bisa diselesaikan.',
                        ),
                    onFinish: () => {
                        setFinishing(false);
                        setConfirm(false);
                    },
                },
            );

            return;
        }

        setFinishing(false);
        setConfirm(false);
    };

    const askFinish = () => {
        if (missing.length > 0) {
            setShowMissing(true);
            document
                .getElementById('servis-missing')
                ?.scrollIntoView({ behavior: 'smooth', block: 'center' });

            return;
        }

        setConfirm(true);
    };

    const saveError = saveState === 'error' ? firstError(errors) : undefined;

    return (
        <>
            <Head title={`Laporan ${report.dispatch_no}`} />
            <Header
                title="Laporan servis"
                subtitle={report.dispatch_no}
                back={urls.index}
                right={
                    <SaveChip state={saveState} onRetry={() => void save()} />
                }
            />
            <StepBar labels={STEPS} step={step + 1} />
            <div className="m-mt16" />
            {saveError && (
                <div style={{ marginBottom: 12 }}>
                    <Note tone="red">{saveError}</Note>
                </div>
            )}

            {step === 0 && <InfoCards report={report} />}

            {step === 1 && (
                <>
                    <div className="m-list">
                        <TextArea
                            label="Masalah yang ditemukan"
                            rows={3}
                            maxLength={5000}
                            value={data.service_description}
                            onChange={(v) => set({ service_description: v })}
                        />
                        <TextArea
                            label="Tindakan yang dilakukan (wajib)"
                            rows={3}
                            maxLength={5000}
                            value={data.action_taken}
                            onChange={(v) => set({ action_taken: v })}
                            error={errors.action_taken}
                        />
                        <TextArea
                            label="Solusi / kesimpulan"
                            rows={3}
                            maxLength={5000}
                            value={data.conclusion}
                            onChange={(v) => set({ conclusion: v })}
                        />
                        <TextArea
                            label="Rekomendasi"
                            rows={2}
                            maxLength={5000}
                            value={data.recommendation}
                            onChange={(v) => set({ recommendation: v })}
                        />
                    </div>

                    <Section title="Jam kerja">
                        <div
                            style={{
                                display: 'grid',
                                gridTemplateColumns: '1fr 1fr',
                                gap: 10,
                            }}
                        >
                            <div className="m-col m-gap6">
                                <TextField
                                    label="Mulai"
                                    type="time"
                                    value={data.work_start}
                                    onChange={(v) => set({ work_start: v })}
                                />
                                <Btn
                                    small
                                    variant="ghost"
                                    onClick={() =>
                                        set({ work_start: localTime() })
                                    }
                                >
                                    Sekarang
                                </Btn>
                            </div>
                            <div className="m-col m-gap6">
                                <TextField
                                    label="Selesai"
                                    type="time"
                                    value={data.work_finish}
                                    onChange={(v) => set({ work_finish: v })}
                                />
                                <Btn
                                    small
                                    variant="ghost"
                                    onClick={() =>
                                        set({ work_finish: localTime() })
                                    }
                                >
                                    Sekarang
                                </Btn>
                            </div>
                        </div>
                        {data.work_start &&
                            data.work_finish &&
                            minutes === null && (
                                <div className="m-errtext">
                                    Jam selesai harus setelah jam mulai.
                                </div>
                            )}
                        {minutes !== null && (
                            <div className="m-s m-mt6">
                                Durasi {durasi(minutes)}
                            </div>
                        )}
                    </Section>

                    <Section
                        title="Sparepart"
                        action={
                            data.spareparts.length < 50 ? (
                                <button
                                    type="button"
                                    onClick={() =>
                                        set({
                                            spareparts: [
                                                ...data.spareparts,
                                                {
                                                    qty: '',
                                                    part_no: '',
                                                    description: '',
                                                    status: '',
                                                },
                                            ],
                                        })
                                    }
                                >
                                    + Tambah
                                </button>
                            ) : undefined
                        }
                    >
                        {data.spareparts.length === 0 ? (
                            <div className="m-s">
                                Belum ada sparepart. Ketuk Tambah bila ada yang
                                diganti atau direkomendasikan.
                            </div>
                        ) : (
                            <div className="m-list">
                                {data.spareparts.map((s, i) => (
                                    <Card key={i}>
                                        <div className="m-list">
                                            <div
                                                style={{
                                                    display: 'grid',
                                                    gridTemplateColumns:
                                                        '90px 1fr',
                                                    gap: 10,
                                                }}
                                            >
                                                <TextField
                                                    label="Qty"
                                                    maxLength={20}
                                                    inputMode="decimal"
                                                    value={s.qty}
                                                    onChange={(v) =>
                                                        setPart(i, { qty: v })
                                                    }
                                                />
                                                <TextField
                                                    label="No. part"
                                                    maxLength={120}
                                                    value={s.part_no}
                                                    onChange={(v) =>
                                                        setPart(i, {
                                                            part_no: v,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <TextField
                                                label="Deskripsi"
                                                maxLength={255}
                                                value={s.description}
                                                onChange={(v) =>
                                                    setPart(i, {
                                                        description: v,
                                                    })
                                                }
                                                error={
                                                    showMissing &&
                                                    incompleteParts[i]
                                                        ? 'Deskripsi wajib diisi.'
                                                        : undefined
                                                }
                                            />
                                            <SelectField
                                                label="Status"
                                                placeholder="Pilih status"
                                                value={s.status}
                                                onChange={(v) =>
                                                    setPart(i, { status: v })
                                                }
                                                options={SPAREPART_STATUS}
                                            />
                                            <Btn
                                                small
                                                variant="ghost"
                                                icon={IconTrash}
                                                onClick={() =>
                                                    set({
                                                        spareparts:
                                                            data.spareparts.filter(
                                                                (_, n) =>
                                                                    n !== i,
                                                            ),
                                                    })
                                                }
                                            >
                                                Hapus baris
                                            </Btn>
                                        </div>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </Section>
                </>
            )}

            {step === 2 && (
                <>
                    {photoNote && <Note tone="amber">{photoNote}</Note>}
                    {PHOTOS.map((p) => {
                        const items = report.media[p.key];

                        return (
                            <Section
                                key={p.key}
                                title={p.label}
                                action={
                                    <span
                                        className="m-s"
                                        style={{
                                            color: 'var(--red)',
                                            fontWeight: 600,
                                        }}
                                    >
                                        {items.length} dari {p.max}
                                    </span>
                                }
                            >
                                <Photos
                                    items={items.map((m) => ({
                                        id: m.id,
                                        url: m.url,
                                        name: m.name,
                                    }))}
                                    max={p.max}
                                    uploading={uploading === p.key}
                                    onAdd={(files) =>
                                        void upload(p.key, files, p.max)
                                    }
                                    onRemove={(id) =>
                                        setRemoving(
                                            items.find((m) => m.id === id)
                                                ?.delete_url ?? null,
                                        )
                                    }
                                />
                            </Section>
                        );
                    })}
                </>
            )}

            {step === 3 && (
                <>
                    <p className="m-s" style={{ marginBottom: 12 }}>
                        Pelanggan menandatangani sebagai bukti pekerjaan selesai
                        dan alat berfungsi. Setelah laporan diselesaikan,
                        isiannya terkunci.
                    </p>
                    <SignaturePad
                        label="Tanda tangan pelanggan"
                        value={data.approved_signature}
                        onChange={(v) => set({ approved_signature: v })}
                        height={220}
                    />
                    <TextField
                        className="m-mt10"
                        label="Nama penandatangan pelanggan"
                        maxLength={120}
                        value={data.approved_by}
                        onChange={(v) => set({ approved_by: v })}
                        error={
                            showMissing && !data.approved_by.trim()
                                ? 'Nama wajib diisi.'
                                : errors['details.approved_by']
                        }
                    />
                    {errors['details.approved_signature'] && (
                        <div className="m-errtext">
                            {errors['details.approved_signature']}
                        </div>
                    )}

                    {data.work_start && data.work_finish && (
                        <div className="m-card m-stat m-mt12">
                            <div>
                                <span className="m-xs">Mulai</span>
                                <span
                                    className="m-num"
                                    style={{ fontSize: 24 }}
                                >
                                    {data.work_start}
                                </span>
                            </div>
                            <div>
                                <span className="m-xs">Selesai</span>
                                <span
                                    className="m-num"
                                    style={{ fontSize: 24 }}
                                >
                                    {data.work_finish}
                                </span>
                            </div>
                            <div>
                                <span className="m-xs">Durasi</span>
                                <span
                                    className="m-num"
                                    style={{ fontSize: 24 }}
                                >
                                    {minutes === null ? '-' : durasi(minutes)}
                                </span>
                            </div>
                        </div>
                    )}

                    <Section title="Tanda tangan teknisi" />
                    <SignaturePad
                        label="Tanda tangan teknisi"
                        value={data.carried_signature}
                        onChange={(v) => set({ carried_signature: v })}
                        height={160}
                    />
                    <TextField
                        className="m-mt10"
                        label="Nama teknisi"
                        maxLength={120}
                        value={data.carried_by}
                        onChange={(v) => set({ carried_by: v })}
                    />

                    <div id="servis-missing" className="m-mt16">
                        {finishError && <Note tone="red">{finishError}</Note>}
                        {missing.length > 0 && (
                            <div className="m-mt10">
                                <Note tone={showMissing ? 'red' : 'amber'}>
                                    <span>
                                        Belum lengkap:
                                        {missing.map((m) => (
                                            <span
                                                key={m}
                                                style={{
                                                    display: 'block',
                                                    fontWeight: 500,
                                                }}
                                            >
                                                • {m}
                                            </span>
                                        ))}
                                    </span>
                                </Note>
                            </div>
                        )}
                    </div>
                </>
            )}

            <Dock>
                {step === 0 ? (
                    report.status === 'open' ? (
                        <Btn loading={starting} onClick={start}>
                            Mulai servis
                        </Btn>
                    ) : (
                        <Btn onClick={() => go(1)}>Lanjut ke pemeriksaan</Btn>
                    )
                ) : (
                    <div className="m-row">
                        <Btn variant="line" onClick={() => go(step - 1)}>
                            Kembali
                        </Btn>
                        {step < 3 ? (
                            <Btn onClick={() => go(step + 1)}>
                                {step === 1
                                    ? 'Lanjut ke foto'
                                    : 'Lanjut ke tanda tangan'}
                            </Btn>
                        ) : (
                            <Btn icon={IconCheck} onClick={askFinish}>
                                Selesaikan laporan
                            </Btn>
                        )}
                    </div>
                )}
            </Dock>

            <Sheet
                open={confirm}
                onClose={() => !finishing && setConfirm(false)}
                title="Selesaikan laporan?"
            >
                <p className="m-s" style={{ marginBottom: 16 }}>
                    Setelah diselesaikan, laporan terkunci dan tidak bisa diubah
                    lagi. Pastikan hasil pemeriksaan, foto, dan tanda tangan
                    pelanggan sudah benar.
                </p>
                <div className="m-row m-gap10">
                    <Btn
                        variant="line"
                        disabled={finishing}
                        onClick={() => setConfirm(false)}
                    >
                        Periksa lagi
                    </Btn>
                    <Btn loading={finishing} onClick={() => void finish()}>
                        Ya, selesaikan
                    </Btn>
                </div>
            </Sheet>

            <Sheet
                open={removing !== null}
                onClose={() => setRemoving(null)}
                title="Hapus foto ini?"
            >
                <p className="m-s" style={{ marginBottom: 16 }}>
                    Foto akan dihapus dari laporan.
                </p>
                <div className="m-row m-gap10">
                    <Btn variant="line" onClick={() => setRemoving(null)}>
                        Batal
                    </Btn>
                    <Btn
                        onClick={() => {
                            if (removing) {
                                router.delete(removing, {
                                    async: true,
                                    preserveScroll: true,
                                    onFinish: () => setRemoving(null),
                                });
                            }
                        }}
                    >
                        Hapus
                    </Btn>
                </div>
            </Sheet>
        </>
    );
}

/** Laporan Selesai: terkunci, hanya baca, dengan PDF dan tautan bagikan. */
function Finished({ report, back }: { report: Report; back: string }) {
    const [share, setShare] = useState(false);
    const d = report.details;
    const rows = (d.device_rows ?? []) as Record<string, unknown>[];
    const start = text(rows[0]?.work_start).slice(0, 5);
    const finish = text(rows[0]?.work_finish).slice(0, 5);
    const minutes = minutesBetween(start, finish);
    const parts = (d.spareparts ?? []) as Record<string, unknown>[];
    const s = report.share;
    const links = [
        { label: 'Laporan via WhatsApp', href: s.report_whatsapp },
        { label: 'Laporan via email', href: s.report_email },
        { label: 'Survei via WhatsApp', href: s.survey_whatsapp },
        { label: 'Survei via email', href: s.survey_email },
    ].filter((l) => l.href);
    const signatures = [
        {
            title: 'Pelanggan',
            name: d.approved_by,
            image: d.approved_signature,
            date: d.approved_date,
        },
        {
            title: 'Teknisi',
            name: d.carried_by,
            image: d.carried_signature,
            date: d.carried_date,
        },
    ];

    return (
        <>
            <Head title={`Laporan ${report.dispatch_no}`} />
            <Header
                title="Laporan servis"
                subtitle={report.dispatch_no}
                back={back}
                right={<Chip tone="green">Selesai</Chip>}
            />
            <Note tone="green" icon={IconLock}>
                Laporan selesai
                {report.completed_at
                    ? ` pada ${hariTanggal(report.completed_at, { day: 'numeric', month: 'long', year: 'numeric' })}`
                    : ''}{' '}
                dan terkunci.
            </Note>
            <div className="m-mt12" />
            <InfoCards report={report} />

            <Section title="Hasil pekerjaan" />
            <div className="m-card m-flat">
                {d.service_description && (
                    <Fact label="Masalah yang ditemukan">
                        {d.service_description}
                    </Fact>
                )}
                {report.action_taken && (
                    <Fact label="Tindakan yang dilakukan">
                        {report.action_taken}
                    </Fact>
                )}
                {d.conclusion && (
                    <Fact label="Solusi / kesimpulan">{d.conclusion}</Fact>
                )}
                {d.recommendation && (
                    <Fact label="Rekomendasi">{d.recommendation}</Fact>
                )}
                {start && finish && (
                    <Fact label="Jam kerja">{`${start} - ${finish}${minutes !== null ? ` (${durasi(minutes)})` : ''}`}</Fact>
                )}
                {!d.service_description &&
                    !report.action_taken &&
                    !d.conclusion &&
                    !d.recommendation && (
                        <div className="m-s" style={{ padding: '12px 0' }}>
                            Tidak ada isian hasil pekerjaan.
                        </div>
                    )}
            </div>

            {parts.length > 0 && (
                <>
                    <Section title="Sparepart" />
                    <div className="m-card m-flat">
                        {parts.map((p, i) => (
                            <Fact
                                key={i}
                                label={
                                    [
                                        p.qty && `Qty ${text(p.qty)}`,
                                        p.part_no,
                                        p.status === 'Recommendation'
                                            ? 'Rekomendasi'
                                            : p.status === 'Implemented'
                                              ? 'Terpasang'
                                              : null,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ') || 'Sparepart'
                                }
                            >
                                {text(p.description)}
                            </Fact>
                        ))}
                    </div>
                </>
            )}

            {PHOTOS.map((p) =>
                report.media[p.key].length > 0 ? (
                    <Section key={p.key} title={p.label}>
                        <Photos
                            items={report.media[p.key].map((m) => ({
                                id: m.id,
                                url: m.url,
                                name: m.name,
                            }))}
                            max={0}
                            onAdd={() => undefined}
                        />
                    </Section>
                ) : null,
            )}

            <Section title="Tanda tangan" />
            <div className="m-list">
                {signatures.map((g) => (
                    <Card key={g.title}>
                        <div className="m-xs">{g.title}</div>
                        {g.image ? (
                            <img
                                src={g.image}
                                alt={`Tanda tangan ${g.title.toLowerCase()}`}
                                style={{
                                    display: 'block',
                                    width: '100%',
                                    maxHeight: 160,
                                    objectFit: 'contain',
                                    margin: '8px 0',
                                }}
                            />
                        ) : (
                            <div className="m-s" style={{ margin: '14px 0' }}>
                                Tidak ada tanda tangan.
                            </div>
                        )}
                        <div style={{ fontWeight: 600 }}>{g.name || '-'}</div>
                        {g.date && (
                            <div className="m-xs">
                                {hariTanggal(text(g.date), {
                                    day: 'numeric',
                                    month: 'long',
                                    year: 'numeric',
                                })}
                            </div>
                        )}
                    </Card>
                ))}
            </div>

            <Dock>
                <div className="m-row">
                    <Btn
                        variant="line"
                        icon={IconShare}
                        onClick={() => setShare(true)}
                    >
                        Bagikan
                    </Btn>
                    <Btn
                        icon={IconDownload}
                        href={report.urls.pdf_download}
                        external
                    >
                        Unduh PDF
                    </Btn>
                </div>
            </Dock>

            <Sheet
                open={share}
                onClose={() => setShare(false)}
                title="Bagikan ke pelanggan"
            >
                {links.length === 0 ? (
                    <p className="m-s">
                        Nomor telepon atau email pelanggan belum tercatat di
                        laporan ini.
                    </p>
                ) : (
                    <div className="m-list">
                        {links.map((l) => (
                            <Btn
                                key={l.label}
                                variant="line"
                                small
                                href={l.href ?? undefined}
                                external
                            >
                                {l.label}
                            </Btn>
                        ))}
                    </div>
                )}
                <p className="m-xs m-mt12">
                    Unduh PDF dulu, lalu lampirkan sendiri saat mengirim.
                </p>
                <div className="m-center m-col m-mt12">
                    <img
                        src={s.survey_qr}
                        alt="QR survei kepuasan pelanggan"
                        width={160}
                        height={160}
                    />
                    <div className="m-xs m-mt6">
                        Pelanggan bisa memindai untuk mengisi survei.
                    </div>
                </div>
            </Sheet>
        </>
    );
}

export default function ServisShow(props: Props) {
    // `key`: berpindah antar laporan harus memulai draf dari awal.
    return props.report.status === 'done' ? (
        <Finished
            key={props.report.id}
            report={props.report}
            back={props.urls.index}
        />
    ) : (
        <Editor key={props.report.id} {...props} />
    );
}

ServisShow.layout = mobileLayout({ nav: false, dock: true });
