import { Head, Link, useForm } from '@inertiajs/react';
import {
    Button,
    Checkbox,
    Group,
    Paper,
    SimpleGrid,
    Stack,
    TextInput,
} from '@mantine/core';
import {
    DateField,
    KeyValue,
    LinesField,
    PageHeader,
    Section,
    SelectField,
    StatusBadge,
    TextareaField,
    TextField,
} from '@/admin/components';
import { formatDate } from '@/admin/lib/format';
import { LogsSection } from '../parts/LogsSection';
import { MediaSection } from '../parts/MediaSection';
import { ReportActions } from '../parts/ReportActions';
import { SignaturePad } from '../parts/SignaturePad';
import { TimeField } from '../parts/TimeField';
import { REPORT_STATUS } from '../parts/types';
import type { ReportDetail, ReportOptions } from '../parts/types';

const pad = (n: number) => String(n).padStart(2, '0');
const nowText = () => {
    const d = new Date();

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:00`;
};

type Props = {
    mode: 'create' | 'edit';
    report: ReportDetail | null;
    technicians: Record<string, string>;
    options: ReportOptions;
    urls: { index: string; submit: string };
};

export default function ReportForm({
    mode,
    report,
    technicians,
    options,
    urls,
}: Props) {
    const creating = mode === 'create';
    // Bagian permintaan diisi admin servis; bagian hasil kerja diisi teknisi (admin juga boleh).
    const manager = creating || !!report?.can.manage;
    const d = report?.details ?? {};

    const form = useForm({
        assign_to: '',
        opened_at: report?.opened_at ?? nowText(),
        customer_name: report?.customer_name ?? '',
        customer_phone: report?.customer_phone ?? '',
        customer_address: report?.customer_address ?? '',
        device_name: report?.device_name ?? '',
        serial_number: report?.serial_number ?? '',
        device_location: report?.device_location ?? '',
        complaint: report?.complaint ?? '',
        action_taken: report?.action_taken ?? '',
        details: {
            ...d,
            fse_name: d.fse_name ?? '',
            notif_open: d.notif_open ? String(d.notif_open).slice(0, 10) : '',
            customer_person: d.customer_person ?? '',
            department: d.department ?? '',
            email: d.email ?? '',
            equipment_status: d.equipment_status ?? '',
            job_info: (d.job_info ?? []) as string[],
            job_other_note: d.job_other_note ?? '',
            device_rows: d.device_rows ?? [],
            tools: d.tools ?? [],
            spareparts: d.spareparts ?? [],
            service_description: d.service_description ?? '',
            conclusion: d.conclusion ?? '',
            recommendation: d.recommendation ?? '',
            changed_note: d.changed_note ?? '',
            travel_start: d.travel_start ?? '',
            travel_finish: d.travel_finish ?? '',
            waiting_start: d.waiting_start ?? '',
            waiting_finish: d.waiting_finish ?? '',
            return_start: d.return_start ?? '',
            return_finish: d.return_finish ?? '',
            carried_by: d.carried_by ?? '',
            approved_by: d.approved_by ?? '',
            carried_date: d.carried_date
                ? String(d.carried_date).slice(0, 10)
                : '',
            approved_date: d.approved_date
                ? String(d.approved_date).slice(0, 10)
                : '',
            carried_signature: d.carried_signature ?? null,
            approved_signature: d.approved_signature ?? null,
        },
    });

    const submit = () => {
        const opts = { preserveScroll: true };

        if (creating) {
            form.post(urls.submit, opts);
        } else {
            form.put(urls.submit, opts);
        }
    };
    const jobErr = form.errors['details.job_info'];

    return (
        <>
            <Head
                title={
                    creating
                        ? 'Laporan Servis Baru'
                        : `Laporan ${report?.dispatch_no}`
                }
            />
            <PageHeader
                title={
                    creating
                        ? 'Laporan servis baru'
                        : `Laporan ${report?.dispatch_no}`
                }
                description={
                    report && (
                        <span className="inline-flex items-center gap-2">
                            <StatusBadge
                                value={report.status}
                                map={REPORT_STATUS}
                            />
                            {report.technician
                                ? `Teknisi: ${report.technician}`
                                : 'Belum ditugaskan'}
                        </span>
                    )
                }
                breadcrumbs={[
                    { label: 'Servis' },
                    { label: 'Laporan Servis', url: urls.index },
                    { label: creating ? 'Baru' : (report?.dispatch_no ?? '') },
                ]}
                actions={
                    report && (
                        <ReportActions
                            report={report}
                            technicians={technicians}
                        />
                    )
                }
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                {manager ? (
                    <Section title="Permintaan servis">
                        <SimpleGrid cols={{ base: 1, sm: 2 }}>
                            {creating && (
                                <SelectField
                                    form={form}
                                    name="assign_to"
                                    label="Tugaskan ke teknisi"
                                    options={technicians}
                                    clearable
                                    description="Opsional. Teknisi langsung diberi tahu lewat email dan notifikasi."
                                />
                            )}
                            {report && (
                                <TextInput
                                    label="No. dispatch"
                                    value={report.dispatch_no}
                                    disabled
                                />
                            )}
                            <DateField
                                form={form}
                                name="opened_at"
                                label="Tanggal dispatch"
                                time
                                required
                            />
                            <TextField
                                form={form}
                                name="details.fse_name"
                                label="FSE Name"
                                maxLength={120}
                                description="Nama teknisi lapangan; terisi otomatis dari teknisi yang ditugaskan bila dikosongkan."
                            />
                            <DateField
                                form={form}
                                name="details.notif_open"
                                label="Notif Open"
                            />
                            <TextField
                                form={form}
                                name="customer_name"
                                label="Pelanggan / RS"
                                required
                                maxLength={120}
                            />
                            <TextField
                                form={form}
                                name="details.customer_person"
                                label="Nama kontak"
                                maxLength={120}
                            />
                            <TextField
                                form={form}
                                name="details.department"
                                label="Departemen / unit"
                                maxLength={120}
                            />
                            <TextField
                                form={form}
                                name="customer_phone"
                                label="Telepon"
                                type="tel"
                                maxLength={40}
                            />
                            <TextField
                                form={form}
                                name="details.email"
                                label="Email"
                                type="email"
                            />
                            <TextField
                                form={form}
                                name="customer_address"
                                label="Alamat"
                                maxLength={255}
                            />
                            <TextField
                                form={form}
                                name="device_name"
                                label="Alat"
                                required
                                maxLength={100}
                            />
                            <TextField
                                form={form}
                                name="serial_number"
                                label="Serial number"
                                maxLength={100}
                            />
                            <TextField
                                form={form}
                                name="device_location"
                                label="Lokasi alat"
                                maxLength={120}
                            />
                            <SelectField
                                form={form}
                                name="details.equipment_status"
                                label="Status alat"
                                options={options.equipment_status}
                                clearable
                            />
                        </SimpleGrid>
                        <Checkbox.Group
                            mt="md"
                            label="Jenis pekerjaan"
                            value={form.data.details.job_info}
                            onChange={(v) =>
                                form.setData(
                                    'details.job_info' as never,
                                    v as never,
                                )
                            }
                            error={jobErr}
                        >
                            <SimpleGrid cols={{ base: 2, sm: 4 }} mt={6}>
                                {Object.entries(options.job_types).map(
                                    ([value, label]) => (
                                        <Checkbox
                                            key={value}
                                            value={value}
                                            label={label}
                                        />
                                    ),
                                )}
                            </SimpleGrid>
                        </Checkbox.Group>
                        <Stack mt="md" gap="sm">
                            <TextField
                                form={form}
                                name="details.job_other_note"
                                label="Catatan jenis lain"
                            />
                            <TextareaField
                                form={form}
                                name="complaint"
                                label="Keluhan"
                                required
                                minRows={3}
                            />
                        </Stack>
                    </Section>
                ) : (
                    // Teknisi sudah tahu data permintaan; lipat supaya isian hasil kerja langsung terlihat di layar HP.
                    report && (
                        <Paper mb="md" p="md">
                            <details>
                                <summary className="cursor-pointer font-semibold">
                                    Permintaan servis
                                </summary>
                                <div className="mt-3">
                                    <KeyValue
                                        columns={3}
                                        items={[
                                            {
                                                label: 'Pelanggan / RS',
                                                value: report.customer_name,
                                            },
                                            {
                                                label: 'Kontak',
                                                value: report.details
                                                    .customer_person,
                                            },
                                            {
                                                label: 'Telepon',
                                                value: report.customer_phone,
                                            },
                                            {
                                                label: 'Alamat',
                                                value: report.customer_address,
                                            },
                                            {
                                                label: 'Alat',
                                                value: report.device_name,
                                            },
                                            {
                                                label: 'Serial number',
                                                value: report.serial_number,
                                            },
                                            {
                                                label: 'Lokasi alat',
                                                value: report.device_location,
                                            },
                                            {
                                                label: 'Tanggal dispatch',
                                                value: formatDate(
                                                    report.opened_at,
                                                    { time: true },
                                                ),
                                            },
                                            {
                                                label: 'Keluhan',
                                                value: report.complaint,
                                                wide: true,
                                            },
                                        ]}
                                    />
                                </div>
                            </details>
                        </Paper>
                    )
                )}

                {!creating && report && (
                    <>
                        <Section title="Hasil pekerjaan">
                            <Stack gap="md">
                                <LinesField
                                    form={form}
                                    name="details.device_rows"
                                    label="Alat yang dikerjakan"
                                    addLabel="Tambah alat"
                                    newLine={() => ({
                                        description: '',
                                        serial_no: '',
                                        sw_version: '',
                                        location: '',
                                        work_start: '',
                                        work_finish: '',
                                    })}
                                    columns={[
                                        {
                                            key: 'description',
                                            label: 'Deskripsi',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('description')}
                                                    aria-label="Deskripsi"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'serial_no',
                                            label: 'Serial number',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('serial_no')}
                                                    aria-label="Serial number"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'sw_version',
                                            label: 'Versi SW',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('sw_version')}
                                                    aria-label="Versi SW"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'location',
                                            label: 'Lokasi',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('location')}
                                                    aria-label="Lokasi"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'work_start',
                                            label: 'Mulai',
                                            width: 110,
                                            render: (c) => (
                                                <TimeField
                                                    form={form}
                                                    name={c.path('work_start')}
                                                    ariaLabel="Mulai"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'work_finish',
                                            label: 'Selesai',
                                            width: 110,
                                            render: (c) => (
                                                <TimeField
                                                    form={form}
                                                    name={c.path('work_finish')}
                                                    ariaLabel="Selesai"
                                                />
                                            ),
                                        },
                                    ]}
                                />
                                <LinesField
                                    form={form}
                                    name="details.tools"
                                    label="Alat bantu"
                                    addLabel="Tambah alat bantu"
                                    newLine={() => ({
                                        code: '',
                                        description: '',
                                        usable_limit: '',
                                    })}
                                    columns={[
                                        {
                                            key: 'code',
                                            label: 'Kode',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('code')}
                                                    aria-label="Kode"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'description',
                                            label: 'Deskripsi',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('description')}
                                                    aria-label="Deskripsi"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'usable_limit',
                                            label: 'Batas pakai',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path(
                                                        'usable_limit',
                                                    )}
                                                    aria-label="Batas pakai"
                                                />
                                            ),
                                        },
                                    ]}
                                />
                                <LinesField
                                    form={form}
                                    name="details.spareparts"
                                    label="Sparepart"
                                    addLabel="Tambah sparepart"
                                    newLine={() => ({
                                        qty: '',
                                        part_no: '',
                                        description: '',
                                        status: '',
                                    })}
                                    columns={[
                                        {
                                            key: 'qty',
                                            label: 'Qty',
                                            width: 90,
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('qty')}
                                                    aria-label="Qty"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'part_no',
                                            label: 'No. part',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('part_no')}
                                                    aria-label="No. part"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'description',
                                            label: 'Deskripsi',
                                            render: (c) => (
                                                <TextField
                                                    form={form}
                                                    name={c.path('description')}
                                                    aria-label="Deskripsi"
                                                />
                                            ),
                                        },
                                        {
                                            key: 'status',
                                            label: 'Status',
                                            width: 170,
                                            render: (c) => (
                                                <SelectField
                                                    form={form}
                                                    name={c.path('status')}
                                                    aria-label="Status"
                                                    options={{
                                                        Implemented:
                                                            'Implemented',
                                                        Recommendation:
                                                            'Recommendation',
                                                    }}
                                                    clearable
                                                />
                                            ),
                                        },
                                    ]}
                                />
                                <TextareaField
                                    form={form}
                                    name="details.service_description"
                                    label="Uraian servis"
                                    minRows={4}
                                />
                                <TextareaField
                                    form={form}
                                    name="action_taken"
                                    label="Tindakan"
                                    minRows={3}
                                />
                                <TextareaField
                                    form={form}
                                    name="details.conclusion"
                                    label="Kesimpulan"
                                    minRows={3}
                                />
                                <TextareaField
                                    form={form}
                                    name="details.recommendation"
                                    label="Rekomendasi"
                                    minRows={3}
                                />
                                <TextareaField
                                    form={form}
                                    name="details.changed_note"
                                    label="Catatan perubahan"
                                    minRows={2}
                                />
                            </Stack>
                        </Section>

                        <Section title="Waktu">
                            <SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }}>
                                <DateField
                                    form={form}
                                    name="details.travel_start"
                                    label="Berangkat"
                                    time
                                />
                                <DateField
                                    form={form}
                                    name="details.travel_finish"
                                    label="Tiba"
                                    time
                                />
                                <DateField
                                    form={form}
                                    name="details.waiting_start"
                                    label="Mulai menunggu"
                                    time
                                />
                                <DateField
                                    form={form}
                                    name="details.waiting_finish"
                                    label="Selesai menunggu"
                                    time
                                />
                                <DateField
                                    form={form}
                                    name="details.return_start"
                                    label="Mulai pulang"
                                    time
                                />
                                <DateField
                                    form={form}
                                    name="details.return_finish"
                                    label="Tiba kembali"
                                    time
                                />
                            </SimpleGrid>
                        </Section>

                        <MediaSection report={report} />

                        <Section title="Pengesahan">
                            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                                <TextField
                                    form={form}
                                    name="details.carried_by"
                                    label="Dikerjakan oleh (engineer)"
                                />
                                <TextField
                                    form={form}
                                    name="details.approved_by"
                                    label="Disetujui oleh (pelanggan)"
                                />
                                <DateField
                                    form={form}
                                    name="details.carried_date"
                                    label="Tanggal engineer"
                                />
                                <DateField
                                    form={form}
                                    name="details.approved_date"
                                    label="Tanggal pelanggan"
                                />
                                <SignaturePad
                                    label="Tanda tangan engineer"
                                    value={form.data.details.carried_signature}
                                    onChange={(v) =>
                                        form.setData(
                                            'details.carried_signature' as never,
                                            v as never,
                                        )
                                    }
                                    error={
                                        form.errors['details.carried_signature']
                                    }
                                />
                                <SignaturePad
                                    label="Tanda tangan pelanggan"
                                    value={form.data.details.approved_signature}
                                    onChange={(v) =>
                                        form.setData(
                                            'details.approved_signature' as never,
                                            v as never,
                                        )
                                    }
                                    error={
                                        form.errors[
                                            'details.approved_signature'
                                        ]
                                    }
                                />
                            </SimpleGrid>
                        </Section>
                    </>
                )}

                <Group justify="flex-end" mb="md">
                    <Button
                        component={Link}
                        href={report ? report.urls.show : urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        {creating ? 'Buat laporan' : 'Simpan'}
                    </Button>
                </Group>

                {report && <LogsSection logs={report.logs} />}
            </form>
        </>
    );
}
