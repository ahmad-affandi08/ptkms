import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';

type Location = {
    id: number;
    province_code: string;
    hospital_name: string;
    address: string;
    maintenance_count: number;
    customer_id: string;
};

export default function Form({
    location,
    provinceOptions,
    customers,
    urls,
}: {
    location: Location | null;
    provinceOptions: Record<string, string>;
    customers: Record<string, string> | null;
    urls: { index: string; submit: string };
}) {
    const form = useForm({
        province_code: location?.province_code ?? '',
        customer_id: location?.customer_id ?? '',
        hospital_name: location?.hospital_name ?? '',
        address: location?.address ?? '',
        maintenance_count: (location?.maintenance_count ?? 0) as number | '',
    });

    return (
        <>
            <Head
                title={location ? 'Ubah Rumah Sakit' : 'Tambah Rumah Sakit'}
            />
            <PageHeader
                title={
                    location
                        ? location.hospital_name
                        : 'Tambah rumah sakit mitra'
                }
                breadcrumbs={[
                    { label: 'Servis' },
                    { label: 'Mitra Rumah Sakit', url: urls.index },
                    { label: location ? 'Ubah' : 'Baru' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (location) {
                        form.put(urls.submit);
                    } else {
                        form.post(urls.submit);
                    }
                }}
            >
                <Section>
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <SelectField
                            form={form}
                            name="province_code"
                            label="Provinsi"
                            options={provinceOptions}
                            searchable
                            required
                        />
                        <TextField
                            form={form}
                            name="hospital_name"
                            label="Nama rumah sakit"
                            required
                            maxLength={150}
                        />
                        <div className="sm:col-span-2">
                            <TextField
                                form={form}
                                name="address"
                                label="Alamat"
                                required
                                maxLength={255}
                            />
                        </div>
                        {customers && (
                            <div className="sm:col-span-2">
                                <SelectField
                                    form={form}
                                    name="customer_id"
                                    label="Pelanggan"
                                    options={customers}
                                    searchable
                                    clearable
                                    description="Menautkan lokasi ke data pelanggan; servis selesai milik pelanggan ini dihitung otomatis."
                                />
                            </div>
                        )}
                        <NumberField
                            form={form}
                            name="maintenance_count"
                            label="Servis sebelum sistem"
                            min={0}
                            decimalScale={0}
                            required
                            description="Riwayat manual; laporan servis di sistem ditambahkan otomatis."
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
