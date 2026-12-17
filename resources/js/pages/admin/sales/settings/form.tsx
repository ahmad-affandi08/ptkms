import { Head, useForm } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid, Text } from '@mantine/core';
import {
    NumberField,
    PageHeader,
    Section,
    TextareaField,
    TextField,
} from '@/admin/components';

type Settings = {
    discount_sales_max: number;
    discount_manager_max: number;
    ppn_rate: number;
    quote_valid_days: number;
    expiry_alert_days: number;
    terms: string;
    payment_info: string;
    tax_serial_prefix: string | null;
    tax_serial_start: number | null;
    tax_serial_end: number | null;
};

export default function SalesSettings({
    settings,
    tax_serial,
    urls,
}: {
    settings: Settings;
    tax_serial: {
        prefix: string;
        next: number | null;
        end: number;
        remaining: number;
    } | null;
    urls: { submit: string };
}) {
    const form = useForm({
        discount_sales_max: settings.discount_sales_max as number | '',
        discount_manager_max: settings.discount_manager_max as number | '',
        ppn_rate: settings.ppn_rate as number | '',
        quote_valid_days: settings.quote_valid_days as number | '',
        expiry_alert_days: settings.expiry_alert_days as number | '',
        terms: settings.terms ?? '',
        payment_info: settings.payment_info ?? '',
        tax_serial_prefix: settings.tax_serial_prefix ?? '',
        tax_serial_start: (settings.tax_serial_start ?? '') as number | '',
        tax_serial_end: (settings.tax_serial_end ?? '') as number | '',
    });

    return (
        <>
            <Head title="Aturan Penjualan" />
            <PageHeader
                title="Aturan Penjualan"
                description="Batas diskon, PPN, dan syarat bawaan penawaran."
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(urls.submit, { preserveScroll: true });
                }}
            >
                <Section title="Diskon dan persetujuan">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <NumberField
                            form={form}
                            name="discount_sales_max"
                            label="Diskon tertinggi tanpa persetujuan (%)"
                            min={0}
                            max={100}
                            decimalScale={2}
                            required
                            description="Sales boleh menjanjikan diskon sampai angka ini."
                        />
                        <NumberField
                            form={form}
                            name="discount_manager_max"
                            label="Diskon tertinggi yang bisa disetujui manajer (%)"
                            min={0}
                            max={100}
                            decimalScale={2}
                            required
                            description="Di atasnya, atau harga di bawah harga pokok, butuh Direktur."
                        />
                    </SimpleGrid>
                </Section>
                <Section title="Pajak dan penawaran">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <NumberField
                            form={form}
                            name="ppn_rate"
                            label="PPN bawaan (%)"
                            min={0}
                            max={100}
                            decimalScale={2}
                            required
                            description="Tarif efektif PPN barang/jasa kena pajak umum 11% (12% x DPP nilai lain 11/12). Barang bebas PPN diatur per barang. Periksa ketentuan terbaru atau tanya konsultan pajak."
                        />
                        <NumberField
                            form={form}
                            name="quote_valid_days"
                            label="Masa berlaku penawaran (hari)"
                            min={1}
                            max={365}
                            allowDecimal={false}
                            required
                        />
                        <NumberField
                            form={form}
                            name="expiry_alert_days"
                            label="Peringatan kedaluwarsa barang dan izin edar (hari)"
                            min={7}
                            max={365}
                            allowDecimal={false}
                            required
                        />
                        <div className="md:col-span-2">
                            <TextareaField
                                form={form}
                                name="terms"
                                label="Syarat & ketentuan bawaan di penawaran"
                                minRows={5}
                            />
                        </div>
                        <div className="md:col-span-2">
                            <TextareaField
                                form={form}
                                name="payment_info"
                                label="Informasi pembayaran di faktur"
                                minRows={3}
                                placeholder={
                                    'Bank BCA a.n. PT Kanda Medical Solutions Indonesia\nNo. rekening 000 000 0000'
                                }
                            />
                        </div>
                    </SimpleGrid>
                </Section>
                <Section title="Nomor seri faktur pajak">
                    <SimpleGrid cols={{ base: 1, md: 3 }}>
                        <TextField
                            form={form}
                            name="tax_serial_prefix"
                            label="Awalan"
                            placeholder="010.000-26."
                            description="Kode transaksi, kode cabang, dan tahun dari DJP."
                        />
                        <NumberField
                            form={form}
                            name="tax_serial_start"
                            label="Nomor awal"
                            min={1}
                            max={99999999}
                            allowDecimal={false}
                            thousandSeparator=""
                            description="Mengganti awalan atau nomor awal memulai ulang dari nomor awal."
                        />
                        <NumberField
                            form={form}
                            name="tax_serial_end"
                            label="Nomor akhir"
                            min={1}
                            max={99999999}
                            allowDecimal={false}
                            thousandSeparator=""
                        />
                    </SimpleGrid>
                    <Text size="sm" c="dimmed" mt="sm">
                        {tax_serial
                            ? tax_serial.next
                                ? `Nomor berikutnya: ${tax_serial.prefix}${String(tax_serial.next).padStart(8, '0')} (sisa ${tax_serial.remaining}).`
                                : 'Nomor seri habis.'
                            : 'Kosongkan semua bila nomor faktur pajak diisi manual.'}
                    </Text>
                    {tax_serial && tax_serial.remaining < 10 && (
                        <Alert color="orange" mt="sm">
                            Sisa nomor seri faktur pajak kurang dari 10. Minta
                            rentang baru ke KPP lalu isi di sini.
                        </Alert>
                    )}
                </Section>
                <Group justify="flex-end">
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
