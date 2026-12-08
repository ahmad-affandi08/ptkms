import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid, Stack, Text } from '@mantine/core';
import {
    CurrencyFields,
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
import { formatRupiah } from '@/admin/lib/format';
import { totalsOf } from '../shared';

type Line = {
    item_id: string;
    description: string;
    qty: number | '';
    unit: string;
    unit_price: number | '';
    discount_pct: number | '';
    tax_rate: number | '';
};
type Option = { value: string; label: string };
type ItemOption = Option & {
    description: string;
    unit: string;
    cost: number;
    tax_rate: number;
};

export default function PurchaseOrderForm({
    order,
    suppliers,
    warehouses,
    items,
    ppn_rate,
    approval_threshold,
    currencies,
    rates,
    urls,
}: {
    order: {
        id: number | null;
        number: string | null;
        supplier_id: string;
        warehouse_id: string;
        subject: string;
        order_date: string;
        expected_date: string;
        terms: string;
        notes: string;
        currency: string;
        exchange_rate: number | '';
        lines: Line[];
    };
    currencies: Record<string, string>;
    rates: Record<string, number>;
    suppliers: Option[];
    warehouses: Option[];
    items: ItemOption[];
    ppn_rate: number;
    approval_threshold: number;
    urls: { index: string; save: string };
}) {
    const form = useForm({
        supplier_id: order.supplier_id,
        warehouse_id: order.warehouse_id,
        subject: order.subject,
        order_date: order.order_date,
        expected_date: order.expected_date,
        terms: order.terms,
        notes: order.notes,
        currency: order.currency,
        exchange_rate: order.exchange_rate,
        lines: order.lines,
    });
    // Kurs efektif: isian, selain itu kurs terbaru. Harga pokok barang (rupiah) dikonversi ke mata uang pesanan.
    const currency = form.data.currency;
    const rate =
        currency === 'IDR'
            ? 1
            : Number(form.data.exchange_rate) || rates[currency] || 0;
    const costIn = (idr: number) =>
        rate > 0 ? Math.round((idr / rate) * 100) / 100 : idr;
    const editing = order.id !== null;
    const t = totalsOf(form.data.lines);
    const title = editing
        ? `Ubah pesanan ${order.number}`
        : 'Buat pesanan pembelian';

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Pembelian' },
                    { label: 'Pesanan Pembelian', url: urls.index },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (editing) {
                        form.put(urls.save);
                    } else {
                        form.post(urls.save);
                    }
                }}
            >
                <Section title="Pesanan">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="supplier_id"
                            label="Pemasok"
                            options={suppliers}
                            required
                            allowDeselect={false}
                        />
                        <SelectField
                            form={form}
                            name="warehouse_id"
                            label="Kirim ke gudang"
                            options={warehouses}
                            required
                            allowDeselect={false}
                        />
                        <TextField
                            form={form}
                            name="subject"
                            label="Perihal"
                            maxLength={200}
                            className="md:col-span-2"
                        />
                        <DateField
                            form={form}
                            name="order_date"
                            label="Tanggal pesanan"
                            required
                        />
                        <DateField
                            form={form}
                            name="expected_date"
                            label="Perkiraan tiba"
                            clearable
                        />
                        <CurrencyFields
                            form={form}
                            currencies={currencies}
                            rates={rates}
                        />
                    </SimpleGrid>
                </Section>
                <Section title="Barang dipesan" flush>
                    <LinesField<Line>
                        form={form}
                        min={1}
                        addLabel="Tambah baris"
                        newLine={() => ({
                            item_id: '',
                            description: '',
                            qty: 1,
                            unit: 'unit',
                            unit_price: '',
                            discount_pct: 0,
                            tax_rate: ppn_rate,
                        })}
                        columns={[
                            {
                                key: 'item',
                                label: 'Barang',
                                width: 220,
                                render: (c) => (
                                    <SelectField
                                        form={form}
                                        name={c.path('item_id')}
                                        options={items}
                                        aria-label="Barang"
                                        placeholder="Pilih barang"
                                        onValueChange={(v) => {
                                            const it = items.find(
                                                (i) => i.value === v,
                                            );
                                            c.patch(
                                                it
                                                    ? {
                                                          item_id: it.value,
                                                          description:
                                                              it.description,
                                                          unit: it.unit,
                                                          unit_price: costIn(
                                                              it.cost,
                                                          ),
                                                          tax_rate: it.tax_rate,
                                                      }
                                                    : { item_id: v ?? '' },
                                            );
                                        }}
                                    />
                                ),
                            },
                            {
                                key: 'description',
                                label: 'Deskripsi',
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('description')}
                                        aria-label="Deskripsi"
                                        maxLength={255}
                                    />
                                ),
                            },
                            {
                                key: 'qty',
                                label: 'Jumlah',
                                width: 100,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('qty')}
                                        aria-label="Jumlah"
                                        min={0}
                                    />
                                ),
                            },
                            {
                                key: 'unit',
                                label: 'Satuan',
                                width: 90,
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('unit')}
                                        aria-label="Satuan"
                                        maxLength={16}
                                    />
                                ),
                            },
                            {
                                key: 'price',
                                label: 'Harga beli',
                                width: 150,
                                render: (c) => (
                                    <MoneyField
                                        form={form}
                                        name={c.path('unit_price')}
                                        aria-label="Harga beli"
                                    />
                                ),
                            },
                            {
                                key: 'disc',
                                label: 'Diskon (%)',
                                width: 90,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('discount_pct')}
                                        aria-label="Diskon persen"
                                        min={0}
                                        max={100}
                                    />
                                ),
                            },
                            {
                                key: 'tax',
                                label: 'PPN (%)',
                                width: 90,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('tax_rate')}
                                        aria-label="PPN persen"
                                        min={0}
                                        max={100}
                                    />
                                ),
                            },
                        ]}
                        footer={() => (
                            <Stack gap={2} align="flex-end" p="xs">
                                <Text size="sm">
                                    Jumlah{' '}
                                    <Money value={t.net} currency={currency} />{' '}
                                    · PPN{' '}
                                    <Money value={t.tax} currency={currency} />
                                </Text>
                                <Text fw={700}>
                                    Total{' '}
                                    <Money
                                        value={t.total}
                                        currency={currency}
                                    />
                                </Text>
                                {t.total * (rate || 1) > approval_threshold && (
                                    <Text size="sm" c="orange">
                                        Di atas{' '}
                                        {formatRupiah(approval_threshold)}:
                                        perlu persetujuan.
                                    </Text>
                                )}
                            </Stack>
                        )}
                    />
                </Section>
                <Section title="Syarat dan catatan">
                    <Stack gap="md">
                        <TextareaField
                            form={form}
                            name="terms"
                            label="Syarat pembelian"
                            minRows={4}
                        />
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan internal"
                            description="Tidak tampil di PDF."
                            minRows={2}
                        />
                    </Stack>
                </Section>
                {form.errors.lines && (
                    <Alert color="red" mb="md">
                        {form.errors.lines}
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
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
