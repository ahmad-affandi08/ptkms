import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    DateField,
    MoneyField,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';

type Props = {
    opportunity: {
        customer_id: number;
        title: string;
        amount: number;
        expected_close: string | null;
        stage: string;
        source: string | null;
        lost_reason: string | null;
    } | null;
    options: {
        customers: Record<string, string>;
        stages: Record<string, string>;
        sources: Record<string, string>;
    };
    urls: { submit: string; index: string };
};

export default function OpportunityForm({ opportunity, options, urls }: Props) {
    const form = useForm({
        customer_id: opportunity ? String(opportunity.customer_id) : '',
        title: opportunity?.title ?? '',
        amount: opportunity?.amount ?? (0 as number | ''),
        expected_close: opportunity?.expected_close ?? '',
        stage: opportunity?.stage ?? 'lead',
        source: opportunity?.source ?? '',
        lost_reason: opportunity?.lost_reason ?? '',
    });
    const title = opportunity ? 'Ubah prospek' : 'Tambah prospek';

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Prospek & Pipeline', url: urls.index },
                    { label: title },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (opportunity) {
                        form.put(urls.submit);
                    } else {
                        form.post(urls.submit);
                    }
                }}
            >
                <Section title="Data prospek">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <div className="md:col-span-2">
                            <SelectField
                                form={form}
                                name="customer_id"
                                label="Pelanggan"
                                options={options.customers}
                                required
                                description="Belum terdaftar? Tambahkan dulu di menu Pelanggan (status Prospek)."
                            />
                        </div>
                        <div className="md:col-span-2">
                            <TextField
                                form={form}
                                name="title"
                                label="Judul / kebutuhan"
                                required
                                maxLength={160}
                                placeholder="Mis. Pengadaan 2 unit USG 4D"
                            />
                        </div>
                        <MoneyField
                            form={form}
                            name="amount"
                            label="Perkiraan nilai (Rp)"
                        />
                        <DateField
                            form={form}
                            name="expected_close"
                            label="Perkiraan closing"
                            clearable
                        />
                        <SelectField
                            form={form}
                            name="stage"
                            label="Tahap"
                            options={options.stages}
                            required
                            allowDeselect={false}
                        />
                        <SelectField
                            form={form}
                            name="source"
                            label="Sumber"
                            options={options.sources}
                            clearable
                        />
                        {form.data.stage === 'lost' && (
                            <div className="md:col-span-2">
                                <TextField
                                    form={form}
                                    name="lost_reason"
                                    label="Alasan kalah"
                                    required
                                />
                            </div>
                        )}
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
