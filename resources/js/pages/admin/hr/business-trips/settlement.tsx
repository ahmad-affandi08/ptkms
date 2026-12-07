import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid, Stack, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    FileField,
    Money,
    MoneyField,
    PageHeader,
    Section,
    TextareaField,
    TextField,
} from '@/admin/components';

type Day = {
    date: string;
    city: string;
    customer: string | null;
    planned_total: number;
    act_other_label: string | null;
} & Record<string, string | number | null>;

type Values = {
    days: Day[];
    actual_hotel: number | '';
    actual_meal: number | '';
    settlement_note: string;
};

type Receipt = {
    id: number;
    name: string;
    size: number;
    url: string;
    destroy_url: string | null;
};

const num = (v: unknown) =>
    typeof v === 'number' && Number.isFinite(v) ? v : 0;

export default function Settlement({
    trip,
    values,
    planned,
    costs,
    receipts,
    max_receipts,
    urls,
}: {
    trip: {
        id: number;
        number: string | null;
        employee: string;
        total_advance: number;
        review_note: string | null;
    };
    values: Values;
    planned: { hotel: number; meal: number };
    costs: Record<string, string>;
    receipts: Receipt[];
    max_receipts: number;
    urls: { index: string; show: string; save: string; receipts: string };
}) {
    const form = useForm<Values>(values);
    const upload = useForm<{ files: File[] }>({ files: [] });
    const actualKeys = Object.keys(costs).map((c) => `act_${c.slice(5)}`);
    const d = form.data;
    const daysTotal = d.days.reduce(
        (sum, day) => sum + actualKeys.reduce((s, k) => s + num(day[k]), 0),
        0,
    );
    const total = daysTotal + num(d.actual_hotel) + num(d.actual_meal);
    const balance = trip.total_advance - total;
    const full = receipts.length >= max_receipts;

    const send = (action: 'draft' | 'submit') => {
        form.transform((data) => ({ ...data, action }));
        form.put(urls.save, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Pertanggungjawaban Perjalanan Dinas" />
            <PageHeader
                title="Pertanggungjawaban perjalanan dinas"
                description={`${trip.employee} · ${trip.number ?? ''}`}
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Perjalanan Dinas', url: urls.index },
                    { label: 'Pertanggungjawaban' },
                ]}
            />
            {trip.review_note && (
                <Alert
                    color="orange"
                    mb="md"
                    title="Dikembalikan oleh Keuangan"
                >
                    {trip.review_note}
                </Alert>
            )}
            <Alert color="blue" mb="md">
                Isi biaya yang benar-benar dikeluarkan. Isian awal diambil dari
                rencana; ubah sesuai kenyataan. Lampirkan struk, tiket, atau
                nota sebelum mengirim.
            </Alert>

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    send('submit');
                }}
            >
                <Section title="Biaya sebenarnya per hari">
                    <Stack gap="md">
                        {d.days.map((day, i) => (
                            <div
                                key={day.date}
                                className="rounded-md border border-(--mantine-color-gray-3) p-3"
                            >
                                <Group justify="space-between" mb="xs">
                                    <Text fw={600} size="sm">
                                        <DateText value={day.date} long /> ·{' '}
                                        {day.city}
                                        {day.customer
                                            ? ` · ${day.customer}`
                                            : ''}
                                    </Text>
                                    <Text size="xs" c="dimmed">
                                        Rencana{' '}
                                        <Money value={day.planned_total} />
                                    </Text>
                                </Group>
                                <SimpleGrid cols={{ base: 2, sm: 3, lg: 6 }}>
                                    {Object.entries(costs).map(([c, label]) => (
                                        <MoneyField
                                            key={c}
                                            form={form}
                                            name={`days.${i}.act_${c.slice(5)}`}
                                            label={label}
                                            decimalScale={0}
                                            placeholder="0"
                                        />
                                    ))}
                                </SimpleGrid>
                                {num(day.act_other) > 0 && (
                                    <TextField
                                        form={form}
                                        name={`days.${i}.act_other_label`}
                                        label="Jenis biaya lain-lain"
                                        required
                                        placeholder="mis. materai"
                                        mt="xs"
                                    />
                                )}
                            </div>
                        ))}
                    </Stack>
                </Section>

                <Section title="Hotel dan uang makan">
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <MoneyField
                            form={form}
                            name="actual_hotel"
                            label="Biaya hotel sebenarnya"
                            decimalScale={0}
                            required
                            description={`Rencana: Rp ${planned.hotel.toLocaleString('id-ID')}`}
                        />
                        <MoneyField
                            form={form}
                            name="actual_meal"
                            label="Uang makan sebenarnya"
                            decimalScale={0}
                            required
                            description={`Rencana: Rp ${planned.meal.toLocaleString('id-ID')}`}
                        />
                    </SimpleGrid>
                    <TextareaField
                        form={form}
                        name="settlement_note"
                        label="Catatan"
                        mt="md"
                    />
                </Section>

                <Section title="Selisih dengan uang muka">
                    <SimpleGrid cols={{ base: 1, sm: 3 }}>
                        <div>
                            <Text size="xs" c="dimmed">
                                Uang muka diterima
                            </Text>
                            <Money value={trip.total_advance} />
                        </div>
                        <div>
                            <Text size="xs" c="dimmed">
                                Biaya sebenarnya
                            </Text>
                            <Money value={total} />
                        </div>
                        <div>
                            <Text size="xs" c="dimmed">
                                {balance >= 0
                                    ? 'Sisa uang muka (disetor kembali)'
                                    : 'Kurang bayar (dibayar perusahaan)'}
                            </Text>
                            <Text
                                fw={700}
                                size="lg"
                                c={balance >= 0 ? undefined : 'red'}
                            >
                                <Money value={Math.abs(balance)} />
                            </Text>
                        </div>
                    </SimpleGrid>
                    <Text size="xs" c="dimmed" mt="xs">
                        Selisih dihitung ulang oleh sistem saat disimpan.
                    </Text>
                </Section>

                <Group justify="flex-end" gap="xs" mb="md">
                    <Button component={Link} href={urls.show} variant="default">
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
                        Kirim ke Keuangan
                    </Button>
                </Group>
            </form>

            <Section
                title="Bukti (struk, tiket, nota)"
                description={`JPG, PNG, atau PDF, paling besar 5 MB per berkas, paling banyak ${max_receipts}. Unggah dulu, lalu kirim.`}
            >
                <Stack gap="xs">
                    {receipts.length === 0 && (
                        <Text size="sm" c="dimmed">
                            Belum ada bukti.
                        </Text>
                    )}
                    {receipts.map((r) => (
                        <Group key={r.id} justify="space-between">
                            <a
                                href={r.url}
                                target="_blank"
                                rel="noreferrer"
                                className="underline"
                            >
                                {r.name}
                            </a>
                            {r.destroy_url && (
                                <ActionButton
                                    label="Hapus bukti"
                                    url={r.destroy_url}
                                    method="delete"
                                    iconOnly
                                    icon="trash"
                                    confirm="Hapus bukti ini?"
                                />
                            )}
                        </Group>
                    ))}
                    {!full && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                upload.post(urls.receipts, {
                                    preserveScroll: true,
                                    forceFormData: true,
                                    onSuccess: () => upload.reset('files'),
                                });
                            }}
                        >
                            <FileField
                                form={upload}
                                name="files"
                                label="Tambah bukti"
                                multiple
                                accept="image/jpeg,image/png,application/pdf"
                            />
                            <Button
                                type="submit"
                                variant="default"
                                mt="xs"
                                loading={upload.processing}
                                disabled={upload.data.files.length === 0}
                            >
                                Unggah
                            </Button>
                        </form>
                    )}
                </Stack>
            </Section>
        </>
    );
}
