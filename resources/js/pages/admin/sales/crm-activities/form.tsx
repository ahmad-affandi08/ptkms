import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    DateField,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';

type Props = {
    defaults: { customer_id: number | ''; type: string; happened_at: string };
    options: {
        customers: Record<string, string>;
        types: Record<string, string>;
    };
    urls: { submit: string; index: string };
};

export default function CrmActivityForm({ defaults, options, urls }: Props) {
    const form = useForm({
        customer_id: String(defaults.customer_id),
        type: defaults.type,
        happened_at: defaults.happened_at,
        summary: '',
        next_follow_up: '',
    });

    return (
        <>
            <Head title="Catat aktivitas" />
            <PageHeader
                title="Catat aktivitas"
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Aktivitas & Tindak Lanjut', url: urls.index },
                    { label: 'Catat' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.submit);
                }}
            >
                <Section title="Aktivitas">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <div className="md:col-span-2">
                            <SelectField
                                form={form}
                                name="customer_id"
                                label="Pelanggan"
                                options={options.customers}
                                required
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
                        <DateField
                            form={form}
                            name="happened_at"
                            label="Waktu"
                            time
                            required
                        />
                        <div className="md:col-span-2">
                            <TextField
                                form={form}
                                name="summary"
                                label="Ringkasan"
                                required
                                maxLength={255}
                            />
                        </div>
                        <DateField
                            form={form}
                            name="next_follow_up"
                            label="Tindak lanjut berikutnya"
                            clearable
                            minDate={new Date()}
                            description="Anda diingatkan pada tanggal ini."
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
