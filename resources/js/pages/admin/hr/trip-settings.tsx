import { Head, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
} from '@/admin/components';

type Values = {
    meal_rate: number | '';
    hotel_cap: number | '';
    final_approver_id: string;
    back_days: number | '';
    max_days: number | '';
};

export default function TripSettings({
    values,
    approvers,
    urls,
}: {
    values: Values;
    approvers: Record<string, string>;
    urls: { update: string };
}) {
    const form = useForm<Values>(values);

    return (
        <>
            <Head title="Aturan Perjalanan Dinas" />
            <PageHeader
                title="Aturan Perjalanan Dinas"
                description="Nilai bawaan formulir pengajuan. Pemohon masih bisa mengubah tarif pada pengajuannya sendiri."
                breadcrumbs={[
                    { label: 'Pengaturan SDM' },
                    { label: 'Aturan Perjalanan Dinas' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(urls.update, { preserveScroll: true });
                }}
            >
                <div className="gap-x-4 xl:columns-2 [&>*]:break-inside-avoid">
                    <Section title="Tarif">
                        <SimpleGrid cols={{ base: 1, sm: 2 }}>
                            <MoneyField
                                form={form}
                                name="meal_rate"
                                label="Uang makan per hari"
                                required
                                decimalScale={0}
                                description="Terisi otomatis pada pengajuan baru."
                            />
                            <MoneyField
                                form={form}
                                name="hotel_cap"
                                label="Batas wajar tarif hotel per malam"
                                required
                                decimalScale={0}
                                description="Tarif di atas ini wajib disertai alasan, tidak otomatis ditolak."
                            />
                        </SimpleGrid>
                    </Section>
                    <Section title="Persetujuan">
                        <SelectField
                            form={form}
                            name="final_approver_id"
                            label="Atasan akhir bawaan"
                            options={approvers}
                            clearable
                            placeholder="Tanpa atasan akhir (satu tahap)"
                            description="Terisi sebagai atasan kedua pada pengajuan baru, mis. Direktur. Atasan pertama bawaannya atasan langsung pemohon. Hanya akun dengan izin menyetujui perjalanan dinas yang bisa dipilih."
                        />
                    </Section>
                    <Section title="Batas">
                        <SimpleGrid cols={{ base: 1, sm: 2 }}>
                            <NumberField
                                form={form}
                                name="back_days"
                                label="Pengajuan susulan paling lama (hari setelah berangkat)"
                                required
                                min={0}
                                max={60}
                                decimalScale={0}
                            />
                            <NumberField
                                form={form}
                                name="max_days"
                                label="Lama perjalanan paling banyak (hari)"
                                required
                                min={1}
                                max={90}
                                decimalScale={0}
                            />
                        </SimpleGrid>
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
