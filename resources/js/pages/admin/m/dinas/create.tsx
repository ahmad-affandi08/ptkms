import { Head, useForm } from '@inertiajs/react';
import { IconAlertCircle, IconChevronDown } from '@tabler/icons-react';
import { useEffect, useRef, useState } from 'react';
import {
    Btn,
    Card,
    DateField,
    Dock,
    Header,
    Note,
    Section,
    Seg,
    SelectField,
    Switch,
    TextArea,
    TextField,
    mobileLayout,
    rupiah,
    tglPendek,
} from '@/admin/mobile';

const COSTS = [
    'cost_transit',
    'cost_local',
    'cost_rental',
    'cost_fuel',
    'cost_toll',
    'cost_other',
] as const;

type Num = number | string;
type Day = {
    date: string;
    city: string;
    customer: string;
    device: string;
    purpose: string;
    other_label: string;
} & Record<(typeof COSTS)[number], Num>;

type Values = {
    depart_on: string;
    return_on: string;
    origin_city: string;
    divisions: string[];
    division_other: string;
    types: number[];
    type_other: string;
    sales_order_id: string;
    so_number: string;
    transport: string[];
    ticket_destination: string;
    go_date: string;
    go_time: string;
    back_date: string;
    back_time: string;
    baggage_kg: Num;
    hotel_nights: Num;
    hotel_rate: Num;
    hotel_by_office: boolean;
    hotel_note: string;
    meal_days: Num;
    meal_rate: Num;
    pay_method: string;
    bank_name: string;
    account_name: string;
    account_no: string;
    notes: string;
    approver1_id: string;
    approver2_id: string;
    days: Day[];
};

type Props = {
    values: Values;
    employee: { name: string; job_title: string | null };
    options: {
        divisions: Record<string, string>;
        types: Record<string, string>;
        transports: Record<string, string>;
        pay_methods: Record<string, string>;
        so_required_types: number[];
        costs: Record<string, string>;
        approvers: Record<string, string>;
        orders: Record<string, string>;
    };
    rules: {
        meal_rate: number;
        hotel_cap: number;
        max_days: number;
        back_days: number;
    };
    urls: { index: string; save: string };
};

const money = (v: unknown) => Number(v) || 0;
const list = (o: Record<string, string>) =>
    Object.entries(o).map(([value, label]) => ({ value, label }));

/** Tanggal berangkat sampai pulang (YYYY-MM-DD), dihitung dalam UTC seperti form desktop. */
function datesBetween(from: string, to: string, max: number): string[] {
    const start = Date.parse(`${from}T00:00:00Z`);
    const end = Date.parse(`${to}T00:00:00Z`);
    const out: string[] = [];

    for (let t = start; t <= end && out.length < max; t += 86_400_000) {
        out.push(new Date(t).toISOString().slice(0, 10));
    }

    return out;
}

const blankDay = (date: string, city: string): Day => ({
    date,
    city,
    customer: '',
    device: '',
    purpose: '',
    other_label: '',
    cost_transit: '',
    cost_local: '',
    cost_rental: '',
    cost_fuel: '',
    cost_toll: '',
    cost_other: '',
});

/** Pilihan ganda sebagai tombol yang bisa dinyalakan (divisi, jenis, transportasi). */
function Picks<T extends string | number>({
    label,
    options,
    value,
    onChange,
    error,
}: {
    label: string;
    options: [T, string][];
    value: T[];
    onChange: (v: T[]) => void;
    error?: string;
}) {
    return (
        <div className="m-mt12">
            <div className="m-s" style={{ marginBottom: 8 }}>
                {label}
            </div>
            <div className="m-row m-gap8" style={{ flexWrap: 'wrap' }}>
                {options.map(([v, text]) => {
                    const on = value.includes(v);

                    return (
                        <button
                            key={String(v)}
                            type="button"
                            aria-pressed={on}
                            className={`m-btn m-sm m-auto${on ? '' : ' m-line'}`}
                            onClick={() =>
                                onChange(
                                    on
                                        ? value.filter((x) => x !== v)
                                        : [...value, v],
                                )
                            }
                        >
                            {text}
                        </button>
                    );
                })}
            </div>
            {error && <div className="m-errtext">{error}</div>}
        </div>
    );
}

