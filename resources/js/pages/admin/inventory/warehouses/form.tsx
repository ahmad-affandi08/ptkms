import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    PageHeader,
    Section,
    SwitchField,
    TextField,
} from '@/admin/components';

type Warehouse = {
    name: string;
    code: string;
    address: string;
    is_default: boolean;
};

export default function WarehouseForm({
    warehouse,
    urls,
}: {
    warehouse: Warehouse;
    urls: { index: string; save: string };
}) {
    const form = useForm(warehouse);
    const editing = warehouse.code !== '';

    return (
        <>
            <Head title={editing ? 'Ubah gudang' : 'Tambah gudang'} />
            <PageHeader
                title={editing ? 'Ubah gudang' : 'Tambah gudang'}
                breadcrumbs={[
                    { label: 'Stok & Pengiriman' },
                    { label: 'Gudang', url: urls.index },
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
                <Section>
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField
                            form={form}
                            name="name"
                            label="Nama gudang"
                            required
                            maxLength={100}
                        />
                        <TextField
                            form={form}
                            name="code"
                            label="Kode"
                            required
                            maxLength={16}
                        />
                        <TextField
                            form={form}
                            name="address"
                            label="Alamat"
                            className="md:col-span-2"
                        />
                        <SwitchField
                            form={form}
                            name="is_default"
                            label="Gudang bawaan"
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
