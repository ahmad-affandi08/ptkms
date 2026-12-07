import { Head } from '@inertiajs/react';
import {
    DateText,
    KeyValue,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { Decisions, REQUEST_STATUS } from '../_parts/status';
import type { Decidable } from '../_parts/status';

type Leave = Decidable & {
    id: number;
    employee: string;
    type: string;
    period: string;
    days: number;
    half_day: string | null;
    reason: string | null;
    contact_phone: string | null;
    status: string;
    manager_note: string | null;
    manager_at: string | null;
    hr_note: string | null;
    hr_at: string | null;
    created_at: string | null;
    attachments: { id: number; name: string; size: number; url: string }[];
};

export default function LeaveShow({
    leave,
    urls,
}: {
    leave: Leave;
    urls: { index: string };
}) {
    return (
        <>
            <Head title={`Cuti ${leave.employee}`} />
            <PageHeader
                title={`${leave.type} · ${leave.employee}`}
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Cuti & Izin', url: urls.index },
                    { label: leave.employee },
                ]}
                actions={
                    <Decisions
                        row={leave}
                        iconOnly={false}
                        approveFields={[
                            { name: 'note', label: 'Catatan (opsional)' },
                        ]}
                    />
                }
            />
            <Section title="Pengajuan">
                <KeyValue
                    columns={3}
                    items={[
                        { label: 'Karyawan', value: leave.employee },
                        { label: 'Jenis', value: leave.type },
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={leave.status}
                                    map={REQUEST_STATUS}
                                />
                            ),
                        },
                        { label: 'Tanggal', value: leave.period },
                        { label: 'Jumlah hari', value: leave.days },
                        {
                            label: 'Setengah hari',
                            value:
                                leave.half_day === 'am'
                                    ? 'Pagi (kerja siang)'
                                    : leave.half_day === 'pm'
                                      ? 'Siang (kerja pagi)'
                                      : null,
                        },
                        { label: 'Alasan', value: leave.reason, wide: true },
                        {
                            label: 'Kontak saat cuti',
                            value: leave.contact_phone,
                        },
                        {
                            label: 'Diajukan',
                            value: <DateText value={leave.created_at} time />,
                        },
                    ]}
                />
            </Section>
            <Section title="Keputusan">
                <KeyValue
                    items={[
                        {
                            label: 'Atasan',
                            value: leave.manager_at ? (
                                <>
                                    Disetujui{' '}
                                    <DateText value={leave.manager_at} time />
                                    {leave.manager_note
                                        ? ` · ${leave.manager_note}`
                                        : ''}
                                </>
                            ) : null,
                        },
                        {
                            label: 'SDM',
                            value: leave.hr_at ? (
                                <>
                                    <DateText value={leave.hr_at} time />
                                    {leave.hr_note ? ` · ${leave.hr_note}` : ''}
                                </>
                            ) : null,
                        },
                    ]}
                />
            </Section>
            <Section title="Lampiran">
                {leave.attachments.length === 0 ? (
                    <span className="text-sm text-stone-500">
                        Tidak ada lampiran.
                    </span>
                ) : (
                    <ul className="m-0 grid list-none gap-1.5 p-0 text-sm">
                        {leave.attachments.map((a) => (
                            <li key={a.id}>
                                <a
                                    href={a.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline"
                                >
                                    {a.name}
                                </a>{' '}
                                <span className="text-stone-500">
                                    ({Math.max(1, Math.round(a.size / 1024))}{' '}
                                    KB)
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        </>
    );
}
