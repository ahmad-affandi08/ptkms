import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    Group,
    Radio,
    SimpleGrid,
    Stack,
    Text,
} from '@mantine/core';
import { useEffect, useRef } from 'react';
import {
    DateField,
    DateText,
    Money,
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    SwitchField,
    TextareaField,
    TextField,
} from '@/admin/components';
import { TimeField } from '../_parts/TimeField';

type Day = {
    date: string;
    city: string;
    customer: string;
    device: string;
    purpose: string;
    other_label: string;
    cost_transit: number | '';
    cost_local: number | '';
    cost_rental: number | '';
    cost_fuel: number | '';
    cost_toll: number | '';
    cost_other: number | '';
};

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
    baggage_kg: number | '';
    hotel_nights: number | '';
    hotel_rate: number | '';
    hotel_by_office: boolean;
    hotel_note: string;
    meal_days: number | '';
    meal_rate: number | '';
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
    trip: {
        id: number;
        number: string | null;
        status: string;
        reject_note: string | null;
    } | null;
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

const COST_KEYS = [
    'cost_transit',
    'cost_local',
    'cost_rental',
    'cost_fuel',
    'cost_toll',
    'cost_other',
] as const;
const num = (v: number | '' | null | undefined) =>
    typeof v === 'number' && Number.isFinite(v) ? v : 0;

