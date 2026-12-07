import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextareaField,
    TextField,
} from '@/admin/components';
import { ClientWebsiteSection } from './website';
import type { ClientWebsite } from './website';

type Customer = {
    name: string;
    type: string;
    status: string;
    address: string | null;
    city: string | null;
    province_code: string | null;
    phone: string | null;
    email: string | null;
    npwp: string | null;
    payment_terms_days: number;
    credit_limit: number | null;
    owner_id: number | null;
    billing_address: string | null;
    notes: string | null;
};

type Props = {
    customer: Customer | null;
    options: {
        types: Record<string, string>;
        statuses: Record<string, string>;
        provinces: Record<string, string>;
        owners: Record<string, string> | null;
    };
    canSeeCredit: boolean;
    defaultOwner: number;
    website: ClientWebsite | null;
    urls: { submit: string; index: string; website: string | null };
};

export default function CustomerForm({
    customer,
    options,
    canSeeCredit,
    defaultOwner,
    website,
    urls,
}: Props) {
    const form = useForm({
        name: customer?.name ?? '',
        type: customer?.type ?? 'hospital',
        status: customer?.status ?? 'prospect',
        address: customer?.address ?? '',
        city: customer?.city ?? '',
        province_code: customer?.province_code ?? '',
        phone: customer?.phone ?? '',
        email: customer?.email ?? '',
        npwp: customer?.npwp ?? '',
        payment_terms_days: customer?.payment_terms_days ?? (30 as number | ''),
        credit_limit: customer?.credit_limit ?? ('' as number | ''),
        owner_id: String(customer?.owner_id ?? defaultOwner),
        billing_address: customer?.billing_address ?? '',
        notes: customer?.notes ?? '',
    });
    const title = customer ? 'Ubah pelanggan' : 'Tambah pelanggan';

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Pelanggan', url: urls.index },
                    { label: title },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (customer) {
                        form.put(urls.submit);
                    } else {
                        form.post(urls.submit);
                    }
                }}
            >
                <Section title="Data pelanggan">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <div className="md:col-span-2">
                            <TextField
                                form={form}
                                name="name"
                                label="Nama pelanggan"
                                required
                                maxLength={160}
                            />
                        </div>
                        <SelectField
                            form={form}
                            name="type"
                            label="Jenis"
                            options={options.types}
                            required
                            allowDeselect={false}
                        />
                        <SelectField
                            form={form}
                            name="status"
                            label="Status"
                            options={options.statuses}
                            required
                            allowDeselect={false}
                        />
                        <div className="md:col-span-2">
                            <TextField
                                form={form}
                                name="address"
                                label="Alamat"
                                maxLength={255}
                            />
                        </div>
                        <TextField
                            form={form}
                            name="city"
                            label="Kota / kabupaten"
                        />
                        <SelectField
                            form={form}
                            name="province_code"
                            label="Provinsi"
                            options={options.provinces}
                            clearable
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
                        <TextField
                            form={form}
                            name="npwp"
                            label="NPWP"
                            maxLength={24}
                            description="Untuk faktur pajak."
                        />
                        <NumberField
                            form={form}
                            name="payment_terms_days"
                            label="Termin pembayaran (hari)"
                            min={0}
                            max={365}
                            allowDecimal={false}
                            required
                        />
                        {canSeeCredit && (
                            <MoneyField
                                form={form}
                                name="credit_limit"
                                label="Batas kredit (Rp)"
                                description="Kosong = tanpa batas. Pesanan yang melewatinya diberi peringatan."
                            />
                        )}
                        {options.owners && (
                            <SelectField
                                form={form}
                                name="owner_id"
                                label="Sales penanggung jawab"
                                options={options.owners}
                                allowDeselect={false}
                            />
                        )}
                        <div className="md:col-span-2">
                            <TextareaField
                                form={form}
                                name="billing_address"
                                label="Alamat penagihan (bila berbeda)"
                                minRows={2}
                            />
                        </div>
                        <div className="md:col-span-2">
                            <TextareaField
                                form={form}
                                name="notes"
                                label="Catatan"
                                minRows={2}
                            />
                        </div>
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

            {website && urls.website && (
                <ClientWebsiteSection website={website} url={urls.website} />
            )}
        </>
    );
}
