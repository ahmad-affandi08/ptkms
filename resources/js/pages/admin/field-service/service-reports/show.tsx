import { Head, Link } from '@inertiajs/react';
import { Button, Table, Text } from '@mantine/core';
import {
    DateText,
    KeyValue,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { LogsSection } from '../parts/LogsSection';
import { ReportActions } from '../parts/ReportActions';
import { MEDIA_SECTIONS, REPORT_STATUS } from '../parts/types';
import type { ReportDetail, ReportOptions } from '../parts/types';

/** Nilai detail dari server berupa teks atau angka; objek tidak pernah dikirim, jadi yang lain dianggap kosong. */
const str = (v: unknown): string =>
    typeof v === 'string' || typeof v === 'number' ? String(v) : '';
const text = (v: unknown) => (str(v) === '' ? null : str(v));
const dt = (v: unknown) => (str(v) ? <DateText value={str(v)} time /> : null);
const day = (v: unknown) =>
    str(v) ? <DateText value={str(v).slice(0, 10)} /> : null;
const pre = (v: unknown) =>
    text(v) ? <span className="whitespace-pre-line">{text(v)}</span> : null;

function Rows({
    rows,
    cols,
}: {
    rows: Record<string, string>[];
    cols: [string, string][];
}) {
    if (!rows.length)
        return (
            <Text size="sm" c="dimmed">
                -
            </Text>
        );

    return (
        <Table.ScrollContainer minWidth={420}>
            <Table verticalSpacing="xs">
                <Table.Thead>
                    <Table.Tr>
                        {cols.map(([, label]) => (
                            <Table.Th key={label}>{label}</Table.Th>
                        ))}
                    </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                    {rows.map((r, i) => (
                        <Table.Tr key={i}>
                            {cols.map(([key]) => (
                                <Table.Td key={key}>{r[key] || '-'}</Table.Td>
                            ))}
                        </Table.Tr>
                    ))}
                </Table.Tbody>
            </Table>
        </Table.ScrollContainer>
    );
}

export default function Show({
    report: r,
    technicians,
    options,
}: {
    report: ReportDetail;
    technicians: Record<string, string>;
    options: ReportOptions;
}) {
    const d = r.details;
    const jobs = ((d.job_info ?? []) as string[])
        .map((k) => options.job_types[k] ?? k)
        .join(', ');
    const photos = MEDIA_SECTIONS.filter((s) => r.media[s.key].length > 0);

    return (
        <>
            <Head title={`Laporan ${r.dispatch_no}`} />
            <PageHeader
                title={`Laporan ${r.dispatch_no}`}
                description={
                    <StatusBadge value={r.status} map={REPORT_STATUS} />
                }
                breadcrumbs={[
                    { label: 'Servis' },
                    { label: 'Laporan Servis', url: r.urls.index },
                    { label: r.dispatch_no },
                ]}
                actions={
                    <div className="flex flex-wrap gap-2">
                        {r.can.edit && (
                            <Button component={Link} href={r.urls.edit}>
                                Isi / ubah laporan
                            </Button>
                        )}
                        {r.quotation_url && (
                            <Button
                                component={Link}
                                href={r.quotation_url}
                                variant="default"
                            >
                                Buat penawaran
                            </Button>
                        )}
                        {r.inquiry_url && (
                            <Button
                                component={Link}
                                href={r.inquiry_url}
                                variant="default"
                            >
                                Permintaan asal
                            </Button>
                        )}
                        <ReportActions report={r} technicians={technicians} />
                    </div>
                }
            />

            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={r.status}
                                    map={REPORT_STATUS}
                                />
                            ),
                        },
                        { label: 'Tanggal dispatch', value: dt(r.opened_at) },
                        { label: 'Selesai pada', value: dt(r.completed_at) },
                        {
                            label: 'Teknisi',
                            value: r.technician ?? 'Belum ditugaskan',
                        },
                        { label: 'FSE Name', value: text(d.fse_name) },
                        { label: 'Dibuat oleh', value: r.creator },
                    ]}
                />
            </Section>

            <Section title="Permintaan servis">
                <KeyValue
                    columns={3}
                    items={[
                        { label: 'Pelanggan / RS', value: r.customer_name },
                        {
                            label: 'Nama kontak',
                            value: text(d.customer_person),
                        },
                        {
                            label: 'Departemen / unit',
                            value: text(d.department),
                        },
                        { label: 'Telepon', value: r.customer_phone },
                        { label: 'Email', value: text(d.email) },
                        { label: 'Alamat', value: r.customer_address },
                        { label: 'Alat', value: r.device_name },
                        { label: 'Serial number', value: r.serial_number },
                        { label: 'Lokasi alat', value: r.device_location },
                        {
                            label: 'Status alat',
                            value: text(d.equipment_status),
                        },
                        { label: 'Notif Open', value: day(d.notif_open) },
                        {
                            label: 'Jenis pekerjaan',
                            value:
                                [jobs, text(d.job_other_note)]
                                    .filter(Boolean)
                                    .join(' · ') || null,
                        },
                        {
                            label: 'Keluhan',
                            value: pre(r.complaint),
                            wide: true,
                        },
                    ]}
                />
            </Section>

            <Section title="Hasil pekerjaan">
                <div className="grid gap-4">
                    <div>
                        <Text fw={600} size="sm" mb={4}>
                            Alat yang dikerjakan
                        </Text>
                        <Rows
                            rows={d.device_rows ?? []}
                            cols={[
                                ['description', 'Deskripsi'],
                                ['serial_no', 'Serial number'],
                                ['sw_version', 'Versi SW'],
                                ['location', 'Lokasi'],
                                ['work_start', 'Mulai'],
                                ['work_finish', 'Selesai'],
                            ]}
                        />
                    </div>
                    <div>
                        <Text fw={600} size="sm" mb={4}>
                            Alat bantu
                        </Text>
                        <Rows
                            rows={d.tools ?? []}
                            cols={[
                                ['code', 'Kode'],
                                ['description', 'Deskripsi'],
                                ['usable_limit', 'Batas pakai'],
                            ]}
                        />
                    </div>
                    <div>
                        <Text fw={600} size="sm" mb={4}>
                            Sparepart
                        </Text>
                        <Rows
                            rows={d.spareparts ?? []}
                            cols={[
                                ['qty', 'Qty'],
                                ['part_no', 'No. part'],
                                ['description', 'Deskripsi'],
                                ['status', 'Status'],
                            ]}
                        />
                    </div>
                    <KeyValue
                        columns={1}
                        items={[
                            {
                                label: 'Uraian servis',
                                value: pre(d.service_description),
                            },
                            { label: 'Tindakan', value: pre(r.action_taken) },
                            { label: 'Kesimpulan', value: pre(d.conclusion) },
                            {
                                label: 'Rekomendasi',
                                value: pre(d.recommendation),
                            },
                            {
                                label: 'Catatan perubahan',
                                value: pre(d.changed_note),
                            },
                        ]}
                    />
                </div>
            </Section>

            <Section title="Waktu">
                <KeyValue
                    columns={3}
                    items={[
                        { label: 'Berangkat', value: dt(d.travel_start) },
                        { label: 'Tiba', value: dt(d.travel_finish) },
                        { label: 'Mulai menunggu', value: dt(d.waiting_start) },
                        {
                            label: 'Selesai menunggu',
                            value: dt(d.waiting_finish),
                        },
                        { label: 'Mulai pulang', value: dt(d.return_start) },
                        { label: 'Tiba kembali', value: dt(d.return_finish) },
                    ]}
                />
            </Section>

            <Section title="Foto & lampiran">
                {photos.length === 0 ? (
                    <Text size="sm" c="dimmed">
                        Belum ada foto atau lampiran.
                    </Text>
                ) : (
                    photos.map((s) => (
                        <div key={s.key} className="mb-4 last:mb-0">
                            <Text fw={600} size="sm" mb={6}>
                                {s.label}
                            </Text>
                            <div className="flex flex-wrap gap-2">
                                {r.media[s.key].map((m) => (
                                    <a
                                        key={m.id}
                                        href={m.url ?? undefined}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="block overflow-hidden rounded border border-stone-200 bg-stone-50"
                                    >
                                        {m.mime?.startsWith('image/') &&
                                        m.url ? (
                                            <img
                                                src={m.url}
                                                alt={m.name}
                                                loading="lazy"
                                                className="h-24 w-28 object-cover"
                                            />
                                        ) : (
                                            <span className="flex h-24 w-28 items-center justify-center p-1 text-center text-xs break-all text-stone-600">
                                                {m.name}
                                            </span>
                                        )}
                                    </a>
                                ))}
                            </div>
                        </div>
                    ))
                )}
            </Section>

            <Section title="Pengesahan">
                <KeyValue
                    columns={2}
                    items={[
                        {
                            label: 'Dikerjakan oleh (engineer)',
                            value: text(d.carried_by),
                        },
                        {
                            label: 'Disetujui oleh (pelanggan)',
                            value: text(d.approved_by),
                        },
                        {
                            label: 'Tanggal engineer',
                            value: day(d.carried_date),
                        },
                        {
                            label: 'Tanggal pelanggan',
                            value: day(d.approved_date),
                        },
                        {
                            label: 'Tanda tangan engineer',
                            value: d.carried_signature ? (
                                <img
                                    src={d.carried_signature}
                                    alt="Tanda tangan engineer"
                                    className="h-24 rounded border border-stone-200 bg-white"
                                />
                            ) : null,
                        },
                        {
                            label: 'Tanda tangan pelanggan',
                            value: d.approved_signature ? (
                                <img
                                    src={d.approved_signature}
                                    alt="Tanda tangan pelanggan"
                                    className="h-24 rounded border border-stone-200 bg-white"
                                />
                            ) : null,
                        },
                    ]}
                />
            </Section>

            <LogsSection logs={r.logs} />
        </>
    );
}
