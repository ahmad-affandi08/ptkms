import { useForm } from '@inertiajs/react';
import { IconAlertCircle, IconCheck } from '@tabler/icons-react';
import { useEffect, useMemo, useState } from 'react';
import {
    Btn,
    DateField,
    Note,
    Photos,
    Seg,
    SelectField,
    TextArea,
    TextField,
    hariTanggal,
    initials,
} from '@/admin/mobile';
import { compressImage, num } from './_parts';

export type FormKind = 'leave' | 'overtime' | 'correction';

export type FormProps = {
    types: {
        value: string;
        label: string;
        basis: string | null;
        calendar: boolean;
    }[];
    phone: string;
    today: string;
    correction: { min: string; days: number };
    approver: string | null;
};

export type FormUrls = {
    leave_store: string;
    overtime_store: string;
    correction_store: string;
    leave_preview: string;
    overtime_preview: string;
    trip_create: string;
};

type LeavePreview = {
    days: number;
    balance: number | null;
    problem: string | null;
    attachment_required: boolean;
} | null;
type OvertimePreview = {
    hours: number;
    day_label: string;
    weighted: number;
    problem: string | null;
} | null;

/** Pratinjau hitungan dari server (logika yang sama dengan form desktop), ditunda 300 md dan dibatalkan bila isian berubah lagi. */
function usePreview<T>(
    url: string,
    params: Record<string, string> | null,
): { data: T | null; loading: boolean } {
    const key = params ? new URLSearchParams(params).toString() : '';
    const [state, setState] = useState<{ key: string; data: T | null }>({
        key: '',
        data: null,
    });

    useEffect(() => {
        if (!key) {
            return;
        }

        const ctl = new AbortController();
        const timer = setTimeout(() => {
            fetch(`${url}?${key}`, {
                signal: ctl.signal,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            })
                .then((r) =>
                    r.ok ? r.json() : Promise.reject(new Error('gagal')),
                )
                .then((d: T) => setState({ key, data: d }))
                .catch((e: unknown) => {
                    if (
                        !(e instanceof DOMException && e.name === 'AbortError')
                    ) {
                        setState({ key, data: null });
                    }
                });
        }, 300);

        return () => {
            clearTimeout(timer);
            ctl.abort();
        };
    }, [url, key]);

    return {
        data: key && state.key === key ? state.data : null,
        loading: key !== '' && state.key !== key,
    };
}

const firstError = (
    errors: Record<string, string | undefined>,
    prefix: string,
) => Object.entries(errors).find(([k, v]) => k.startsWith(prefix) && v)?.[1];

function Approver({ name }: { name: string | null }) {
    return (
        <div
            className="m-row m-gap10 m-mt12"
            style={{ fontSize: 13.5, color: 'var(--s5)' }}
        >
            <div
                className="m-avatar"
                style={{ width: 34, height: 34, fontSize: 13 }}
            >
                {name ? initials(name) : 'SD'}
            </div>
            {name
                ? `Diteruskan ke ${name}, atasan langsung`
                : 'Diteruskan ke SDM'}
        </div>
    );
}

/** Tombol kirim menempel di dasar lembar supaya tetap terjangkau ibu jari saat formulir panjang. */
function Submit({ busy, disabled }: { busy: boolean; disabled?: boolean }) {
    return (
        <div
            style={{
                position: 'sticky',
                bottom: 0,
                background: '#fff',
                paddingTop: 12,
                marginTop: 8,
            }}
        >
            <Btn type="submit" loading={busy} disabled={disabled}>
                Kirim pengajuan
            </Btn>
        </div>
    );
}

function DayStrip({ days }: { days: { date: string; on: boolean }[] }) {
    return (
        <div className="m-row m-gap6 m-mt10">
            {days.map((d) => (
                <div
                    key={d.date}
                    className="m-col m-center"
                    style={{
                        flex: 1,
                        minWidth: 0,
                        padding: '8px 0',
                        borderRadius: 14,
                        fontSize: 12,
                        fontWeight: 600,
                        ...(d.on
                            ? { background: 'var(--red)', color: '#fff' }
                            : {
                                  color: 'var(--s5)',
                                  background:
                                      'repeating-linear-gradient(135deg, #ebe8e5 0 6px, #f5f3f1 6px 12px)',
                              }),
                    }}
                >
                    {hariTanggal(d.date, { weekday: 'short' })}
                    <b style={{ fontSize: 20, lineHeight: 1.1 }}>
                        {d.date.slice(8)}
                    </b>
                </div>
            ))}
        </div>
    );
}

