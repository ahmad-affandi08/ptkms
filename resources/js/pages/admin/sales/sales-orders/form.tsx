import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    CurrencyFields,
    DateField,
    PageHeader,
    Section,
    SelectField,
    TextareaField,
    TextField,
} from '@/admin/components';
import { QuoteLines, Summary } from '../quote-lines';
import type { ItemOption, Line, Rules } from '../quote-lines';
import type { Option } from '../shared';

type Props = {
    defaults: {
        order_date: string;
        ppn_rate: number;
        currency: string;
        exchange_rate: number | '';
    };
    currencies: Record<string, string>;
    rates: Record<string, number>;
    options: { customers: Option[]; items: ItemOption[] };
    rules: Rules;
    urls: { submit: string; index: string };
};

export default function SalesOrderForm({
    defaults,
    options,
    rules,
    currencies,
    rates,
    urls,
}: Props) {
    const form = useForm({
        customer_id: '',
        order_date: defaults.order_date,
        customer_po_no: '',
        customer_po_date: '',
        delivery_address: '',
        currency: defaults.currency,
        exchange_rate: defaults.exchange_rate as number | '',
        lines: [
            {
                item_id: '',
                description: '',
                qty: 1,
                unit: 'unit',
                unit_price: '',
                discount_pct: 0,
                tax_rate: defaults.ppn_rate,
            },
        ] as Line[],
        notes: '',
    });
    // Kurs efektif: isian pengguna, selain itu kurs terbaru; harga barang (rupiah) dikonversi ke mata uang pesanan.
    const rate =
        form.data.currency === 'IDR'
            ? 1
            : Number(form.data.exchange_rate) || rates[form.data.currency] || 0;
    const itemPrice = (idr: number) =>
        rate > 0 ? Math.round((idr / rate) * 100) / 100 : idr;

    return (
        <>
            <Head title="Buat pesanan" />
            <PageHeader
                title="Buat pesanan"
                description="Pesanan langsung dari pelanggan tanpa penawaran (telepon atau PO). Diskon di atas batas sales hanya bisa lewat penawaran."
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Pesanan Penjualan', url: urls.index },
                    { label: 'Buat pesanan' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.submit);
                }}
            >
                <Section title="Pesanan">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="customer_id"
                            label="Pelanggan"
                            options={options.customers}
                            required
                        />
                        <DateField
                            form={form}
                            name="order_date"
                            label="Tanggal pesanan"
                            required
                        />
                        <TextField
                            form={form}
                            name="customer_po_no"
                            label="Nomor PO pelanggan"
                            maxLength={255}
                        />
                        <DateField
                            form={form}
                            name="customer_po_date"
                            label="Tanggal PO"
                        />
                        <CurrencyFields
                            form={form}
                            currencies={currencies}
                            rates={rates}
                        />
                    </SimpleGrid>
                </Section>
                <QuoteLines
                    form={form}
                    items={options.items}
                    ppnRate={defaults.ppn_rate}
                    itemPrice={itemPrice}
                />
                <Summary
                    lines={form.data.lines}
                    items={options.items}
                    rules={rules}
                    currency={form.data.currency}
                    rate={rate || 1}
                    direct
                />
                <Section title="Pengiriman & catatan">
                    <SimpleGrid cols={1}>
                        <TextareaField
                            form={form}
                            name="delivery_address"
                            label="Alamat kirim"
                            description="Kosongkan untuk memakai alamat pelanggan."
                            minRows={2}
                        />
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan"
                            minRows={2}
                        />
                    </SimpleGrid>
                </Section>
                <Group justify="flex-end">
                    <Button
                        variant="default"
                        component={Link}
                        href={urls.index}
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
