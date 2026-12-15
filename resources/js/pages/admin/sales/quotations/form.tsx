import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Group, Paper, SimpleGrid, Text } from '@mantine/core';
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
    useCan,
} from '@/admin/components';
import type { Option } from '../shared';

type Line = {
    item_id: string;
    description: string;
    qty: number | '';
    unit: string;
    unit_price: number | '';
    discount_pct: number | '';
    tax_rate: number | '';
};

type ItemOption = Option & {
    description: string;
    unit: string;
    price: number;
    tax_rate: number;
    cost: number | null;
};

type Props = {
    quotation: {
        customer_id: number;
        contact_id: number | null;
        subject: string | null;
        opportunity_id: number | null;
        quote_date: string;
        valid_until: string;
        terms: string | null;
        notes: string | null;
        currency: string;
        exchange_rate: number | '';
        lines: (Omit<Line, 'item_id'> & { item_id: number | null })[];
    } | null;
    defaults: {
        subject?: string;
        customer_id: number | '';
        opportunity_id: number | '';
        quote_date: string;
        valid_until: string;
        terms: string;
        ppn_rate: number;
        currency: string;
        exchange_rate: number | '';
    };
    currencies: Record<string, string>;
    rates: Record<string, number>;
    options: {
        customers: Option[];
        contacts: Record<string, Option[]>;
        opportunities: Record<string, Option[]>;
        items: ItemOption[];
    };
    rules: { discount_sales_max: number; discount_manager_max: number };
    urls: { submit: string; index: string; show: string | null };
};

const n = (v: number | '') => Number(v) || 0;

/** Ringkasan angka dan syarat persetujuan, dihitung dari isian supaya sales tahu sebelum mengajukan. */
function Summary({
    lines,
    items,
    rules,
    currency,
    rate,
}: {
    lines: Line[];
    items: ItemOption[];
    rules: Props['rules'];
    currency: string;
    rate: number;
}) {
    const { can } = useCan();
    const gross = lines.reduce((s, l) => s + n(l.qty) * n(l.unit_price), 0);
    const net = lines.reduce(
        (s, l) =>
            s + n(l.qty) * n(l.unit_price) * (1 - n(l.discount_pct) / 100),
        0,
    );
    const tax = lines.reduce(
        (s, l) =>
            s +
            n(l.qty) *
                n(l.unit_price) *
                (1 - n(l.discount_pct) / 100) *
                (n(l.tax_rate) / 100),
        0,
    );
    const max = Math.max(0, ...lines.map((l) => n(l.discount_pct)));
    const cost = lines.reduce(
        (s, l) =>
            s +
            n(l.qty) * (items.find((i) => i.value === l.item_id)?.cost ?? 0),
        0,
    );
    const level =
        max > rules.discount_manager_max
            ? 'Direktur'
            : max > rules.discount_sales_max
              ? 'manajer'
              : null;

    return (
        <Paper withBorder p="sm" mb="md" radius="md">
            <Text size="sm">
                Subtotal <Money value={gross} currency={currency} /> · diskon{' '}
                <Money value={gross - net} currency={currency} /> · PPN{' '}
                <Money value={tax} currency={currency} />
            </Text>
            <Text fw={600} mt={2}>
                Total <Money value={net + tax} currency={currency} />
            </Text>
            {can('harga-beli.lihat') && cost > 0 && net > 0 && (
                <Text size="sm" c="dimmed" mt={2}>
                    Margin{' '}
                    {(((net * rate - cost) / (net * rate)) * 100).toFixed(1)}%
                    (harga pokok <Money value={cost} />)
                </Text>
            )}
            {level && (
                <Alert color="orange" mt="xs" p="xs" variant="light">
                    Diskon {max}% melewati batas sales{' '}
                    {rules.discount_sales_max}%: perlu persetujuan {level}.
                </Alert>
            )}
        </Paper>
    );
}

