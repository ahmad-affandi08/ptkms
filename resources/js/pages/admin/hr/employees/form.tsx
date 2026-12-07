import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Group,
    SimpleGrid,
    Stack,
    Tabs,
    Text,
} from '@mantine/core';
import {
    ActionButton,
    DateField,
    FileField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextField,
    TextareaField,
} from '@/admin/components';
import { PhotoPicker } from './PhotoPicker';

type Doc = {
    id: number;
    name: string;
    size: number;
    url: string;
    destroy_url: string | null;
};
type Opt = Record<string, string>;

type Values = {
    full_name: string;
    gender: string;
    religion: string;
    birth_place: string;
    birth_date: string;
    marital_status: string;
    dependents: number | '';
    phone: string;
    personal_email: string;
    address: string;
    emergency_name: string;
    emergency_relation: string;
    emergency_phone: string;
    employee_no: string;
    user_id: string;
    department_id: string;
    job_title: string;
    manager_id: string;
    employment_status: string;
    join_date: string;
    contract_end_date: string;
    work_schedule_id: string;
    work_location_id: string;
    attendance_mode: string;
    status: string;
    end_date: string;
    end_reason: string;
    notes: string;
    documents: File[];
    photo: File | null;
    remove_photo: boolean;
    nik?: string;
    npwp?: string;
    bpjs_kesehatan_no?: string;
    bpjs_ketenagakerjaan_no?: string;
    bank_name?: string;
    bank_account_no?: string;
    bank_account_name?: string;
};

// Tab tempat tiap isian berada, supaya galat di tab tersembunyi tetap ketahuan.
const TAB_OF: Record<string, string> = {
    full_name: 'pribadi',
    gender: 'pribadi',
    religion: 'pribadi',
    birth_place: 'pribadi',
    birth_date: 'pribadi',
    marital_status: 'pribadi',
    dependents: 'pribadi',
    phone: 'pribadi',
    personal_email: 'pribadi',
    address: 'pribadi',
    emergency_name: 'pribadi',
    emergency_relation: 'pribadi',
    emergency_phone: 'pribadi',
    nik: 'sensitif',
    npwp: 'sensitif',
    bpjs_kesehatan_no: 'sensitif',
    bpjs_ketenagakerjaan_no: 'sensitif',
    bank_name: 'sensitif',
    bank_account_no: 'sensitif',
    bank_account_name: 'sensitif',
    photo: 'pribadi',
    notes: 'dokumen',
    documents: 'dokumen',
};
const TAB_LABEL: Record<string, string> = {
    pribadi: 'Data pribadi',
    kepegawaian: 'Kepegawaian',
    sensitif: 'Data sensitif',
    dokumen: 'Dokumen',
};

