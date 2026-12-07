import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid, Text } from '@mantine/core';
import {
    Icon,
    KeyValue,
    LinesField,
    Money,
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    SwitchField,
    TextareaField,
} from '@/admin/components';

type Line = { component_id: string; amount: number | '' };
type Option = { value: string; label: string };
type OpeningValues = {
    months: number;
    gross: number;
    deductions: number;
    pph21: number;
};

type Values = {
    base_salary: number | '';
    tax_status: string;
    tax_borne_by: string;
    bpjs_kes: boolean;
    bpjs_jht: boolean;
    bpjs_jp: boolean;
    bpjs_jkk: boolean;
    bpjs_jkm: boolean;
    jkk_rate: number | '';
    notes: string;
    items: Line[];
};

type Props = {
    employee: {
        id: number;
        employee_no: string | null;
        full_name: string;
        job_title: string | null;
        department: string | null;
        status: string;
        status_label: string;
        marital_label: string | null;
        dependents: number;
        missing_tax_id: boolean;
    };
    values: Values;
    derivedStatus: string;
    isNew: boolean;
    options: {
        taxStatus: Record<string, string>;
        taxBorne: Record<string, string>;
        components: Option[];
    };
    openings: Record<string, OpeningValues>;
    year: number;
    urls: {
        index: string;
        update: string;
        opening: string;
        components: string;
    };
};

function OpeningSection({
    openings,
    year,
    url,
}: {
    openings: Props['openings'];
    year: number;
    url: string;
}) {
    const from = (y: number | string) =>
        openings[String(y)] ?? { months: 0, gross: 0, deductions: 0, pph21: 0 };
    const form = useForm<{
        year: number | '';
        months: number | '';
        gross: number | '';
        deductions: number | '';
        pph21: number | '';
    }>({ year, ...from(year) });

    return (
        <Section
            title="Saldo awal pajak tahun berjalan"
            description="Hanya untuk karyawan yang gajinya sudah diproses di luar sistem ini pada tahun yang sama."
        >
            <Text size="sm" c="dimmed" mb="md">
                Diperlukan bila PPh 21 karyawan akan dihitung ulang di Desember
                atau saat ia berhenti, padahal gaji bulan-bulan sebelumnya belum
                ada di sistem. Isi dari bukti potong atau rekap penggajian lama.
                Tanpa ini, periode terakhir diberi tanda dan tidak bisa
                disetujui. Untuk karyawan yang baru mulai di sistem ini pada
                awal tahun, simpan dengan semua angka 0.
            </Text>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(url, { preserveScroll: true });
                }}
            >
                <SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }}>
                    <NumberField
                        form={form}
                        name="year"
                        label="Tahun"
                        required
                        min={2020}
                        max={2100}
                        decimalScale={0}
                        thousandSeparator=""
                        onValueChange={(v) =>
                            v !== '' &&
                            form.setData((d) => ({
                                ...d,
                                year: Number(v),
                                ...from(v),
                            }))
                        }
                    />
                    <NumberField
                        form={form}
                        name="months"
                        label="Bulan yang sudah dipotong"
                        required
                        min={0}
                        max={11}
                        decimalScale={0}
                        description="Jumlah bulan di luar sistem ini."
                    />
                    <MoneyField
                        form={form}
                        name="gross"
                        label="Penghasilan bruto kumulatif"
                        required
                        decimalScale={0}
                    />
                    <MoneyField
                        form={form}
                        name="deductions"
                        label="Iuran JHT + JP pegawai kumulatif"
                        required
                        decimalScale={0}
                    />
                    <MoneyField
                        form={form}
                        name="pph21"
                        label="PPh 21 yang sudah dipotong"
                        required
                        decimalScale={0}
                    />
                </SimpleGrid>
                <Group justify="flex-end" mt="md">
                    <Button
                        type="submit"
                        variant="default"
                        loading={form.processing}
                    >
                        Simpan saldo awal
                    </Button>
                </Group>
            </form>
        </Section>
    );
}

