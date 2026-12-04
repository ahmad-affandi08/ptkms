import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    NumberField,
    PageHeader,
    Section,
    SwitchField,
    TextareaField,
    TextField,
} from '@/admin/components';

type Supplier = {
    name: string;
    npwp: string;
    payment_terms_days: number | '';
    contact_person: string;
    phone: string;
    email: string;
    city: string;
    address: string;
    bank_name: string;
    bank_account: string;
    bank_holder: string;
    is_active: boolean;
    notes: string;
};

export default function SupplierForm({
    supplier,
    urls,
}: {
    supplier: Supplier;
    urls: { index: string; save: string };
}) {
    const form = useForm(supplier);
    const editing = supplier.name !== '';

    return (
        <>
            <Head title={editing ? 'Ubah pemasok' : 'Tambah pemasok'} />
            <PageHeader
                title={editing ? 'Ubah pemasok' : 'Tambah pemasok'}
                breadcrumbs={[
                    { label: 'Pembelian' },
                    { label: 'Pemasok', url: urls.index },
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
                <Section title="Data pemasok">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField
                            form={form}
                            name="name"
                            label="Nama pemasok"
                            required
                            maxLength={200}
                            className="md:col-span-2"
                        />
                        <TextField
                            form={form}
                            name="npwp"
                            label="NPWP"
                            maxLength={40}
                        />
                        <NumberField
                            form={form}
                            name="payment_terms_days"
                            label="Termin pembayaran (hari)"
                            required
                            min={0}
                            max={365}
                            decimalScale={0}
                        />
                        <TextField
                            form={form}
                            name="contact_person"
                            label="Kontak"
                        />
                        <TextField
                            form={form}
                            name="phone"
                            label="Telepon"
                            type="tel"
                        />
                        <TextField
                            form={form}
                            name="email"
                            label="Email"
                            type="email"
                        />
                        <TextField form={form} name="city" label="Kota" />
                        <TextareaField
                            form={form}
                            name="address"
                            label="Alamat"
                            minRows={2}
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
                <Section
                    title="Rekening bank"
                    description="Tampil hanya bagi pengelola pemasok; nomor rekening disimpan terenkripsi."
                >
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField form={form} name="bank_name" label="Bank" />
                        <TextField
                            form={form}
                            name="bank_account"
                            label="No. rekening"
                            autoComplete="off"
                        />
                        <TextField
                            form={form}
                            name="bank_holder"
                            label="Atas nama"
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
                <Section>
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SwitchField
                            form={form}
                            name="is_active"
                            label="Aktif"
                        />
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan"
                            minRows={2}
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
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
