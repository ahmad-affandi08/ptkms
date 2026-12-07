import { Head } from '@inertiajs/react';
import { SimpleGrid, Text } from '@mantine/core';
import { DateText, KeyValue, PageHeader, Section } from '@/admin/components';

type Side = {
    label: string;
    at: string | null;
    accuracy: number | null;
    distance: number | null;
    map: string | null;
    photo: string | null;
};

type Attendance = {
    id: number;
    employee: string;
    date: string;
    timezone: string;
    mode_label: string;
    source_label: string;
    scheduled: string | null;
    late_minutes: number;
    early_leave_minutes: number;
    work_minutes: number;
    note: string | null;
    in: Side;
    out: Side;
};

function SideCard({ side, timezone }: { side: Side; timezone: string }) {
    return (
        <Section title={side.label}>
            <Text size="sm">
                <strong>{side.at ?? 'belum'}</strong> ({timezone})
            </Text>
            {side.at && (
                <>
                    <Text size="sm" c="dimmed" mt={4}>
                        Akurasi GPS ±{side.accuracy ?? '?'} m
                        {side.distance !== null &&
                            ` · ${side.distance} m dari lokasi kerja`}
                        {side.map && (
                            <>
                                {' · '}
                                <a
                                    href={side.map}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline"
                                >
                                    Lihat di peta
                                </a>
                            </>
                        )}
                    </Text>
                    {side.photo && (
                        <img
                            src={side.photo}
                            alt={`Selfie ${side.label}`}
                            className="mt-3 max-h-56 rounded-lg"
                        />
                    )}
                </>
            )}
        </Section>
    );
}

export default function AttendanceShow({
    attendance: a,
    urls,
}: {
    attendance: Attendance;
    urls: { index: string };
}) {
    const hm = (m: number) => (m ? `${Math.floor(m / 60)}j ${m % 60}m` : null);

    return (
        <>
            <Head title={`Absensi ${a.employee}`} />
            <PageHeader
                title={a.employee}
                description="Detail absensi"
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Riwayat Absensi', url: urls.index },
                    { label: a.employee },
                ]}
            />
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Tanggal',
                            value: <DateText value={a.date} long />,
                        },
                        { label: 'Jadwal', value: a.scheduled },
                        { label: 'Jam kerja', value: hm(a.work_minutes) },
                        {
                            label: 'Terlambat',
                            value: a.late_minutes
                                ? `${a.late_minutes} menit`
                                : null,
                        },
                        {
                            label: 'Pulang lebih cepat',
                            value: a.early_leave_minutes
                                ? `${a.early_leave_minutes} menit`
                                : null,
                        },
                        { label: 'Tipe', value: a.mode_label },
                        { label: 'Sumber', value: a.source_label },
                        { label: 'Catatan', value: a.note, wide: true },
                    ]}
                />
            </Section>
            <SimpleGrid cols={{ base: 1, md: 2 }}>
                <SideCard side={a.in} timezone={a.timezone} />
                <SideCard side={a.out} timezone={a.timezone} />
            </SimpleGrid>
        </>
    );
}