export default function QuotationForm({
    quotation,
    defaults,
    options,
    rules,
    currencies,
    rates,
    urls,
}: Props) {
    const form = useForm({
        customer_id: String(quotation?.customer_id ?? defaults.customer_id),
        contact_id: quotation?.contact_id ? String(quotation.contact_id) : '',
        subject: quotation?.subject ?? defaults.subject ?? '',
        opportunity_id: String(
            quotation?.opportunity_id ?? defaults.opportunity_id ?? '',
        ),
        quote_date: quotation?.quote_date ?? defaults.quote_date,
        valid_until: quotation?.valid_until ?? defaults.valid_until,
        currency: quotation?.currency ?? defaults.currency,
        exchange_rate: (quotation?.exchange_rate ?? defaults.exchange_rate) as
            | number
            | '',
        lines: (quotation?.lines.length
            ? quotation.lines.map((l) => ({
                  ...l,
                  item_id: l.item_id ? String(l.item_id) : '',
              }))
            : [
                  {
                      item_id: '',
                      description: '',
                      qty: 1,
                      unit: 'unit',
                      unit_price: '',
                      discount_pct: 0,
                      tax_rate: defaults.ppn_rate,
                  },
              ]) as Line[],
        terms: quotation?.terms ?? defaults.terms,
        notes: quotation?.notes ?? '',
    });
    const customer = String(form.data.customer_id);
    // Kurs efektif: isian pengguna, selain itu kurs terbaru; harga barang (rupiah) dikonversi ke mata uang penawaran.
    const rate =
        form.data.currency === 'IDR'
            ? 1
            : Number(form.data.exchange_rate) || rates[form.data.currency] || 0;
    const itemPrice = (idr: number) =>
        rate > 0 ? Math.round((idr / rate) * 100) / 100 : idr;
    const title = quotation ? 'Ubah penawaran' : 'Buat penawaran';
    const cancelUrl = urls.show ?? urls.index;

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Penawaran', url: urls.index },
                    { label: title },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (quotation) {
                        form.put(urls.submit);
                    } else {
                        form.post(urls.submit);
                    }
                }}
            >
                <Section title="Penawaran">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="customer_id"
                            label="Pelanggan"
                            options={options.customers}
                            required
                            onValueChange={() => {
                                form.setData((d) => ({
                                    ...d,
                                    contact_id: '',
                                    opportunity_id: '',
                                }));
                            }}
                        />
                        <SelectField
                            form={form}
                            name="contact_id"
                            label="Kontak (Up.)"
                            options={options.contacts[customer] ?? []}
                            clearable
                        />
                        <div className="md:col-span-2">
                            <TextField
                                form={form}
                                name="subject"
                                label="Perihal"
                                maxLength={200}
                                placeholder="Penawaran pengadaan USG 4D"
                            />
                        </div>
                        <SelectField
                            form={form}
                            name="opportunity_id"
                            label="Prospek terkait"
                            options={options.opportunities[customer] ?? []}
                            clearable
                        />
                        <div />
                        <DateField
                            form={form}
                            name="quote_date"
                            label="Tanggal"
                            required
                        />
                        <DateField
                            form={form}
                            name="valid_until"
                            label="Berlaku sampai"
                            required
                        />
                        <CurrencyFields
                            form={form}
                            currencies={currencies}
                            rates={rates}
                        />
                    </SimpleGrid>
                </Section>
                <Section title="Barang & jasa">
                    <LinesField<Line>
                        form={form}
                        name="lines"
                        min={1}
                        addLabel="Tambah baris"
                        newLine={() => ({
                            item_id: '',
                            description: '',
                            qty: 1,
                            unit: 'unit',
                            unit_price: '',
                            discount_pct: 0,
                            tax_rate: defaults.ppn_rate,
                        })}
                        columns={[
                            {
                                key: 'item',
                                label: 'Barang (opsional)',
                                width: 200,
                                render: (c) => (
                                    <SelectField
                                        form={form}
                                        name={c.path('item_id')}
                                        options={options.items}
                                        aria-label="Barang"
                                        clearable
                                        onValueChange={(v) => {
                                            const item = options.items.find(
                                                (i) => i.value === v,
                                            );
                                            c.patch(
                                                item
                                                    ? {
                                                          item_id: v,
                                                          description:
                                                              item.description,
                                                          unit: item.unit,
                                                          unit_price: itemPrice(
                                                              item.price,
                                                          ),
                                                          tax_rate:
                                                              item.tax_rate,
                                                      }
                                                    : { item_id: '' },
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
                                width: 90,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('qty')}
                                        aria-label="Jumlah"
                                        min={0.01}
                                        decimalScale={2}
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
                                key: 'unit_price',
                                label: 'Harga satuan',
                                width: 150,
                                render: (c) => (
                                    <MoneyField
                                        form={form}
                                        name={c.path('unit_price')}
                                        aria-label="Harga satuan"
                                    />
                                ),
                            },
                            {
                                key: 'discount_pct',
                                label: 'Diskon (%)',
                                width: 90,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('discount_pct')}
                                        aria-label="Diskon"
                                        min={0}
                                        max={100}
                                        decimalScale={2}
                                    />
                                ),
                            },
                            {
                                key: 'tax_rate',
                                label: 'PPN (%)',
                                width: 90,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('tax_rate')}
                                        aria-label="PPN"
                                        min={0}
                                        max={100}
                                        decimalScale={2}
                                    />
                                ),
                            },
                            {
                                key: 'sub',
                                label: 'Jumlah',
                                align: 'right',
                                width: 130,
                                render: (c) => (
                                    <Money
                                        value={
                                            n(c.row.qty) *
                                            n(c.row.unit_price) *
                                            (1 - n(c.row.discount_pct) / 100)
                                        }
                                    />
                                ),
                            },
                        ]}
                    />
                </Section>
                <Summary
                    lines={form.data.lines}
                    items={options.items}
                    rules={rules}
                    currency={form.data.currency}
                    rate={rate || 1}
                />
                <Section title="Syarat & catatan">
                    <SimpleGrid cols={1}>
                        <TextareaField
                            form={form}
                            name="terms"
                            label="Syarat & ketentuan"
                            minRows={5}
                        />
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan internal"
                            minRows={2}
                            description="Tidak tampil di PDF."
                        />
                    </SimpleGrid>
                </Section>
                <Group justify="flex-end">
                    <Button variant="default" component={Link} href={cancelUrl}>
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
