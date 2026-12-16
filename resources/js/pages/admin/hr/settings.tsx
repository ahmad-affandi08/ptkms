import { Head, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    DateField,
    NumberField,
    PageHeader,
    Section,
    SwitchField,
} from '@/admin/components';

type Values = {
    annual_days: number | '';
    leave_expiry_months: number | '';
    require_selfie: boolean;
    max_accuracy_m: number | '';
    attendance_start: string;
    correction_window_days: number | '';
    overtime_back_days: number | '';
};

export default function HrSettings({
    values,
    urls,
}: {
    values: Values;
    urls: { update: string };
}) {
    const form = useForm<Values>(values);

    return (
        <>
            <Head title="Aturan Cuti & Absensi" />
            <PageHeader
                title="Aturan Cuti & Absensi"
                description="Aturan SDM yang boleh disesuaikan perusahaan; selain ini aturannya tetap menurut peraturan."
                breadcrumbs={[
                    { label: 'Pengaturan SDM' },
                    { label: 'Aturan Cuti & Absensi' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(urls.update, { preserveScroll: true });
                }}
            >
                <div className="gap-x-4 xl:columns-2 [&>*]:break-inside-avoid">
                    <Section title="Cuti tahunan">
                        <SimpleGrid cols={{ base: 1, sm: 2 }}>
                            <NumberField
                                form={form}
                                name="annual_days"
                                label="Hak cuti per tahun (hari kerja)"
                                required
                                min={12}
                                max={30}
                                decimalScale={0}
                                description="Paling sedikit 12 hari kerja setelah bekerja 12 bulan terus-menerus (UU 13/2003 Pasal 79)."
                            />
                            <NumberField
                                form={form}
                                name="leave_expiry_months"
                                label="Hak hangus setelah (bulan)"
                                required
                                min={0}
                                max={60}
                                decimalScale={0}
                                description="Jumlah bulan sejak hak muncul. 0 = tidak hangus. Atur sesuai peraturan perusahaan."
                            />
                        </SimpleGrid>
                    </Section>
                    <Section title="Absensi">
                        <SimpleGrid cols={{ base: 1, sm: 2 }}>
                            <div className="sm:col-span-2">
                                <SwitchField
                                    form={form}
                                    name="require_selfie"
                                    label="Wajib foto selfie saat absen"
                                />
                            </div>
                            <NumberField
                                form={form}
                                name="max_accuracy_m"
                                label="Akurasi GPS terburuk yang diterima (meter)"
                                required
                                min={20}
                                max={1000}
                                decimalScale={0}
                            />
                            <DateField
                                form={form}
                                name="attendance_start"
                                label="Mulai wajib absen sejak"
                                description="Hari sebelum tanggal ini tidak dihitung alfa di rekap. Kosong = tanggal absen pertama yang tercatat."
                            />
                            <NumberField
                                form={form}
                                name="correction_window_days"
                                label="Koreksi absen paling lama (hari setelah kejadian)"
                                required
                                min={1}
                                max={90}
                                decimalScale={0}
                            />
                        </SimpleGrid>
                    </Section>
                    <Section title="Lembur">
                        <NumberField
                            form={form}
                            name="overtime_back_days"
                            label="Lembur boleh diajukan paling lama (hari setelah kejadian)"
                            required
                            min={0}
                            max={31}
                            decimalScale={0}
                            description="Batas jam lembur mengikuti PP 35/2021 dan tidak bisa diubah: hari kerja 4 jam sehari dan 18 jam seminggu; hari libur 11 jam sehari."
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