function LeaveForm({
    props,
    urls,
    onDone,
}: {
    props: FormProps;
    urls: FormUrls;
    onDone: () => void;
}) {
    const form = useForm({
        leave_type_id: props.types[0]?.value ?? '',
        start_date: '',
        end_date: '',
        half_day: '',
        reason: '',
        contact_phone: props.phone,
        attachments: [] as File[],
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const type = props.types.find((t) => t.value === d.leave_type_id);
    const single =
        d.start_date !== '' && d.start_date === d.end_date && !type?.calendar;
    const ready =
        d.leave_type_id !== '' &&
        d.start_date !== '' &&
        d.end_date !== '' &&
        d.end_date >= d.start_date;
    const { data, loading } = usePreview<{
        preview: LeavePreview;
        strip: { date: string; on: boolean }[];
        span: number;
    }>(
        urls.leave_preview,
        ready
            ? {
                  leave_type_id: d.leave_type_id,
                  start_date: d.start_date,
                  end_date: d.end_date,
                  half_day: single ? d.half_day : '',
              }
            : null,
    );
    const preview = data?.preview ?? null;
    const thumbs = useMemo(
        () => d.attachments.map((f) => URL.createObjectURL(f)),
        [d.attachments],
    );

    useEffect(
        () => () => thumbs.forEach((u) => URL.revokeObjectURL(u)),
        [thumbs],
    );

    const setStart = (v: string) => {
        form.setData((cur) => ({
            ...cur,
            start_date: v,
            end_date:
                cur.end_date === '' || cur.end_date < v ? v : cur.end_date,
        }));
    };

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((x) => ({
                    ...x,
                    half_day: single ? x.half_day : '',
                }));
                form.post(urls.leave_store, {
                    forceFormData: true,
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onDone,
                });
            }}
        >
            <SelectField
                className="m-mt12"
                label="Jenis cuti"
                value={d.leave_type_id}
                onChange={(v) => form.setData('leave_type_id', v)}
                options={props.types}
                error={errors.leave_type_id}
            />
            {type?.basis && (
                <div className="m-xs m-mt4" style={{ padding: '0 4px' }}>
                    {type.basis}
                </div>
            )}
            <div
                className="m-row m-gap10 m-mt10"
                style={{ alignItems: 'flex-start' }}
            >
                <DateField
                    className="m-grow"
                    label="Mulai"
                    value={d.start_date}
                    onChange={setStart}
                    error={errors.start_date}
                />
                <DateField
                    className="m-grow"
                    label="Selesai"
                    value={d.end_date}
                    min={d.start_date || undefined}
                    onChange={(v) => form.setData('end_date', v)}
                    error={errors.end_date}
                />
            </div>
            {single && (
                <SelectField
                    className="m-mt10"
                    label="Setengah hari"
                    value={d.half_day}
                    onChange={(v) => form.setData('half_day', v)}
                    placeholder="Tidak"
                    options={[
                        { value: 'am', label: 'Pagi (kerja siang)' },
                        { value: 'pm', label: 'Siang (kerja pagi)' },
                    ]}
                    error={errors.half_day}
                />
            )}
            {data && data.strip.length > 0 && <DayStrip days={data.strip} />}
            {data && data.span > data.strip.length && (
                <div className="m-xs m-mt6">
                    dan {data.span - data.strip.length} hari berikutnya
                </div>
            )}
            <div className="m-mt10" aria-live="polite">
                {loading && <div className="m-s">Menghitung…</div>}
                {preview?.problem && (
                    <Note tone="red" icon={IconAlertCircle}>
                        {preview.problem}
                    </Note>
                )}
                {preview && !preview.problem && (
                    <Note tone="green" icon={IconCheck}>
                        {num(preview.days)}{' '}
                        {type?.calendar ? 'hari kalender' : 'hari kerja'}
                        {preview.balance !== null &&
                            ` · sisa cuti jadi ${num(Math.round((preview.balance - preview.days) * 10) / 10)} hari`}
                    </Note>
                )}
            </div>
            <TextArea
                className="m-mt10"
                label="Alasan"
                value={d.reason}
                onChange={(v) => form.setData('reason', v)}
                rows={2}
                maxLength={255}
                error={errors.reason}
            />
            <TextField
                className="m-mt10"
                label="Nomor yang bisa dihubungi"
                type="tel"
                inputMode="tel"
                value={d.contact_phone}
                onChange={(v) => form.setData('contact_phone', v)}
                error={errors.contact_phone}
            />
            <div className="m-mt12">
                <div className="m-s" style={{ marginBottom: 8 }}>
                    Lampiran (foto surat dokter, undangan, dsb.)
                    {preview?.attachment_required && (
                        <b style={{ color: 'var(--red)' }}> · wajib</b>
                    )}
                </div>
                <Photos
                    items={d.attachments.map((f, i) => ({
                        id: i,
                        url: thumbs[i] ?? null,
                        name: f.name,
                    }))}
                    max={3}
                    onAdd={async (files) => {
                        const small = await Promise.all(
                            files.map((f) => compressImage(f)),
                        );
                        form.setData(
                            'attachments',
                            [...d.attachments, ...small].slice(0, 3),
                        );
                    }}
                    onRemove={(id) =>
                        form.setData(
                            'attachments',
                            d.attachments.filter((_, i) => i !== id),
                        )
                    }
                />
                {firstError(errors, 'attachments') && (
                    <div className="m-errtext">
                        {firstError(errors, 'attachments')}
                    </div>
                )}
            </div>
            <Approver name={props.approver} />
            <Submit busy={form.processing} disabled={!!preview?.problem} />
        </form>
    );
}

