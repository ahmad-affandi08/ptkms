import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid, Stack, Text } from '@mantine/core';
import {
    DateField,
    LinesField,
    Money,
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextareaField,
    TextField,
} from '@/admin/components';

type Line = { supplier_bill_id: string; amount: number | '' };
type Option = { value: string; label: string };
type BillOption = Option & { outstanding: number; currency: string };

export default function SupplierPaymentForm({
    payment,
    suppliers,
    bills,
    methods,
    accounts,
    rates,
    urls,
}: {
    payment: {
        supplier_id: string;
        paid_on: string;
        exchange_rate: number | '';
        method: string;
        account_id: string;
        reference: string;
        notes: string;
        allocations: Line[];
    };
    suppliers: Option[];
    bills: Record<string, BillOption[]>;
    methods: Record<string, string>;
    accounts: Option[];
    rates: Record<string, number>;
    urls: { index: string; save: string };
}) {
    const form = useForm(payment);
    const options = bills[form.data.supplier_id] ?? [];
    const total = form.data.allocations.reduce(
        (sum, l) => sum + (Number(l.amount) || 0),
        0,
    );
    // Mata uang pembayaran = mata uang tagihan yang dipilih (semua harus sama).
    const picked = form.data.allocations
        .map((a) => options.find((o) => o.value === a.supplier_bill_id))
        .find(Boolean);
    const currency = picked?.currency ?? 'IDR';

    return (
        <>
            <Head title="Ajukan pembayaran" />
            <PageHeader
                title="Ajukan pembayaran"
                breadcrumbs={[
                    { label: 'Utang Usaha' },
                    { label: 'Pembayaran Pemasok', url: urls.index },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.save);
                }}
            >
                <Section title="Pembayaran">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="supplier_id"
                            label="Pemasok"
                            options={suppliers}
                            required
                            allowDeselect={false}
                            onValueChange={() =>
                                form.setData('allocations', [
                                    { supplier_bill_id: '', amount: '' },
                                ])
                            }
                        />
                        <DateField
                            form={form}
                            name="paid_on"
                            label="Tanggal bayar"
                            required
                        />
                        {currency !== 'IDR' && (
                            <NumberField
                                form={form}
                                name="exchange_rate"
                                label={`Kurs bayar (Rp per 1 ${currency})`}
                                min={0}
                                decimalScale={6}
                                description={
                                    rates[currency]
                                        ? `Kosongkan untuk kurs tanggal bayar (terbaru Rp ${rates[currency].toLocaleString('id-ID')}). Selisih dengan kurs tagihan menjadi laba/rugi selisih kurs.`
                                        : 'Kurs belum diisi di Mata Uang & Kurs; isi di sini.'
                                }
                            />
                        )}
                        <SelectField
                            form={form}
                            name="method"
                            label="Cara bayar"
                            options={methods}
                            required
                            allowDeselect={false}
                        />
                        <SelectField
                            form={form}
                            name="account_id"
                            label="Dibayar dari akun kas/bank"
                            options={accounts}
                            placeholder="Otomatis menurut cara bayar"
                            clearable
                        />
                        <TextField
                            form={form}
                            name="reference"
                            label="Referensi (no. transfer / giro)"
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
                <Section
                    title="Tagihan yang dibayar"
                    description={
                        form.data.supplier_id
                            ? undefined
                            : 'Pilih pemasok lebih dulu.'
                    }
                    flush
                >
                    <LinesField<Line>
                        form={form}
                        name="allocations"
                        min={1}
                        sortable={false}
                        addLabel="Tambah tagihan"
                        newLine={() => ({ supplier_bill_id: '', amount: '' })}
                        columns={[
                            {
                                key: 'bill',
                                label: 'Tagihan',
                                render: (c) => (
                                    <SelectField
                                        form={form}
                                        name={c.path('supplier_bill_id')}
                                        // Tagihan yang sudah dipilih di baris lain tidak muncul lagi.
                                        options={options.filter(
                                            (o) =>
                                                o.value ===
                                                    c.row.supplier_bill_id ||
                                                !form.data.allocations.some(
                                                    (a) =>
                                                        a.supplier_bill_id ===
                                                        o.value,
                                                ),
                                        )}
                                        aria-label="Tagihan"
                                        placeholder="Pilih tagihan"
                                        onValueChange={(v) =>
                                            c.patch({
                                                supplier_bill_id: v ?? '',
                                                amount:
                                                    options.find(
                                                        (o) => o.value === v,
                                                    )?.outstanding ?? '',
                                            })
                                        }
                                    />
                                ),
                            },
                            {
                                key: 'amount',
                                label: 'Jumlah',
                                width: 180,
                                render: (c) => (
                                    <MoneyField
                                        form={form}
                                        name={c.path('amount')}
                                        aria-label="Jumlah"
                                        min={0.01}
                                    />
                                ),
                            },
                        ]}
                        footer={() => (
                            <Stack align="flex-end" p="xs" gap={2}>
                                <Text fw={700}>
                                    Total{' '}
                                    <Money value={total} currency={currency} />
                                </Text>
                            </Stack>
                        )}
                    />
                </Section>
                <Section>
                    <TextareaField
                        form={form}
                        name="notes"
                        label="Catatan"
                        minRows={2}
                    />
                </Section>
                <Alert variant="light" color="blue" mb="md">
                    Pembayaran menunggu persetujuan orang lain yang berwenang
                    (pemisahan tugas); pembuat tidak dapat menyetujuinya
                    sendiri.
                </Alert>
                {form.errors.allocations && (
                    <Alert color="red" mb="md">
                        {form.errors.allocations}
                    </Alert>
                )}
                <Group justify="flex-end">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Ajukan
                    </Button>
                </Group>
            </form>
        </>
    );
}
