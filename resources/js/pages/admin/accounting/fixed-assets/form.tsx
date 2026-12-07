import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid } from '@mantine/core';
import {
    DateField,
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextareaField,
    TextField,
} from '@/admin/components';
import type { SelectOption } from '@/admin/lib/types';

type Asset = {
    name: string;
    category: string;
    serial_number: string;
    location: string;
    notes: string;
    acquired_on: string;
    depreciation_start: string;
    cost: number | '';
    residual_value: number | '';
    useful_life_months: number | '';
    accumulated_opening: number | '';
    asset_account_id: string;
    accumulated_account_id: string;
    expense_account_id: string;
    acquisition_account_id: string;
};

export default function FixedAssetForm({
    asset,
    code,
    locked,
    options,
    urls,
}: {
    asset: Asset;
    code: string | null;
    locked: boolean;
    options: {
        categories: Record<string, string>;
        life: Record<string, number>;
        assets: SelectOption[];
        expenses: SelectOption[];
        payments: SelectOption[];
    };
    urls: { index: string; save: string };
}) {
    const form = useForm(asset);
    const editing = code !== null;
    const title = editing ? 'Ubah aset' : 'Tambah aset';

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Aset Tetap', url: urls.index },
                ]}
            />
            {locked && (
                <Alert color="orange" mb="md">
                    Aset ini sudah disusutkan, jadi tanggal, harga, umur, dan
                    akunnya dikunci. Batalkan penyusutannya dulu bila perlu
                    mengubahnya.
                </Alert>
            )}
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
                <Section title="Data aset">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField
                            form={form}
                            name="name"
                            label="Nama aset"
                            required
                            maxLength={255}
                            className="md:col-span-2"
                        />
                        <SelectField
                            form={form}
                            name="category"
                            label="Kategori"
                            options={options.categories}
                            required
                            allowDeselect={false}
                        />
                        <TextField
                            form={form}
                            name="serial_number"
                            label="Nomor seri / plat"
                        />
                        <TextField form={form} name="location" label="Lokasi" />
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan"
                            minRows={2}
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
                <Section
                    title="Nilai dan penyusutan"
                    description="Garis lurus: (harga perolehan − nilai sisa) ÷ umur ekonomis per bulan. Umur ekonomis bawaan hanya saran; sesuaikan dengan kebijakan perusahaan dan konsultan pajak."
                >
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <DateField
                            form={form}
                            name="acquired_on"
                            label="Tanggal perolehan"
                            required
                            disabled={locked}
                        />
                        <DateField
                            form={form}
                            name="depreciation_start"
                            label="Mulai disusutkan"
                            required
                            disabled={locked}
                            description="Dibulatkan ke awal bulan; bulan ini ikut disusutkan penuh."
                        />
                        <MoneyField
                            form={form}
                            name="cost"
                            label="Harga perolehan"
                            required
                            disabled={locked}
                        />
                        <MoneyField
                            form={form}
                            name="residual_value"
                            label="Nilai sisa"
                            required
                            disabled={locked}
                        />
                        <NumberField
                            form={form}
                            name="useful_life_months"
                            label="Umur ekonomis (bulan)"
                            min={1}
                            decimalScale={0}
                            required
                            disabled={locked}
                            description={`Saran untuk kategori ini: ${options.life[form.data.category] ?? '-'} bulan.`}
                        />
                        <MoneyField
                            form={form}
                            name="accumulated_opening"
                            label="Akumulasi penyusutan awal"
                            required
                            disabled={locked}
                            description="Untuk aset yang sudah disusutkan sebelum dicatat di sistem."
                        />
                    </SimpleGrid>
                </Section>
                {!editing && (
                    <Section
                        title="Pencatatan perolehan"
                        description="Pilih akun pembayaran agar perolehan aset langsung dijurnalkan (Dr akun aset, Cr akun ini). Kosongkan bila sudah dicatat lewat tagihan pemasok, voucher, atau saldo awal."
                    >
                        <SelectField
                            form={form}
                            name="acquisition_account_id"
                            label="Dibayar dari / dicatat ke akun"
                            options={options.payments}
                            clearable
                            searchable
                            description="Kas atau bank untuk pembelian tunai, atau akun utang untuk pembelian kredit."
                        />
                    </Section>
                )}
                <Section
                    title="Akun (opsional)"
                    description="Kosongkan untuk memakai akun bawaan di Aturan Akuntansi."
                >
                    <SimpleGrid cols={{ base: 1, md: 3 }}>
                        <SelectField
                            form={form}
                            name="asset_account_id"
                            label="Akun aset"
                            options={options.assets}
                            clearable
                            searchable
                            disabled={locked}
                        />
                        <SelectField
                            form={form}
                            name="accumulated_account_id"
                            label="Akun akumulasi penyusutan"
                            options={options.assets}
                            clearable
                            searchable
                            disabled={locked}
                        />
                        <SelectField
                            form={form}
                            name="expense_account_id"
                            label="Akun beban penyusutan"
                            options={options.expenses}
                            clearable
                            searchable
                            disabled={locked}
                        />
                    </SimpleGrid>
                </Section>
                <Group justify="flex-end" mb="lg">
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
