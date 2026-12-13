import { Head, router, useForm } from '@inertiajs/react';
import { IconAlertCircle, IconChevronDown } from '@tabler/icons-react';
import { useState } from 'react';
import {
    Btn,
    Card,
    Dock,
    Header,
    Note,
    Photos,
    Section,
    TextArea,
    TextField,
    mobileLayout,
    rupiah,
    tglPendek,
} from '@/admin/mobile';
import { ConfirmSheet, compressImage } from '../ajuan/_parts';

type Day = {
    date: string;
    city: string;
    customer: string | null;
    planned_total: number;
    act_other_label: string | null;
} & Record<string, number | string | null>;
type Receipt = {
    id: number;
    name: string;
    url: string | null;
    destroy_url: string | null;
};

type Props = {
    trip: {
        id: number;
        number: string | null;
        destination: string;
        total_advance: number;
        review_note: string | null;
    };
    values: {
        days: Day[];
        actual_hotel: number;
        actual_meal: number;
        settlement_note: string;
    };
    planned: { hotel: number; meal: number };
    costs: Record<string, string>;
    receipts: Receipt[];
    max_receipts: number;
    urls: { show: string; save: string; receipts: string };
};

const money = (v: unknown) => Number(v) || 0;

export default function DinasSettlement({
    trip,
    values,
    planned,
    costs,
    receipts,
    max_receipts,
    urls,
}: Props) {
    const actualKey = (c: string) => `act_${c.slice(5)}`;
    const form = useForm({
        days: values.days.map((d) => ({
            date: d.date,
            ...Object.fromEntries(
                Object.keys(costs).map((c) => [
                    actualKey(c),
                    String(d[actualKey(c)] ?? 0),
                ]),
            ),
            act_other_label: d.act_other_label ?? '',
        })) as Record<string, string>[],
        actual_hotel: String(values.actual_hotel),
        actual_meal: String(values.actual_meal),
        settlement_note: values.settlement_note,
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const [open, setOpen] = useState<number | null>(0);
    const [uploading, setUploading] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [removing, setRemoving] = useState<Receipt | null>(null);
    const [busy, setBusy] = useState(false);

    // Hanya penjumlahan isian untuk umpan balik; selisih resmi dihitung server saat disimpan.
    const dayTotal = (i: number) =>
        Object.keys(costs).reduce(
            (sum, c) => sum + money(d.days[i]?.[actualKey(c)]),
            0,
        );
    const total =
        d.days.reduce((sum, _, i) => sum + dayTotal(i), 0) +
        money(d.actual_hotel) +
        money(d.actual_meal);
    const diff = trip.total_advance - total;

    const setDay = (i: number, key: string, value: string) =>
        form.setData(
            'days',
            d.days.map((day, n) => (n === i ? { ...day, [key]: value } : day)),
        );

    const save = (action: 'draft' | 'submit') => {
        form.transform((x) => ({ ...x, action }));
        form.put(urls.save, { preserveScroll: true });
    };

    const upload = async (files: File[]) => {
        setProblem(null);
        const ready = await Promise.all(files.map((f) => compressImage(f)));
        router.post(
            urls.receipts,
            { files: ready },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onStart: () => setUploading(true),
                onFinish: () => setUploading(false),
                onError: (e) =>
                    setProblem(Object.values(e)[0] ?? 'Gagal mengunggah.'),
            },
        );
    };

    const hasErrors = Object.keys(errors).length > 0;

    return (
        <>
            <Head title="Pertanggungjawaban dinas" />
            <Header
                title="Pertanggungjawaban"
                subtitle={trip.number ?? trip.destination}
                back={urls.show}
            />
            {trip.review_note && (
                <div className="m-mt12">
                    <Note tone="amber" icon={IconAlertCircle}>
                        Dikembalikan Keuangan: {trip.review_note}
                    </Note>
                </div>
            )}
            <div className="m-s" style={{ marginBottom: 10 }}>
                Isi biaya yang sebenarnya keluar. Angka awal mengikuti rencana
                bila belum pernah disimpan.
            </div>
            <div className="m-list">
                {values.days.map((day, i) => {
                    const on = open === i;

                    return (
                        <Card key={day.date}>
                            <button
                                type="button"
                                className="m-row m-gap10"
                                style={{ width: '100%', textAlign: 'left' }}
                                aria-expanded={on}
                                onClick={() => setOpen(on ? null : i)}
                            >
                                <div className="m-grow">
                                    <div className="m-h3">
                                        {tglPendek(day.date)} · {day.city}
                                    </div>
                                    {day.customer && (
                                        <div className="m-xs m-trunc">
                                            {day.customer}
                                        </div>
                                    )}
                                </div>
                                <span style={{ fontWeight: 600 }}>
                                    {rupiah(dayTotal(i))}
                                </span>
                                <IconChevronDown
                                    size={20}
                                    style={{
                                        transform: on
                                            ? 'rotate(180deg)'
                                            : undefined,
                                    }}
                                />
                            </button>
                            {on && (
                                <div className="m-col m-gap10 m-mt12">
                                    {Object.entries(costs).map(([c, label]) => (
                                        <TextField
                                            key={c}
                                            label={label}
                                            type="number"
                                            inputMode="decimal"
                                            min={0}
                                            step="any"
                                            value={
                                                d.days[i]?.[actualKey(c)] ?? ''
                                            }
                                            onChange={(v) =>
                                                setDay(i, actualKey(c), v)
                                            }
                                            error={
                                                errors[
                                                    `days.${i}.${actualKey(c)}`
                                                ]
                                            }
                                        />
                                    ))}
                                    {money(d.days[i]?.act_other) > 0 && (
                                        <TextField
                                            label="Jenis biaya lain-lain (mis. materai)"
                                            value={
                                                d.days[i]?.act_other_label ?? ''
                                            }
                                            maxLength={60}
                                            onChange={(v) =>
                                                setDay(i, 'act_other_label', v)
                                            }
                                            error={
                                                errors[
                                                    `days.${i}.act_other_label`
                                                ]
                                            }
                                        />
                                    )}
                                    <div className="m-xs">
                                        Rencana hari ini:{' '}
                                        {rupiah(day.planned_total)}
                                    </div>
                                </div>
                            )}
                        </Card>
                    );
                })}
            </div>
            <Section title="Hotel dan makan" />
            <Card>
                <div className="m-col m-gap10">
                    <TextField
                        label="Hotel"
                        type="number"
                        inputMode="decimal"
                        min={0}
                        step="any"
                        value={d.actual_hotel}
                        onChange={(v) => form.setData('actual_hotel', v)}
                        error={errors.actual_hotel}
                    />
                    <div className="m-xs" style={{ marginTop: -4 }}>
                        Rencana: {rupiah(planned.hotel)}
                    </div>
                    <TextField
                        label="Uang makan"
                        type="number"
                        inputMode="decimal"
                        min={0}
                        step="any"
                        value={d.actual_meal}
                        onChange={(v) => form.setData('actual_meal', v)}
                        error={errors.actual_meal}
                    />
                    <div className="m-xs" style={{ marginTop: -4 }}>
                        Rencana: {rupiah(planned.meal)}
                    </div>
                </div>
            </Card>
            <Section title="Bukti dan nota" />
            <Photos
                items={receipts.map((r) => ({
                    id: r.id,
                    url: r.url,
                    name: r.name,
                }))}
                max={max_receipts}
                uploading={uploading}
                onAdd={upload}
                onRemove={(id) =>
                    setRemoving(receipts.find((r) => r.id === id) ?? null)
                }
            />
            <div className="m-xs m-mt8">
                Lampirkan minimal satu foto nota bila ada biaya. Foto diperkecil
                otomatis sebelum diunggah.
            </div>
            {problem && <div className="m-errtext">{problem}</div>}
            <TextArea
                className="m-mt16"
                label="Catatan"
                value={d.settlement_note}
                onChange={(v) => form.setData('settlement_note', v)}
                rows={2}
                maxLength={2000}
                error={errors.settlement_note}
            />
            <div className="m-mt16">
                <Card>
                    <div className="m-kv">
                        <span>Total biaya</span>
                        <span>{rupiah(total)}</span>
                    </div>
                    <div className="m-kv">
                        <span>Uang muka</span>
                        <span>{rupiah(trip.total_advance)}</span>
                    </div>
                    <div className="m-kv m-total">
                        <span>
                            {diff >= 0
                                ? 'Sisa disetor kembali'
                                : 'Kurang bayar'}
                        </span>
                        <span>{rupiah(Math.abs(diff))}</span>
                    </div>
                    <div className="m-xs m-mt4">
                        Perkiraan; selisih resmi dihitung saat disimpan.
                    </div>
                </Card>
            </div>
            {hasErrors && (
                <div className="m-mt12">
                    <Note tone="red" icon={IconAlertCircle}>
                        Ada isian yang perlu diperbaiki (ditandai merah).
                    </Note>
                </div>
            )}
            <Dock>
                <div className="m-row m-gap10">
                    <Btn
                        variant="line"
                        disabled={form.processing}
                        onClick={() => save('draft')}
                    >
                        Simpan draf
                    </Btn>
                    <Btn
                        loading={form.processing}
                        onClick={() => save('submit')}
                    >
                        Kirim
                    </Btn>
                </div>
            </Dock>
            <ConfirmSheet
                open={removing !== null}
                title="Hapus foto nota?"
                text={
                    removing
                        ? `${removing.name} akan dihapus dari bukti perjalanan ini.`
                        : ''
                }
                action="Ya, hapus"
                busy={busy}
                onClose={() => setRemoving(null)}
                onConfirm={() =>
                    removing?.destroy_url &&
                    router.delete(removing.destroy_url, {
                        preserveScroll: true,
                        preserveState: true,
                        onStart: () => setBusy(true),
                        onFinish: () => {
                            setBusy(false);
                            setRemoving(null);
                        },
                    })
                }
            />
        </>
    );
}

DinasSettlement.layout = mobileLayout({ nav: false, dock: true });