export default function CompensationForm({
    employee,
    values,
    derivedStatus,
    isNew,
    options,
    openings,
    year,
    urls,
}: Props) {
    const form = useForm<Values>(values);
    const title = `Gaji ${employee.full_name}`;
    const allowances = form.data.items.reduce(
        (sum, l) => sum + (Number(l.amount) || 0),
        0,
    );

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                description={
                    isNew
                        ? 'Gaji belum diisi: karyawan ini belum ikut perhitungan periode gaji.'
                        : undefined
                }
                breadcrumbs={[
                    { label: 'Penggajian' },
                    { label: 'Gaji Karyawan', url: urls.index },
                    { label: employee.full_name },
                ]}
            />
            <div>
                <Section title="Karyawan">
                    <KeyValue
                        columns={3}
                        items={[
                            { label: 'No. induk', value: employee.employee_no },
                            { label: 'Jabatan', value: employee.job_title },
                            { label: 'Departemen', value: employee.department },
                            { label: 'Status', value: employee.status_label },
                            {
                                label: 'Perkawinan',
                                value: employee.marital_label,
                            },
                            {
                                label: 'Tanggungan',
                                value: String(employee.dependents),
                            },
                        ]}
                    />
                </Section>
                {employee.missing_tax_id && (
                    <Alert
                        color="orange"
                        mb="md"
                        icon={<Icon name="alert-triangle" size={18} />}
                        title="NIK dan NPWP belum diisi"
                    >
                        Tanpa NIK/NPWP, PPh 21 karyawan ini dikenakan tarif 20%
                        lebih tinggi. Lengkapi di data karyawan.
                    </Alert>
                )}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(urls.update);
                    }}
                >
                    <Section title="Gaji dan pajak">
                        <SimpleGrid cols={{ base: 1, sm: 2 }}>
                            <MoneyField
                                form={form}
                                name="base_salary"
                                label="Gaji pokok per bulan"
                                required
                                decimalScale={0}
                            />
                            <SelectField
                                form={form}
                                name="tax_status"
                                label="Status PTKP"
                                required
                                options={options.taxStatus}
                                description="Status pada awal tahun pajak."
                            />
                            <SelectField
                                form={form}
                                name="tax_borne_by"
                                label="PPh 21 ditanggung"
                                required
                                options={options.taxBorne}
                            />
                        </SimpleGrid>
                        {form.data.tax_status !== derivedStatus && (
                            <Alert
                                color="yellow"
                                mt="md"
                                icon={<Icon name="alert-triangle" size={18} />}
                            >
                                Data karyawan (status perkawinan dan jumlah
                                tanggungan) menunjukkan {derivedStatus}.
                                Pastikan status PTKP di sini memang benar, atau
                                perbarui data karyawan.
                            </Alert>
                        )}
                    </Section>
                    <Section
                        title="Tunjangan tetap"
                        description="Tunjangan berulang tiap bulan. Jenisnya diatur di Komponen Gaji."
                    >
                        <LinesField<Line>
                            form={form}
                            name="items"
                            newLine={() => ({ component_id: '', amount: '' })}
                            addLabel="Tambah tunjangan"
                            columns={[
                                {
                                    key: 'component',
                                    label: 'Komponen',
                                    render: (c) => (
                                        <SelectField
                                            form={form}
                                            name={c.path('component_id')}
                                            options={options.components}
                                            placeholder="Pilih komponen"
                                            searchable
                                            aria-label="Komponen"
                                        />
                                    ),
                                },
                                {
                                    key: 'amount',
                                    label: 'Jumlah per bulan',
                                    width: 200,
                                    render: (c) => (
                                        <MoneyField
                                            form={form}
                                            name={c.path('amount')}
                                            decimalScale={0}
                                            aria-label="Jumlah"
                                        />
                                    ),
                                },
                            ]}
                            footer={() => (
                                <Text size="sm" fw={600} mt="xs">
                                    Total tunjangan:{' '}
                                    <Money value={allowances} />
                                </Text>
                            )}
                        />
                        {options.components.length === 0 && (
                            <Text size="sm" c="dimmed" mt="xs">
                                Belum ada komponen gaji.{' '}
                                <Link href={urls.components}>
                                    Buat komponen dulu
                                </Link>
                                .
                            </Text>
                        )}
                    </Section>
                    <Section
                        title="BPJS"
                        description="Program yang diikuti karyawan ini. Tarif dan batas upah ada di Aturan Penggajian."
                    >
                        <SimpleGrid cols={{ base: 1, sm: 2 }}>
                            <SwitchField
                                form={form}
                                name="bpjs_kes"
                                label="BPJS Kesehatan"
                            />
                            <SwitchField
                                form={form}
                                name="bpjs_jht"
                                label="Jaminan Hari Tua (JHT)"
                            />
                            <SwitchField
                                form={form}
                                name="bpjs_jp"
                                label="Jaminan Pensiun (JP)"
                            />
                            <SwitchField
                                form={form}
                                name="bpjs_jkk"
                                label="Jaminan Kecelakaan Kerja (JKK)"
                            />
                            <SwitchField
                                form={form}
                                name="bpjs_jkm"
                                label="Jaminan Kematian (JKM)"
                            />
                            <NumberField
                                form={form}
                                name="jkk_rate"
                                label="Tarif JKK khusus (%)"
                                min={0}
                                max={5}
                                decimalScale={2}
                                disabled={!form.data.bpjs_jkk}
                                description="Kosong = tarif umum di Aturan Penggajian."
                            />
                        </SimpleGrid>
                    </Section>
                    <Section title="Catatan">
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan"
                            minRows={2}
                            maxLength={2000}
                        />
                    </Section>
                    <Group justify="flex-end" mb="xl">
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
                <OpeningSection
                    openings={openings}
                    year={year}
                    url={urls.opening}
                />
            </div>
        </>
    );
}