/** Pengajuan perjalanan dinas di ponsel: isian dan aturannya sama dengan form desktop (FormRequest yang sama), langsung dikirim ke atasan. */
export default function DinasCreate({
    values,
    employee,
    options,
    rules,
    urls,
}: Props) {
    const form = useForm<Values>(values);
    const d = form.data;
    const err = form.errors as Record<string, string | undefined>;
    const set = (patch: Partial<Values>) =>
        form.setData((data) => ({ ...data, ...patch }));
    const [open, setOpen] = useState<number | null>(0);
    // Malam hotel dan hari makan mengikuti lama perjalanan sampai diubah sendiri.
    const touched = useRef(false);

    const dates =
        d.depart_on && d.return_on
            ? datesBetween(d.depart_on, d.return_on, rules.max_days + 1)
            : [];
    const span = dates.length;
    const tooLong = span > rules.max_days;

    // Satu baris per tanggal: isian yang sudah ada dipertahankan, tanggal baru memakai kota baris terakhir.
    useEffect(() => {
        if (span === 0 || tooLong) {
            return;
        }

        const city = d.days[d.days.length - 1]?.city ?? '';
        set({
            days: dates.map(
                (date) =>
                    d.days.find((row) => row.date === date) ??
                    blankDay(date, city),
            ),
            ...(touched.current
                ? {}
                : { hotel_nights: Math.max(span - 1, 0), meal_days: span }),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [d.depart_on, d.return_on]);

    const setDay = (i: number, patch: Partial<Day>) =>
        set({
            days: d.days.map((day, n) =>
                n === i ? { ...day, ...patch } : day,
            ),
        });
    const dayTotal = (day: Day) =>
        COSTS.reduce((sum, c) => sum + money(day[c]), 0);
    const total =
        d.days.reduce((sum, day) => sum + dayTotal(day), 0) +
        money(d.hotel_nights) * money(d.hotel_rate) +
        money(d.meal_days) * money(d.meal_rate);
    const needsSo = d.types.some((t) => options.so_required_types.includes(t));
    const usesTicket =
        d.transport.includes('plane') || d.transport.includes('train');
    const overCap =
        money(d.hotel_nights) > 0 && money(d.hotel_rate) > rules.hotel_cap;
    const hasErrors = Object.keys(err).length > 0;
    const send = () => {
        form.transform((x) => ({ ...x, action: 'submit' }));
        form.post(urls.save, { preserveScroll: true });
    };
    const number = (
        label: string,
        key: 'hotel_nights' | 'hotel_rate' | 'meal_days' | 'meal_rate',
    ) => (
        <TextField
            label={label}
            type="number"
            inputMode="numeric"
            min={0}
            value={d[key]}
            onChange={(v) => {
                touched.current ||=
                    key === 'hotel_nights' || key === 'meal_days';
                set({ [key]: v } as Partial<Values>);
            }}
            error={err[key]}
        />
    );

    return (
        <>
            <Head title="Ajukan perjalanan dinas" />
            <Header
                title="Ajukan perjalanan dinas"
                subtitle={employee.name}
                back={urls.index}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    send();
                }}
            >
                <Section title="Perjalanan" />
                <Card>
                    <div className="m-col m-gap10">
                        <TextField
                            label="Kota asal"
                            value={d.origin_city}
                            maxLength={80}
                            onChange={(v) => set({ origin_city: v })}
                            error={err.origin_city}
                        />
                        <DateField
                            label="Tanggal berangkat"
                            value={d.depart_on}
                            onChange={(v) => set({ depart_on: v })}
                            error={err.depart_on}
                        />
                        <DateField
                            label="Tanggal pulang"
                            value={d.return_on}
                            min={d.depart_on || undefined}
                            onChange={(v) => set({ return_on: v })}
                            error={err.return_on}
                        />
                        {span > 0 && (
                            <div
                                className="m-xs"
                                style={tooLong ? { color: 'var(--red)' } : {}}
                            >
                                {tooLong
                                    ? `Perjalanan paling lama ${rules.max_days} hari.`
                                    : `${span} hari${span > 1 ? `, ${span - 1} malam` : ''}.`}
                            </div>
                        )}
                    </div>
                </Card>

                <Section title="Divisi dan jenis" />
                <Picks
                    label="Divisi"
                    options={Object.entries(options.divisions)}
                    value={d.divisions}
                    onChange={(v) => set({ divisions: v })}
                    error={err.divisions}
                />
                {d.divisions.includes('other') && (
                    <TextField
                        className="m-mt10"
                        label="Divisi lain"
                        value={d.division_other}
                        maxLength={80}
                        onChange={(v) => set({ division_other: v })}
                        error={err.division_other}
                    />
                )}
                <Picks
                    label="Jenis perjalanan"
                    options={Object.entries(options.types).map(
                        ([k, label]) => [Number(k), label] as [number, string],
                    )}
                    value={d.types}
                    onChange={(v) => set({ types: v })}
                    error={err.types}
                />
                {d.types.includes(9) && (
                    <TextField
                        className="m-mt10"
                        label="Jenis lain"
                        value={d.type_other}
                        maxLength={120}
                        onChange={(v) => set({ type_other: v })}
                        error={err.type_other}
                    />
                )}
                <SelectField
                    className="m-mt10"
                    label="Pesanan penjualan (SO)"
                    placeholder="Pilih bila ada"
                    value={d.sales_order_id}
                    options={list(options.orders)}
                    onChange={(v) =>
                        set({
                            sales_order_id: v,
                            // Nomor SO terisi dari pesanan; tetap bisa diketik sendiri untuk SO di luar sistem.
                            ...(v
                                ? {
                                      so_number:
                                          options.orders[v]?.split(' · ')[0] ??
                                          d.so_number,
                                  }
                                : {}),
                        })
                    }
                    error={err.sales_order_id}
                />
                <TextField
                    className="m-mt10"
                    label={
                        needsSo
                            ? 'Nomor SO (wajib untuk instalasi / training)'
                            : 'Nomor SO'
                    }
                    value={d.so_number}
                    maxLength={60}
                    onChange={(v) => set({ so_number: v })}
                    error={err.so_number}
                />

                <Section title="Rincian per hari" />
                {d.days.length === 0 ? (
                    <div className="m-s">
                        Isi tanggal berangkat dan pulang dulu.
                    </div>
                ) : (
                    <div className="m-list">
                        {d.days.map((day, i) => {
                            const on = open === i;
                            const dayErr = Object.keys(err).some((k) =>
                                k.startsWith(`days.${i}.`),
                            );

                            return (
                                <Card key={day.date}>
                                    <button
                                        type="button"
                                        className="m-row m-gap10"
                                        style={{
                                            width: '100%',
                                            textAlign: 'left',
                                        }}
                                        aria-expanded={on}
                                        onClick={() => setOpen(on ? null : i)}
                                    >
                                        <div className="m-grow">
                                            <div
                                                className="m-h3"
                                                style={
                                                    dayErr
                                                        ? {
                                                              color: 'var(--red)',
                                                          }
                                                        : {}
                                                }
                                            >
                                                Hari {i + 1} ·{' '}
                                                {tglPendek(day.date)}
                                            </div>
                                            <div className="m-xs m-trunc">
                                                {day.city || 'Kota belum diisi'}
                                            </div>
                                        </div>
                                        <span style={{ fontWeight: 600 }}>
                                            {rupiah(dayTotal(day))}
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
                                            <TextField
                                                label="Kota tujuan"
                                                value={day.city}
                                                maxLength={80}
                                                onChange={(v) =>
                                                    setDay(i, { city: v })
                                                }
                                                error={err[`days.${i}.city`]}
                                            />
                                            <TextField
                                                label="Customer / rumah sakit"
                                                value={day.customer}
                                                maxLength={160}
                                                onChange={(v) =>
                                                    setDay(i, { customer: v })
                                                }
                                                error={
                                                    err[`days.${i}.customer`]
                                                }
                                            />
                                            <TextField
                                                label="Prospek / nama alat"
                                                value={day.device}
                                                maxLength={160}
                                                onChange={(v) =>
                                                    setDay(i, { device: v })
                                                }
                                                error={err[`days.${i}.device`]}
                                            />
                                            <TextField
                                                label="Tujuan kunjungan"
                                                value={day.purpose}
                                                maxLength={255}
                                                onChange={(v) =>
                                                    setDay(i, { purpose: v })
                                                }
                                                error={err[`days.${i}.purpose`]}
                                            />
                                            {COSTS.map((c) => (
                                                <TextField
                                                    key={c}
                                                    label={options.costs[c]}
                                                    type="number"
                                                    inputMode="numeric"
                                                    min={0}
                                                    placeholder="0"
                                                    value={day[c]}
                                                    onChange={(v) =>
                                                        setDay(i, {
                                                            [c]: v,
                                                        } as Partial<Day>)
                                                    }
                                                    error={
                                                        err[`days.${i}.${c}`]
                                                    }
                                                />
                                            ))}
                                            {money(day.cost_other) > 0 && (
                                                <TextField
                                                    label="Jenis biaya lain-lain (mis. materai)"
                                                    value={day.other_label}
                                                    maxLength={60}
                                                    onChange={(v) =>
                                                        setDay(i, {
                                                            other_label: v,
                                                        })
                                                    }
                                                    error={
                                                        err[
                                                            `days.${i}.other_label`
                                                        ]
                                                    }
                                                />
                                            )}
                                        </div>
                                    )}
                                </Card>
                            );
                        })}
                    </div>
                )}
                {err.days && <div className="m-errtext">{err.days}</div>}

                <Section title="Transportasi" />
                <Picks
                    label="Moda (boleh lebih dari satu)"
                    options={Object.entries(options.transports)}
                    value={d.transport}
                    onChange={(v) => set({ transport: v })}
                    error={err.transport}
                />
                {usesTicket && (
                    <Card className="m-mt12">
                        <div className="m-col m-gap10">
                            <TextField
                                label="Bandara / stasiun tujuan"
                                value={d.ticket_destination}
                                maxLength={120}
                                onChange={(v) => set({ ticket_destination: v })}
                                error={err.ticket_destination}
                            />
                            <DateField
                                label="Tanggal pergi"
                                value={d.go_date}
                                onChange={(v) => set({ go_date: v })}
                                error={err.go_date}
                            />
                            <TextField
                                label="Jam pergi"
                                type="time"
                                value={d.go_time}
                                onChange={(v) => set({ go_time: v })}
                                error={err.go_time}
                            />
                            <DateField
                                label="Tanggal kembali"
                                value={d.back_date}
                                onChange={(v) => set({ back_date: v })}
                                error={err.back_date}
                            />
                            <TextField
                                label="Jam kembali"
                                type="time"
                                value={d.back_time}
                                onChange={(v) => set({ back_time: v })}
                                error={err.back_time}
                            />
                            <TextField
                                label="Bagasi (kg)"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={100}
                                value={d.baggage_kg}
                                onChange={(v) => set({ baggage_kg: v })}
                                error={err.baggage_kg}
                            />
                        </div>
                    </Card>
                )}

                <Section title="Hotel dan uang makan" />
                <Card>
                    <div className="m-col m-gap10">
                        {number('Malam hotel', 'hotel_nights')}
                        {number('Tarif hotel per malam (Rp)', 'hotel_rate')}
                        <div className="m-row m-between m-gap10">
                            <span className="m-s">Hotel dipesan kantor</span>
                            <Switch
                                label="Hotel dipesan kantor"
                                on={d.hotel_by_office}
                                onChange={(v) => set({ hotel_by_office: v })}
                            />
                        </div>
                        <TextField
                            label={
                                overCap
                                    ? `Alasan tarif di atas ${rupiah(rules.hotel_cap)} (wajib)`
                                    : 'Catatan hotel'
                            }
                            value={d.hotel_note}
                            maxLength={255}
                            onChange={(v) => set({ hotel_note: v })}
                            error={err.hotel_note}
                        />
                        {number('Hari uang makan', 'meal_days')}
                        {number('Uang makan per hari (Rp)', 'meal_rate')}
                    </div>
                </Card>

                <Section title="Pencairan uang muka" />
                <Seg
                    options={list(options.pay_methods)}
                    value={d.pay_method}
                    onChange={(v) => set({ pay_method: v })}
                />
                {d.pay_method === 'transfer' && (
                    <div className="m-col m-gap10 m-mt12">
                        <TextField
                            label="Bank"
                            value={d.bank_name}
                            maxLength={80}
                            onChange={(v) => set({ bank_name: v })}
                            error={err.bank_name}
                        />
                        <TextField
                            label="Nama pemilik rekening"
                            value={d.account_name}
                            maxLength={120}
                            onChange={(v) => set({ account_name: v })}
                            error={err.account_name}
                        />
                        <TextField
                            label="Nomor rekening"
                            inputMode="numeric"
                            value={d.account_no}
                            maxLength={40}
                            onChange={(v) => set({ account_no: v })}
                            error={err.account_no}
                        />
                    </div>
                )}

                <Section title="Persetujuan" />
                <SelectField
                    label="Atasan penyetuju"
                    placeholder="Pilih atasan"
                    value={d.approver1_id}
                    options={list(options.approvers)}
                    onChange={(v) => set({ approver1_id: v })}
                    error={err.approver1_id}
                />
                <SelectField
                    className="m-mt10"
                    label="Atasan kedua (bila perlu)"
                    placeholder="Tidak ada"
                    value={d.approver2_id}
                    options={list(options.approvers)}
                    onChange={(v) => set({ approver2_id: v })}
                    error={err.approver2_id}
                />
                <TextArea
                    className="m-mt10"
                    label="Catatan"
                    value={d.notes}
                    rows={2}
                    maxLength={2000}
                    onChange={(v) => set({ notes: v })}
                    error={err.notes}
                />

                <div className="m-mt16">
                    <Card>
                        <div className="m-kv m-total">
                            <span>Uang muka diajukan</span>
                            <span>{rupiah(total)}</span>
                        </div>
                        <div className="m-xs m-mt4">
                            Perkiraan; jumlah resmi dihitung saat disimpan.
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
            </form>
            <Dock>
                <Btn
                    loading={form.processing}
                    disabled={tooLong}
                    onClick={send}
                >
                    Kirim ke atasan
                </Btn>
            </Dock>
        </>
    );
}

DinasCreate.layout = mobileLayout({ nav: false, dock: true });