/** Semua tanggal dari berangkat sampai pulang (YYYY-MM-DD), dihitung dengan UTC supaya tidak bergeser zona waktu. */
function datesBetween(from: string, to: string, max: number): string[] {
    const start = Date.parse(`${from}T00:00:00Z`);
    const end = Date.parse(`${to}T00:00:00Z`);

    if (Number.isNaN(start) || Number.isNaN(end) || end < start) {
        return [];
    }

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

export default function BusinessTripForm({
    trip,
    values,
    employee,
    options,
    rules,
    urls,
}: Props) {
    const form = useForm<Values>(values);
    const d = form.data;
    const dates = datesBetween(d.depart_on, d.return_on, rules.max_days + 1);
    const span = dates.length;
    const autoNights = useRef(trip ? null : 0);
    const autoMeal = useRef(trip ? null : 0);

    // Satu baris per tanggal: baris yang sudah diisi dipertahankan, tanggal baru ditambah, tanggal di luar rentang dibuang.
    useEffect(() => {
        if (span === 0 || span > rules.max_days) {
            return;
        }

        const current = form.data.days;
        const same =
            current.length === span &&
            current.every((row, i) => row.date === dates[i]);

        if (same) {
            return;
        }

        const city = current[current.length - 1]?.city ?? '';
        const next = dates.map(
            (date) =>
                current.find((row) => row.date === date) ??
                blankDay(date, city),
        );
        form.setData('days', next);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [d.depart_on, d.return_on]);

    // Malam hotel dan hari uang makan mengikuti lama perjalanan, selama belum diubah sendiri oleh pemohon.
    useEffect(() => {
        if (span === 0) {
            return;
        }

        if (
            autoNights.current !== null &&
            num(form.data.hotel_nights) === autoNights.current
        ) {
            autoNights.current = Math.max(span - 1, 0);
            form.setData('hotel_nights', autoNights.current);
        }

        if (
            autoMeal.current !== null &&
            num(form.data.meal_days) === autoMeal.current
        ) {
            autoMeal.current = span;
            form.setData('meal_days', span);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [span]);

    const daysTotal = d.days.reduce(
        (sum, day) => sum + COST_KEYS.reduce((s, k) => s + num(day[k]), 0),
        0,
    );
    const hotelTotal = num(d.hotel_nights) * num(d.hotel_rate);
    const mealTotal = num(d.meal_days) * num(d.meal_rate);
    const total = daysTotal + hotelTotal + mealTotal;
    const needsSo = d.types.some((t) => options.so_required_types.includes(t));
    const usesTicket =
        d.transport.includes('plane') || d.transport.includes('train');
    const overCap =
        num(d.hotel_nights) > 0 && num(d.hotel_rate) > rules.hotel_cap;
    const tooLong = span > rules.max_days;
    const err = form.errors as Record<string, string | undefined>;

    const toggle = (
        key: 'divisions' | 'transport',
        value: string,
        on: boolean,
    ) =>
        form.setData((data) => ({
            ...data,
            [key]: on
                ? [...data[key], value]
                : data[key].filter((v) => v !== value),
        }));
    const toggleType = (value: number, on: boolean) =>
        form.setData(
            'types',
            on ? [...d.types, value] : d.types.filter((v) => v !== value),
        );

    const send = (action: 'draft' | 'submit') => {
        form.transform((data) => ({ ...data, action }));
        const opts = { preserveScroll: true };

        if (trip) {
            form.put(urls.save, opts);
        } else {
            form.post(urls.save, opts);
        }
    };

    return (
        <>
            <Head
                title={
                    trip ? 'Ubah Perjalanan Dinas' : 'Ajukan Perjalanan Dinas'
                }
            />
            <PageHeader
                title={
                    trip
                        ? `Ubah ${trip.number ?? 'draf perjalanan dinas'}`
                        : 'Ajukan Perjalanan Dinas'
                }
                description={`${employee.name}${employee.job_title ? ` · ${employee.job_title}` : ''}`}
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Perjalanan Dinas', url: urls.index },
                    { label: trip ? 'Ubah' : 'Ajukan' },
                ]}
            />
            {trip?.status === 'rejected' && (
                <Alert color="red" mb="md" title="Pengajuan ini ditolak">
                    {trip.reject_note}. Perbaiki lalu ajukan lagi.
                </Alert>
            )}
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    send('submit');
                }}
            >
                <Section title="Perjalanan">
                    <SimpleGrid cols={{ base: 1, sm: 3 }}>
                        <TextField
                            form={form}
                            name="origin_city"
                            label="Kota asal"
                            required
                        />
                        <DateField
                            form={form}
                            name="depart_on"
                            label="Tanggal berangkat"
                            required
                        />
                        <DateField
                            form={form}
                            name="return_on"
                            label="Tanggal pulang"
                            required
                            minDate={
                                d.depart_on
                                    ? new Date(`${d.depart_on}T00:00:00`)
                                    : undefined
                            }
                        />
                    </SimpleGrid>
                    {span > 0 && (
                        <Text size="sm" c={tooLong ? 'red' : 'dimmed'} mt="xs">
                            {tooLong
                                ? `Perjalanan paling lama ${rules.max_days} hari.`
                                : `${span} hari${span > 1 ? `, ${span - 1} malam` : ''}.`}
                        </Text>
                    )}
                    {err.depart_on === undefined && rules.back_days > 0 && (
                        <Text size="xs" c="dimmed" mt={2}>
                            Pengajuan susulan diterima sampai {rules.back_days}{' '}
                            hari setelah berangkat.
                        </Text>
                    )}
                </Section>

                <Section title="Divisi dan jenis perjalanan">
                    <Stack gap="md">
                        <Checkbox.Group
                            label="Divisi"
                            required
                            error={err.divisions}
                            value={d.divisions}
                            onChange={(v) => form.setData('divisions', v)}
                        >
                            <Group mt={6} gap="lg">
                                {Object.entries(options.divisions).map(
                                    ([k, label]) => (
                                        <Checkbox
                                            key={k}
                                            value={k}
                                            label={label}
                                        />
                                    ),
                                )}
                            </Group>
                        </Checkbox.Group>
                        {d.divisions.includes('other') && (
                            <TextField
                                form={form}
                                name="division_other"
                                label="Divisi lain"
                                required
                            />
                        )}

                        <div>
                            <Text size="sm" fw={500} mb={6}>
                                Jenis perjalanan dinas{' '}
                                <span className="text-(--mantine-color-red-6)">
                                    *
                                </span>
                            </Text>
                            <SimpleGrid cols={{ base: 1, sm: 3 }} spacing="xs">
                                {Object.entries(options.types).map(
                                    ([k, label]) => (
                                        <Checkbox
                                            key={k}
                                            label={`${k}. ${label}`}
                                            checked={d.types.includes(
                                                Number(k),
                                            )}
                                            onChange={(e) =>
                                                toggleType(
                                                    Number(k),
                                                    e.currentTarget.checked,
                                                )
                                            }
                                        />
                                    ),
                                )}
                            </SimpleGrid>
                            {err.types && (
                                <Text size="xs" c="red" mt={4}>
                                    {err.types}
                                </Text>
                            )}
                        </div>
                        {d.types.includes(9) && (
                            <TextField
                                form={form}
                                name="type_other"
                                label="Jenis lain"
                                required
                            />
                        )}

                        <SimpleGrid cols={{ base: 1, sm: 2 }}>
                            <SelectField
                                form={form}
                                name="sales_order_id"
                                label="Pesanan penjualan (SO)"
                                options={options.orders}
                                clearable
                                placeholder="Pilih bila ada"
                                onValueChange={(v: string | null) => {
                                    // Nomor SO terisi dari pesanan yang dipilih; tetap bisa diketik sendiri untuk SO di luar sistem.
                                    const label = v
                                        ? options.orders[v]?.split(' · ')[0]
                                        : '';

                                    if (label) {
                                        form.setData('so_number', label);
                                    }
                                }}
                            />
                            <TextField
                                form={form}
                                name="so_number"
                                label="Nomor SO"
                                required={needsSo}
                                description={
                                    needsSo
                                        ? 'Wajib untuk instalasi / training.'
                                        : undefined
                                }
                            />
                        </SimpleGrid>
                    </Stack>
                </Section>

                <Section
                    title="Rincian per hari"
                    description="Kota, tujuan kunjungan, dan biaya tiap hari. Baris dibuat otomatis dari tanggal berangkat dan pulang."
                >
                    {d.days.length === 0 ? (
                        <Text size="sm" c="dimmed">
                            Isi tanggal berangkat dan pulang dulu.
                        </Text>
                    ) : (
                        <Stack gap="md">
                            {d.days.map((day, i) => (
                                <div
                                    key={day.date}
                                    className="rounded-md border border-(--mantine-color-gray-3) p-3"
                                >
                                    <Group justify="space-between" mb="xs">
                                        <Text fw={600} size="sm">
                                            Hari {i + 1} ·{' '}
                                            <DateText value={day.date} long />
                                        </Text>
                                        <Text size="sm" c="dimmed">
                                            <Money
                                                value={COST_KEYS.reduce(
                                                    (s, k) => s + num(day[k]),
                                                    0,
                                                )}
                                            />
                                        </Text>
                                    </Group>
                                    <SimpleGrid
                                        cols={{ base: 1, sm: 2, lg: 4 }}
                                    >
                                        <TextField
                                            form={form}
                                            name={`days.${i}.city`}
                                            label="Kota tujuan"
                                            required
                                        />
                                        <TextField
                                            form={form}
                                            name={`days.${i}.customer`}
                                            label="Customer / rumah sakit"
                                        />
                                        <TextField
                                            form={form}
                                            name={`days.${i}.device`}
                                            label="Prospek / nama alat"
                                        />
                                        <TextField
                                            form={form}
                                            name={`days.${i}.purpose`}
                                            label="Tujuan kunjungan"
                                        />
                                    </SimpleGrid>
                                    <SimpleGrid
                                        cols={{ base: 2, sm: 3, lg: 6 }}
                                        mt="xs"
                                    >
                                        {COST_KEYS.map((k) => (
                                            <MoneyField
                                                key={k}
                                                form={form}
                                                name={`days.${i}.${k}`}
                                                label={options.costs[k]}
                                                decimalScale={0}
                                                placeholder="0"
                                            />
                                        ))}
                                    </SimpleGrid>
                                    {num(day.cost_other) > 0 && (
                                        <TextField
                                            form={form}
                                            name={`days.${i}.other_label`}
                                            label="Jenis biaya lain-lain"
                                            required
                                            placeholder="mis. materai"
                                            mt="xs"
                                        />
                                    )}
                                </div>
                            ))}
                        </Stack>
                    )}
                    {err.days && (
                        <Text size="xs" c="red" mt="xs">
                            {err.days}
                        </Text>
                    )}
                </Section>

                <Section
                    title="Transportasi"
                    description="Isi bagian tiket bila tiket dibelikan kantor."
                >
                    <Stack gap="md">
                        <Group gap="lg">
                            {Object.entries(options.transports).map(
                                ([k, label]) => (
                                    <Checkbox
                                        key={k}
                                        label={label}
                                        checked={d.transport.includes(k)}
                                        onChange={(e) =>
                                            toggle(
                                                'transport',
                                                k,
                                                e.currentTarget.checked,
                                            )
                                        }
                                    />
                                ),
                            )}
                        </Group>
                        {usesTicket && (
                            <SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }}>
                                <TextField
                                    form={form}
                                    name="ticket_destination"
                                    label="Bandara / stasiun tujuan"
                                />
                                <NumberField
                                    form={form}
                                    name="baggage_kg"
                                    label="Bagasi (kg)"
                                    min={0}
                                    max={100}
                                    decimalScale={0}
                                />
                                <div />
                                <DateField
                                    form={form}
                                    name="go_date"
                                    label="Pergi: tanggal"
                                />
                                <TimeField
                                    form={form}
                                    name="go_time"
                                    label="Pergi: jam"
                                />
                                <div />
                                <DateField
                                    form={form}
                                    name="back_date"
                                    label="Pulang: tanggal"
                                />
                                <TimeField
                                    form={form}
                                    name="back_time"
                                    label="Pulang: jam"
                                />
                            </SimpleGrid>
                        )}
                    </Stack>
                </Section>

                <Section title="Hotel dan uang makan">
                    <SimpleGrid cols={{ base: 1, sm: 3 }}>
                        <NumberField
                            form={form}
                            name="hotel_nights"
                            label="Malam hotel"
                            min={0}
                            max={60}
                            decimalScale={0}
                            onValueChange={() => (autoNights.current = null)}
                        />
                        <MoneyField
                            form={form}
                            name="hotel_rate"
                            label="Tarif per malam"
                            decimalScale={0}
                        />
                        <div className="self-end pb-1">
                            <SwitchField
                                form={form}
                                name="hotel_by_office"
                                label="Dipesankan oleh kantor"
                            />
                        </div>
                    </SimpleGrid>
                    {overCap && (
                        <Alert color="orange" mt="xs">
                            Tarif di atas batas wajar{' '}
                            <Money value={rules.hotel_cap} /> per malam. Tulis
                            alasannya di catatan hotel.
                        </Alert>
                    )}
                    <TextField
                        form={form}
                        name="hotel_note"
                        label="Catatan hotel"
                        required={overCap}
                        description="Mis. hotel tidak terdaftar di online travel, atau alasan tarif lebih tinggi."
                        mt="xs"
                    />
                    <SimpleGrid cols={{ base: 1, sm: 3 }} mt="md">
                        <NumberField
                            form={form}
                            name="meal_days"
                            label="Hari uang makan"
                            min={0}
                            max={rules.max_days}
                            decimalScale={0}
                            onValueChange={() => (autoMeal.current = null)}
                        />
                        <MoneyField
                            form={form}
                            name="meal_rate"
                            label="Uang makan per hari"
                            decimalScale={0}
                            description={`Standar perusahaan: Rp ${rules.meal_rate.toLocaleString('id-ID')}`}
                        />
                    </SimpleGrid>
                </Section>

                <Section title="Pembayaran uang muka">
                    <Radio.Group
                        value={d.pay_method}
                        onChange={(v) => form.setData('pay_method', v)}
                        error={err.pay_method}
                    >
                        <Group mb="sm">
                            {Object.entries(options.pay_methods).map(
                                ([k, label]) => (
                                    <Radio key={k} value={k} label={label} />
                                ),
                            )}
                        </Group>
                    </Radio.Group>
                    {d.pay_method === 'transfer' && (
                        <SimpleGrid cols={{ base: 1, sm: 3 }}>
                            <TextField
                                form={form}
                                name="bank_name"
                                label="Bank"
                                required
                            />
                            <TextField
                                form={form}
                                name="account_name"
                                label="Atas nama"
                                required
                            />
                            <TextField
                                form={form}
                                name="account_no"
                                label="Nomor rekening"
                                required
                                inputMode="numeric"
                            />
                        </SimpleGrid>
                    )}
                    <TextareaField
                        form={form}
                        name="notes"
                        label="Keterangan / catatan"
                        mt="md"
                    />
                </Section>

                <Section
                    title="Persetujuan atasan"
                    description="Atasan pertama menyetujui lebih dulu, lalu atasan kedua bila dipilih."
                >
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <SelectField
                            form={form}
                            name="approver1_id"
                            label="Disetujui oleh (atasan)"
                            options={options.approvers}
                            clearable
                            placeholder="Pilih atasan"
                            description="Wajib sebelum diajukan."
                        />
                        <SelectField
                            form={form}
                            name="approver2_id"
                            label="Disetujui oleh (atasan kedua)"
                            options={options.approvers}
                            clearable
                            placeholder="Tanpa atasan kedua"
                        />
                    </SimpleGrid>
                    {Object.keys(options.approvers).length === 0 && (
                        <Alert color="orange" mt="xs">
                            Belum ada akun yang berhak menyetujui perjalanan
                            dinas. Minta Admin Sistem memberi izin &quot;Menjadi
                            atasan penyetuju perjalanan dinas&quot; pada peran
                            atasan.
                        </Alert>
                    )}
                </Section>

                <Section title="Ringkasan uang muka">
                    <SimpleGrid cols={{ base: 1, sm: 4 }}>
                        <div>
                            <Text size="xs" c="dimmed">
                                Transportasi dan biaya harian
                            </Text>
                            <Money value={daysTotal} />
                        </div>
                        <div>
                            <Text size="xs" c="dimmed">
                                Hotel
                            </Text>
                            <Money value={hotelTotal} />
                        </div>
                        <div>
                            <Text size="xs" c="dimmed">
                                Uang makan
                            </Text>
                            <Money value={mealTotal} />
                        </div>
                        <div>
                            <Text size="xs" c="dimmed">
                                Total uang muka
                            </Text>
                            <Text fw={700} size="lg">
                                <Money value={total} />
                            </Text>
                        </div>
                    </SimpleGrid>
                    <Text size="xs" c="dimmed" mt="xs">
                        Total dihitung ulang oleh sistem saat disimpan.
                    </Text>
                </Section>

                <Group justify="flex-end" gap="xs" mb="xl">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button
                        variant="default"
                        loading={form.processing}
                        onClick={() => send('draft')}
                    >
                        Simpan draf
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Ajukan ke atasan
                    </Button>
                </Group>
            </form>
        </>
    );
}
