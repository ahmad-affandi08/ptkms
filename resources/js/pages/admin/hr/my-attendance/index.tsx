import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Group,
    Paper,
    SimpleGrid,
    Text,
    TextInput,
} from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { useEffect, useState } from 'react';
import { DateText, Icon, PageHeader, Section } from '@/admin/components';

type Today = {
    in: string | null;
    out: string | null;
    late_minutes: number;
    early_leave_minutes: number;
    work_minutes: number;
} | null;

type Recent = {
    id: number;
    date: string;
    in: string | null;
    out: string | null;
    late_minutes: number;
    mode: string;
};

const hm = (m: number) => (m ? `${Math.floor(m / 60)}j ${m % 60}m` : '-');

/** Jam berjalan menurut zona kerja; titik awalnya jam server, bukan jam ponsel. */
function useServerClock(nowIso: string, timezone: string) {
    const [, setTick] = useState(0);

    useEffect(() => {
        const id = setInterval(() => setTick((n) => n + 1), 10000);

        return () => clearInterval(id);
    }, []);

    const [offset] = useState(() => new Date(nowIso).getTime() - Date.now());
    const at = new Date(Date.now() + offset);
    const fmt = (o: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat('id-ID', { timeZone: timezone, ...o }).format(
            at,
        );

    return {
        time: fmt({
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        }).replace('.', ':'),
        date: fmt({
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }),
    };
}

export default function MyAttendance({
    now,
    timezone,
    schedule,
    employee,
    today,
    noLocation,
    selfie,
    leaveBalance,
    recent,
    urls,
}: {
    now: string;
    timezone: string;
    schedule: string | null;
    employee: {
        name: string;
        mode: string;
        location: string | null;
        radius_m: number | null;
    };
    today: Today;
    noLocation: boolean;
    selfie: boolean;
    leaveBalance: number | null;
    recent: Recent[];
    urls: Record<
        | 'clock_in'
        | 'clock_out'
        | 'leave'
        | 'overtime'
        | 'correction'
        | 'leave_list'
        | 'overtime_list'
        | 'correction_list',
        string
    >;
}) {
    const clock = useServerClock(now, timezone);
    const form = useForm({
        latitude: '',
        longitude: '',
        accuracy: '',
        photo: null as File | null,
        note: '',
    });
    const [locating, setLocating] = useState(false);
    const state = !today?.in ? 'in' : !today.out ? 'out' : 'done';

    // Lokasi dibaca dari GPS peramban saat tombol ditekan; server yang menilai radius dan akurasinya.
    const punch = () => {
        if (!navigator.geolocation) {
            notifications.show({
                color: 'red',
                title: 'Absen gagal',
                message: 'Peramban ini tidak mendukung lokasi.',
            });

            return;
        }

        setLocating(true);
        navigator.geolocation.getCurrentPosition(
            (p) => {
                setLocating(false);
                form.transform((d) => ({
                    ...d,
                    latitude: p.coords.latitude,
                    longitude: p.coords.longitude,
                    accuracy: Math.round(p.coords.accuracy),
                }));
                form.post(state === 'in' ? urls.clock_in : urls.clock_out, {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => form.reset('photo', 'note'),
                });
            },
            (e) => {
                setLocating(false);
                notifications.show({
                    color: 'red',
                    title: 'Lokasi tidak bisa dibaca',
                    message: `${e.message}. Izinkan akses lokasi untuk situs ini.`,
                });
            },
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
        );
    };

    return (
        <>
            <Head title="Absen Saya" />
            <div className="mx-auto max-w-lg">
                <PageHeader title="Absen Saya" description={employee.name} />

                <Paper p="md" mb="md" radius="md">
                    <div className="text-center">
                        <Text size="sm" c="dimmed">
                            {clock.date}
                        </Text>
                        <Text
                            fz={44}
                            fw={700}
                            lh={1.1}
                            className="tnum"
                            aria-live="off"
                        >
                            {clock.time}
                        </Text>
                        <Text size="xs" c="dimmed">
                            Jadwal {schedule ?? 'belum diatur'}
                            {employee.location && ` · ${employee.location}`}
                        </Text>
                    </div>

                    <SimpleGrid cols={3} my="md" className="text-center">
                        <div>
                            <Text size="xs" c="dimmed">
                                Masuk
                            </Text>
                            <Text fw={600}>{today?.in ?? '-'}</Text>
                            {!!today?.late_minutes && (
                                <Text size="xs" c="red.7">
                                    terlambat {today.late_minutes} mnt
                                </Text>
                            )}
                        </div>
                        <div>
                            <Text size="xs" c="dimmed">
                                Pulang
                            </Text>
                            <Text fw={600}>{today?.out ?? '-'}</Text>
                            {!!today?.early_leave_minutes && (
                                <Text size="xs" c="orange.8">
                                    lebih cepat {today.early_leave_minutes} mnt
                                </Text>
                            )}
                        </div>
                        <div>
                            <Text size="xs" c="dimmed">
                                Jam kerja
                            </Text>
                            <Text fw={600}>{hm(today?.work_minutes ?? 0)}</Text>
                        </div>
                    </SimpleGrid>

                    {noLocation ? (
                        <Alert color="red">
                            Lokasi kerja Anda belum diatur oleh SDM, jadi absen
                            belum bisa dipakai.
                        </Alert>
                    ) : state === 'done' ? (
                        <Text ta="center" c="green.8" fw={600}>
                            Absen hari ini selesai. Terima kasih.
                        </Text>
                    ) : (
                        <div className="grid gap-3">
                            {selfie && (
                                <div>
                                    <Text size="sm" fw={500} mb={4}>
                                        Foto selfie
                                    </Text>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        capture="user"
                                        aria-label="Foto selfie"
                                        className="w-full text-sm"
                                        onChange={(e) =>
                                            form.setData(
                                                'photo',
                                                e.currentTarget.files?.[0] ??
                                                    null,
                                            )
                                        }
                                    />
                                    {form.errors.photo && (
                                        <Text size="xs" c="red.7" mt={4}>
                                            {form.errors.photo}
                                        </Text>
                                    )}
                                </div>
                            )}
                            {state === 'in' && employee.mode === 'field' && (
                                <TextInput
                                    label="Catatan (mis. lokasi dinas / nama rumah sakit)"
                                    maxLength={200}
                                    value={form.data.note}
                                    onChange={(e) =>
                                        form.setData(
                                            'note',
                                            e.currentTarget.value,
                                        )
                                    }
                                    error={form.errors.note}
                                />
                            )}
                            <Button
                                size="xl"
                                fullWidth
                                loading={locating || form.processing}
                                loaderProps={{ type: 'dots' }}
                                onClick={punch}
                                leftSection={
                                    <Icon name="fingerprint" size={22} />
                                }
                            >
                                {locating
                                    ? 'Membaca lokasi…'
                                    : state === 'in'
                                      ? 'Absen Masuk'
                                      : 'Absen Pulang'}
                            </Button>
                            <Text size="xs" c="dimmed" ta="center">
                                {employee.mode === 'office'
                                    ? `Absen hanya bisa dalam radius ${employee.radius_m} m dari ${employee.location}.`
                                    : 'Lokasi Anda dicatat saat absen.'}
                            </Text>
                        </div>
                    )}
                </Paper>

                <Section title="Pengajuan">
                    <Group gap="xs">
                        <Button
                            component={Link}
                            href={urls.leave}
                            variant="default"
                            size="sm"
                        >
                            Ajukan cuti / izin
                        </Button>
                        <Button
                            component={Link}
                            href={urls.overtime}
                            variant="default"
                            size="sm"
                        >
                            Ajukan lembur
                        </Button>
                        <Button
                            component={Link}
                            href={urls.correction}
                            variant="default"
                            size="sm"
                        >
                            Ajukan koreksi absen
                        </Button>
                    </Group>
                    {leaveBalance !== null && (
                        <Text size="sm" c="dimmed" mt="sm">
                            Saldo cuti tahunan tersedia: {leaveBalance} hari.
                        </Text>
                    )}
                </Section>

                <Section title="14 hari terakhir" flush>
                    {recent.length === 0 ? (
                        <Text size="sm" c="dimmed" p="md">
                            Belum ada absensi.
                        </Text>
                    ) : (
                        <ul className="m-0 list-none p-0">
                            {recent.map((r) => (
                                <li
                                    key={r.id}
                                    className="flex justify-between gap-3 border-b border-stone-100 px-4 py-2 text-sm last:border-b-0"
                                >
                                    <DateText value={r.date} />
                                    <span>
                                        {r.in ?? '-'} – {r.out ?? '-'}
                                        {r.late_minutes > 0 && (
                                            <span className="text-red-700">
                                                {' '}
                                                · telat {r.late_minutes}m
                                            </span>
                                        )}
                                        {r.mode === 'field' && (
                                            <span className="text-stone-500">
                                                {' '}
                                                · lapangan
                                            </span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>
        </>
    );
}