export default function EmployeeForm({
    employee,
    values,
    options,
    canSensitive,
    urls,
}: {
    employee: {
        id: number;
        full_name: string;
        photo_url: string | null;
        documents: Doc[];
    } | null;
    values: Omit<Values, 'documents' | 'photo' | 'remove_photo'> & {
        documents: never[];
        photo: null;
        remove_photo: boolean;
    };
    options: {
        gender: Opt;
        religion: string[];
        marital: Opt;
        employment: Opt;
        attendance_modes: Opt;
        statuses: Opt;
        users: Opt;
        departments: Opt;
        managers: Opt;
        schedules: Opt;
        locations: Opt;
    };
    canSensitive: boolean;
    urls: { index: string; submit: string; cancel: string };
}) {
    const form = useForm<Values>(values as Values);
    const d = form.data;
    const tabsWithErrors = [
        ...new Set(
            Object.keys(form.errors).map((k) => {
                const key = k.split('.')[0];

                return TAB_OF[key] ?? 'kepegawaian';
            }),
        ),
    ];

    const submit = () => {
        form.transform((data) =>
            employee ? { ...data, _method: 'put' } : data,
        );
        form.post(urls.submit, { forceFormData: true, preserveScroll: true });
    };

    return (
        <>
            <Head title={employee ? 'Ubah karyawan' : 'Tambah karyawan'} />
            <PageHeader
                title={
                    employee ? `Ubah ${employee.full_name}` : 'Tambah karyawan'
                }
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Karyawan', url: urls.index },
                    { label: employee ? 'Ubah' : 'Tambah' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                {tabsWithErrors.length > 0 && (
                    <Alert
                        color="red"
                        mb="md"
                        title="Ada isian yang belum benar"
                    >
                        Periksa tab:{' '}
                        {tabsWithErrors.map((t) => TAB_LABEL[t]).join(', ')}.
                    </Alert>
                )}
                <Tabs defaultValue="pribadi" keepMounted>
                    <Tabs.List mb="md">
                        <Tabs.Tab value="pribadi">Data pribadi</Tabs.Tab>
                        <Tabs.Tab value="kepegawaian">Kepegawaian</Tabs.Tab>
                        {canSensitive && (
                            <Tabs.Tab value="sensitif">Data sensitif</Tabs.Tab>
                        )}
                        <Tabs.Tab value="dokumen">Dokumen</Tabs.Tab>
                    </Tabs.List>

                    <Tabs.Panel value="pribadi">
                        <Section title="Data pribadi">
                            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                                <div className="sm:col-span-2">
                                    <PhotoPicker
                                        name={d.full_name}
                                        current={employee?.photo_url ?? null}
                                        file={d.photo}
                                        remove={d.remove_photo}
                                        error={form.errors.photo}
                                        onFile={(f) => form.setData('photo', f)}
                                        onRemove={(r) =>
                                            form.setData('remove_photo', r)
                                        }
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <TextField
                                        form={form}
                                        name="full_name"
                                        label="Nama lengkap (sesuai KTP)"
                                        required
                                        maxLength={150}
                                    />
                                </div>
                                <SelectField
                                    form={form}
                                    name="gender"
                                    label="Jenis kelamin"
                                    required
                                    options={options.gender}
                                />
                                <SelectField
                                    form={form}
                                    name="religion"
                                    label="Agama"
                                    clearable
                                    options={options.religion}
                                />
                                <TextField
                                    form={form}
                                    name="birth_place"
                                    label="Tempat lahir"
                                />
                                <DateField
                                    form={form}
                                    name="birth_date"
                                    label="Tanggal lahir"
                                />
                                <SelectField
                                    form={form}
                                    name="marital_status"
                                    label="Status perkawinan"
                                    clearable
                                    options={options.marital}
                                    description="Dipakai untuk status PTKP pada penggajian."
                                />
                                <NumberField
                                    form={form}
                                    name="dependents"
                                    label="Jumlah tanggungan"
                                    min={0}
                                    max={3}
                                    decimalScale={0}
                                    description="Anak/keluarga sedarah yang ditanggung, paling banyak 3 untuk PTKP."
                                />
                                <TextField
                                    form={form}
                                    name="phone"
                                    label="No. HP / WhatsApp"
                                    type="tel"
                                />
                                <TextField
                                    form={form}
                                    name="personal_email"
                                    label="Email pribadi"
                                    type="email"
                                />
                                <div className="sm:col-span-2">
                                    <TextareaField
                                        form={form}
                                        name="address"
                                        label="Alamat domisili"
                                        minRows={2}
                                    />
                                </div>
                            </SimpleGrid>
                        </Section>
                        <Section title="Kontak darurat">
                            <SimpleGrid cols={{ base: 1, sm: 3 }}>
                                <TextField
                                    form={form}
                                    name="emergency_name"
                                    label="Nama"
                                />
                                <TextField
                                    form={form}
                                    name="emergency_relation"
                                    label="Hubungan"
                                />
                                <TextField
                                    form={form}
                                    name="emergency_phone"
                                    label="No. HP"
                                    type="tel"
                                />
                            </SimpleGrid>
                        </Section>
                    </Tabs.Panel>

                    <Tabs.Panel value="kepegawaian">
                        <Section title="Kepegawaian">
                            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                                <TextField
                                    form={form}
                                    name="employee_no"
                                    label="NIK karyawan (nomor induk)"
                                    maxLength={32}
                                    placeholder="Otomatis bila kosong"
                                />
                                <SelectField
                                    form={form}
                                    name="user_id"
                                    label="Akun login"
                                    clearable
                                    options={options.users}
                                    description="Karyawan dengan akun bisa absen, mengajukan cuti, dan lembur sendiri. Akun juga bisa dibuat dari halaman karyawan."
                                />
                                <SelectField
                                    form={form}
                                    name="department_id"
                                    label="Departemen"
                                    clearable
                                    options={options.departments}
                                />
                                <TextField
                                    form={form}
                                    name="job_title"
                                    label="Jabatan"
                                />
                                <SelectField
                                    form={form}
                                    name="manager_id"
                                    label="Atasan langsung"
                                    clearable
                                    options={options.managers}
                                    description="Atasan menyetujui cuti, lembur, dan koreksi absen karyawan ini."
                                />
                                <SelectField
                                    form={form}
                                    name="employment_status"
                                    label="Status kepegawaian"
                                    required
                                    options={options.employment}
                                    allowDeselect={false}
                                />
                                <DateField
                                    form={form}
                                    name="join_date"
                                    label="Tanggal masuk"
                                    description="Dasar hak cuti tahunan (setelah 12 bulan)."
                                />
                                {['probation', 'pkwt', 'magang'].includes(
                                    d.employment_status,
                                ) && (
                                    <DateField
                                        form={form}
                                        name="contract_end_date"
                                        label="Kontrak berakhir"
                                        description="Diperbarui otomatis dari riwayat kontrak."
                                    />
                                )}
                                <SelectField
                                    form={form}
                                    name="work_schedule_id"
                                    label="Jadwal kerja"
                                    clearable
                                    options={options.schedules}
                                />
                                <SelectField
                                    form={form}
                                    name="work_location_id"
                                    label="Lokasi kerja"
                                    clearable
                                    required={d.attendance_mode === 'office'}
                                    options={options.locations}
                                    description="Wajib untuk tipe absen Kantor."
                                />
                                <SelectField
                                    form={form}
                                    name="attendance_mode"
                                    label="Tipe absen"
                                    required
                                    options={options.attendance_modes}
                                    allowDeselect={false}
                                />
                                <SelectField
                                    form={form}
                                    name="status"
                                    label="Status"
                                    required
                                    options={options.statuses}
                                    allowDeselect={false}
                                />
                                {d.status !== 'active' && (
                                    <>
                                        <DateField
                                            form={form}
                                            name="end_date"
                                            label="Tanggal berhenti"
                                        />
                                        <TextField
                                            form={form}
                                            name="end_reason"
                                            label="Alasan berhenti"
                                        />
                                    </>
                                )}
                            </SimpleGrid>
                        </Section>
                    </Tabs.Panel>

                    {canSensitive && (
                        <Tabs.Panel value="sensitif">
                            <Section
                                title="Data sensitif"
                                description="Disimpan terenkripsi dan tidak dicatat di log audit."
                            >
                                <SimpleGrid cols={{ base: 1, sm: 2 }}>
                                    <TextField
                                        form={form}
                                        name="nik"
                                        label="NIK (KTP)"
                                        placeholder="Angka saja"
                                        inputMode="numeric"
                                        autoComplete="off"
                                    />
                                    <TextField
                                        form={form}
                                        name="npwp"
                                        label="NPWP"
                                        placeholder="Angka saja"
                                        inputMode="numeric"
                                        autoComplete="off"
                                    />
                                    <TextField
                                        form={form}
                                        name="bpjs_kesehatan_no"
                                        label="No. BPJS Kesehatan"
                                        placeholder="Angka saja"
                                        inputMode="numeric"
                                        autoComplete="off"
                                    />
                                    <TextField
                                        form={form}
                                        name="bpjs_ketenagakerjaan_no"
                                        label="No. BPJS Ketenagakerjaan"
                                        placeholder="Angka saja"
                                        inputMode="numeric"
                                        autoComplete="off"
                                    />
                                    <TextField
                                        form={form}
                                        name="bank_name"
                                        label="Bank"
                                        autoComplete="off"
                                    />
                                    <TextField
                                        form={form}
                                        name="bank_account_no"
                                        label="No. rekening"
                                        placeholder="Angka saja"
                                        inputMode="numeric"
                                        autoComplete="off"
                                    />
                                    <TextField
                                        form={form}
                                        name="bank_account_name"
                                        label="Nama pemilik rekening"
                                        autoComplete="off"
                                    />
                                </SimpleGrid>
                            </Section>
                        </Tabs.Panel>
                    )}

                    <Tabs.Panel value="dokumen">
                        <Section
                            title="Dokumen"
                            description="KTP, KK, ijazah, kontrak, dan sebagainya (PDF, gambar, Word; maks. 8 MB per berkas)."
                        >
                            <Stack gap="md">
                                {employee && employee.documents.length > 0 && (
                                    <Stack gap={6}>
                                        {employee.documents.map((doc) => (
                                            <Group
                                                key={doc.id}
                                                justify="space-between"
                                                wrap="nowrap"
                                            >
                                                <a
                                                    href={doc.url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="min-w-0 truncate underline"
                                                >
                                                    {doc.name}
                                                </a>
                                                <Group gap="xs" wrap="nowrap">
                                                    <Text size="xs" c="dimmed">
                                                        {Math.max(
                                                            1,
                                                            Math.round(
                                                                doc.size / 1024,
                                                            ),
                                                        )}{' '}
                                                        KB
                                                    </Text>
                                                    {doc.destroy_url && (
                                                        <ActionButton
                                                            label="Hapus berkas"
                                                            url={
                                                                doc.destroy_url
                                                            }
                                                            method="delete"
                                                            iconOnly
                                                            icon="trash"
                                                            confirm={`Hapus ${doc.name}?`}
                                                        />
                                                    )}
                                                </Group>
                                            </Group>
                                        ))}
                                    </Stack>
                                )}
                                <FileField
                                    form={form}
                                    name="documents"
                                    label="Tambah berkas"
                                    multiple
                                    dropzone
                                    maxSizeMb={8}
                                    accept="application/pdf,image/png,image/jpeg,image/webp,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                />
                                <TextareaField
                                    form={form}
                                    name="notes"
                                    label="Catatan internal"
                                    minRows={3}
                                />
                            </Stack>
                        </Section>
                    </Tabs.Panel>
                </Tabs>

                <Group justify="flex-end" mt="md">
                    <Button
                        component={Link}
                        href={urls.cancel}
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
