import { Head, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    TextareaField,
} from '@/admin/components';

export default function PurchaseSettings({
    settings,
    urls,
}: {
    settings: {
        po_approval_threshold: number | '';
        bill_tolerance_pct: number | '';
        terms: string;
    };
    urls: { update: string };
}) {
    const form = useForm(settings);

    return (
        <>
            <Head title="Aturan Pembelian" />
            <PageHeader
                title="Aturan Pembelian"
                description="Batas persetujuan, toleransi pencocokan tagihan, dan syarat bawaan."
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(urls.update, { preserveScroll: true });
                }}
            >
                <div className="gap-x-4 xl:columns-2 [&>*]:break-inside-avoid">
                    <Section title="Persetujuan dan pencocokan">
                        <SimpleGrid cols={{ base: 1, md: 2 }}>
                            <MoneyField
                                form={form}
                                name="po_approval_threshold"
                                label="Pesanan pembelian di atas (Rp) butuh persetujuan"
                                required
                                description="Nilai termasuk PPN. Di bawah angka ini pesanan langsung disetujui saat diajukan."
                            />
                            <NumberField
                                form={form}
                                name="bill_tolerance_pct"
                                label="Toleransi selisih harga tagihan (%)"
                                required
                                min={0}
                                max={100}
                                description="Tagihan yang harganya berbeda dari pesanan lebih dari ini ditahan sampai dilepas pihak berwenang."
                            />
                        </SimpleGrid>
                    </Section>
                    <Section title="Pesanan pembelian">
                        <TextareaField
                            form={form}
                            name="terms"
                            label="Syarat bawaan di pesanan pembelian"
                            minRows={5}
                        />
                    </Section>
                </div>
                <Group justify="flex-end">
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
