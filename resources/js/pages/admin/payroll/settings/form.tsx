import { Head, useForm } from '@inertiajs/react';
import { Alert, Button, Group, List, SimpleGrid } from '@mantine/core';
import {
    DateText,
    Icon,
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SwitchField,
} from '@/admin/components';

type Values = {
    kes_employer_pct: number | '';
    kes_employee_pct: number | '';
    kes_cap: number | '';
    jht_employer_pct: number | '';
    jht_employee_pct: number | '';
    jp_employer_pct: number | '';
    jp_employee_pct: number | '';
    jp_cap: number | '';
    jkk_rate: number | '';
    jkm_pct: number | '';
    overtime_divisor: number | '';
    absence_deduction: boolean;
    thr_round_days: number | '';
    pay_day: number | '';
    net_round: number | '';
};

const pct = {
    min: 0,
    max: 100,
    decimalScale: 2,
    rightSection: '%',
    required: true,
} as const;

export default function PayrollSettings({
    values,
    updatedAt,
    urls,
}: {
    values: Values;
    updatedAt: string | null;
    urls: { update: string };
}) {
    const form = useForm<Values>(values);

    return (
        <>
            <Head title="Aturan Penggajian" />
            <PageHeader
                title="Aturan Penggajian"
                description="Tarif dan batas yang berubah menurut peraturan. Perubahan berlaku pada perhitungan berikutnya; slip yang sudah dihitung baru berubah setelah periodenya dihitung ulang."
                breadcrumbs={[
                    { label: 'Penggajian' },
                    { label: 'Aturan Penggajian' },
                ]}
            />
            <div>
                <Alert
                    color="blue"
                    mb="md"
                    icon={<Icon name="alert-triangle" size={18} />}
                    title="Perlu diperhatikan"
                >
                    <List size="sm" spacing={4}>
                        <List.Item>
                            Batas upah JP naik tiap Maret: ambil angka baru dari
                            surat BPJS Ketenagakerjaan.
                        </List.Item>
                        <List.Item>
                            Tabel TER dan PTKP berasal dari peraturan pemerintah
                            dan ada di kode, jadi tidak bisa diubah di sini.
                        </List.Item>
                        <List.Item>
                            Angka bawaan BPJS dan THR belum terverifikasi ke
                            sumber resmi (lihat tabel bagian 1 di
                            docs/PAYROLL.md). Mintalah konsultan pajak
                            memeriksanya sebelum penggajian pertama.
                        </List.Item>
                        {updatedAt && (
                            <List.Item>
                                Terakhir diubah:{' '}
                                <DateText value={updatedAt} time />.
                            </List.Item>
                        )}
                    </List>
                </Alert>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(urls.update, { preserveScroll: true });
                    }}
                >
                    <div className="gap-x-4 xl:columns-2 [&>*]:break-inside-avoid">
                        <Section
                            title="BPJS Kesehatan"
                            description="Iuran dari upah (gaji pokok + tunjangan tetap) sampai batas upah."
                        >
                            <SimpleGrid cols={{ base: 1, sm: 3 }}>
                                <NumberField
                                    form={form}
                                    name="kes_employer_pct"
                                    label="Iuran perusahaan"
                                    {...pct}
                                />
                                <NumberField
                                    form={form}
                                    name="kes_employee_pct"
                                    label="Iuran karyawan"
                                    {...pct}
                                />
                                <MoneyField
                                    form={form}
                                    name="kes_cap"
                                    label="Batas upah"
                                    required
                                    decimalScale={0}
                                    min={1}
                                />
                            </SimpleGrid>
                        </Section>
                        <Section title="BPJS Ketenagakerjaan">
                            <SimpleGrid cols={{ base: 1, sm: 3 }}>
                                <NumberField
                                    form={form}
                                    name="jht_employer_pct"
                                    label="JHT perusahaan"
                                    {...pct}
                                />
                                <NumberField
                                    form={form}
                                    name="jht_employee_pct"
                                    label="JHT karyawan"
                                    {...pct}
                                />
                                <div className="hidden sm:block" />
                                <NumberField
                                    form={form}
                                    name="jp_employer_pct"
                                    label="JP perusahaan"
                                    {...pct}
                                />
                                <NumberField
                                    form={form}
                                    name="jp_employee_pct"
                                    label="JP karyawan"
                                    {...pct}
                                />
                                <MoneyField
                                    form={form}
                                    name="jp_cap"
                                    label="Batas upah JP"
                                    required
                                    decimalScale={0}
                                    min={1}
                                    description="Naik tiap Maret."
                                />
                                <NumberField
                                    form={form}
                                    name="jkk_rate"
                                    label="JKK umum (perusahaan)"
                                    {...pct}
                                    description="Menurut kelompok risiko; bisa dikhususkan per karyawan."
                                />
                                <NumberField
                                    form={form}
                                    name="jkm_pct"
                                    label="JKM (perusahaan)"
                                    {...pct}
                                />
                            </SimpleGrid>
                        </Section>
                        <Section title="Lembur">
                            <NumberField
                                form={form}
                                name="overtime_divisor"
                                label="Pembagi upah sejam"
                                required
                                min={1}
                                max={500}
                                decimalScale={0}
                                description="Upah sejam = upah sebulan dibagi angka ini (bawaan 173)."
                            />
                        </Section>
                        <Section title="Potongan alfa">
                            <SwitchField
                                form={form}
                                name="absence_deduction"
                                label="Potong gaji otomatis untuk hari alfa"
                                description="Dihitung dari Rekap Absensi: upah tetap dibagi hari kerja bulan itu, dikali hari alfa."
                            />
                        </Section>
                        <Section title="THR">
                            <NumberField
                                form={form}
                                name="thr_round_days"
                                label="Sisa hari dibulatkan ke satu bulan bila sekurang-kurangnya (hari)"
                                required
                                min={0}
                                max={30}
                                decimalScale={0}
                                description="0 = sisa hari tidak dibulatkan."
                            />
                        </Section>
                        <Section title="Pembayaran">
                            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                                <NumberField
                                    form={form}
                                    name="pay_day"
                                    label="Tanggal gaji"
                                    required
                                    min={1}
                                    max={28}
                                    decimalScale={0}
                                    description="Hari dalam bulan (1 sampai 28), jadi tanggal bayar bawaan periode baru."
                                />
                                <NumberField
                                    form={form}
                                    name="net_round"
                                    label="Pembulatan gaji bersih ke bawah (Rp)"
                                    required
                                    min={1}
                                    max={100000}
                                    decimalScale={0}
                                    description="Kelipatan rupiah, mis. 1000. 1 = tidak dibulatkan."
                                />
                            </SimpleGrid>
                        </Section>
                    </div>
                    <Group justify="flex-end" mb="xl">
                        <Button type="submit" loading={form.processing}>
                            Simpan
                        </Button>
                    </Group>
                </form>
            </div>
        </>
    );
}
