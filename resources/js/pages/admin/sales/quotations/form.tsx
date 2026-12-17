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
    rules: Rules;
    urls: { submit: string; index: string; show: string | null };
};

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