function OvertimeForm({
    props,
    urls,
    onDone,
}: {
    props: FormProps;
    urls: FormUrls;
    onDone: () => void;
}) {
    const form = useForm({
        date: props.today,
        start_time: '',
        end_time: '',
        reason: '',
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const ready = d.date !== '' && d.start_time !== '' && d.end_time !== '';
    const { data, loading } = usePreview<{ preview: OvertimePreview }>(
        urls.overtime_preview,
        ready
            ? { date: d.date, start_time: d.start_time, end_time: d.end_time }
            : null,
    );
    const preview = data?.preview ?? null;

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(urls.overtime_store, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onDone,
                });
            }}
        >
            <DateField
                className="m-mt12"
                label="Tanggal lembur"
                value={d.date}
                onChange={(v) => form.setData('date', v)}
                error={errors.date}
            />
            <div
                className="m-row m-gap10 m-mt10"
                style={{ alignItems: 'flex-start' }}
            >
                <TextField
                    className="m-grow"
                    label="Mulai"
                    type="time"
                    value={d.start_time}
                    onChange={(v) => form.setData('start_time', v)}
                    error={errors.start_time}
                />
                <TextField
                    className="m-grow"
                    label="Selesai"
                    type="time"
                    value={d.end_time}
                    onChange={(v) => form.setData('end_time', v)}
                    error={errors.end_time}
                />
            </div>
            <div className="m-mt10" aria-live="polite">
                {loading && <div className="m-s">Menghitung…</div>}
                {preview?.problem && (
                    <Note tone="red" icon={IconAlertCircle}>
                        {preview.problem}
                    </Note>
                )}
                {preview && !preview.problem && (
                    <Note tone="green" icon={IconCheck}>
                        {num(preview.hours)} jam · {preview.day_label} · setara{' '}
                        {num(preview.weighted)} jam upah
                    </Note>
                )}
            </div>
            <TextArea
                className="m-mt10"
                label="Pekerjaan yang dilakukan"
                value={d.reason}
                onChange={(v) => form.setData('reason', v)}
                rows={2}
                maxLength={255}
                error={errors.reason}
            />
            <Approver name={props.approver} />
            <Submit busy={form.processing} disabled={!!preview?.problem} />
        </form>
    );
}

function CorrectionForm({
    props,
    urls,
    onDone,
}: {
    props: FormProps;
    urls: FormUrls;
    onDone: () => void;
}) {
    const form = useForm({ date: '', clock_in: '', clock_out: '', reason: '' });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(urls.correction_store, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onDone,
                });
            }}
        >
            <DateField
                className="m-mt12"
                label="Tanggal yang dikoreksi"
                value={d.date}
                min={props.correction.min}
                max={props.today}
                onChange={(v) => form.setData('date', v)}
                error={errors.date}
            />
            <div
                className="m-row m-gap10 m-mt10"
                style={{ alignItems: 'flex-start' }}
            >
                <TextField
                    className="m-grow"
                    label="Jam masuk seharusnya"
                    type="time"
                    value={d.clock_in}
                    onChange={(v) => form.setData('clock_in', v)}
                    error={errors.clock_in}
                />
                <TextField
                    className="m-grow"
                    label="Jam pulang seharusnya"
                    type="time"
                    value={d.clock_out}
                    onChange={(v) => form.setData('clock_out', v)}
                    error={errors.clock_out}
                />
            </div>
            <div className="m-xs m-mt6" style={{ padding: '0 4px' }}>
                Isi jam masuk, jam pulang, atau keduanya. Koreksi paling lama{' '}
                {props.correction.days} hari setelah kejadian.
            </div>
            <TextArea
                className="m-mt10"
                label="Alasan"
                value={d.reason}
                onChange={(v) => form.setData('reason', v)}
                rows={2}
                maxLength={200}
                error={errors.reason}
            />
            <Approver name={props.approver} />
            <Submit busy={form.processing} />
        </form>
    );
}

/** Isi lembar "Buat pengajuan": segmen Cuti, Lembur, Koreksi. Ketiganya tetap terpasang (disembunyikan) supaya isian tidak hilang saat berpindah segmen. */
export function RequestForm({
    kind,
    onKind,
    props,
    urls,
    onDone,
}: {
    kind: FormKind;
    onKind: (k: FormKind) => void;
    props: FormProps;
    urls: FormUrls;
    onDone: () => void;
}) {
    return (
        <>
            <Seg
                options={[
                    { value: 'leave', label: 'Cuti' },
                    { value: 'overtime', label: 'Lembur' },
                    { value: 'correction', label: 'Koreksi' },
                ]}
                value={kind}
                onChange={onKind}
            />
            <div hidden={kind !== 'leave'}>
                <LeaveForm props={props} urls={urls} onDone={onDone} />
            </div>
            <div hidden={kind !== 'overtime'}>
                <OvertimeForm props={props} urls={urls} onDone={onDone} />
            </div>
            <div hidden={kind !== 'correction'}>
                <CorrectionForm props={props} urls={urls} onDone={onDone} />
            </div>
        </>
    );
}
