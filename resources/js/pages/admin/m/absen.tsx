import { Head, Link, router } from '@inertiajs/react';
import {
    IconCamera,
    IconCheck,
    IconChevronRight,
    IconLogin2,
    IconLogout2,
    IconMapPin,
} from '@tabler/icons-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
    Card,
    Chip,
    durasi,
    mobileLayout,
    Note,
    offsetMeters,
    Section,
    TextField,
    Tile,
    tglPendek,
    Title,
    useGeo,
    useServerClock,
} from '@/admin/mobile';
import type { GeoState } from '@/admin/mobile';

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
type Point = {
    name: string;
    latitude: number;
    longitude: number;
    radius_m: number;
} | null;

const meters = (m: number) =>
    m >= 1000
        ? `${(m / 1000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} km`
        : `${Math.round(m)} m`;

/** Letak pengguna terhadap lingkaran radius kantor, digambar dari GPS sebenarnya (tanpa peta; hanya jarak dan arah). */
function Proximity({
    point,
    geo,
    distance,
    dx,
    dy,
}: {
    point: Point;
    geo: GeoState;
    distance: number | null;
    dx: number;
    dy: number;
}) {
    const W = 360;
    const H = 214;
    const R = 66;
    const scale = point ? R / point.radius_m : 1;
    const ux = dx * scale;
    const uy = -dy * scale;
    // Di luar bingkai: titik pengguna ditempel di tepi, searah posisinya.
    const k = Math.min(
        1,
        (W / 2 - 22) / Math.max(Math.abs(ux), 1),
        (H / 2 - 22) / Math.max(Math.abs(uy), 1),
    );
    const px = W / 2 + ux * k;
    const py = H / 2 + uy * k;
    const inside = point && distance !== null && distance <= point.radius_m;
    const hasUser = geo.status === 'ok' && (point ? distance !== null : true);

    return (
        <div
            style={{
                borderRadius: 28,
                overflow: 'hidden',
                background: '#ebe7e1',
                position: 'relative',
                boxShadow: '0 14px 30px -18px rgba(28,25,23,.4)',
            }}
        >
            <svg
                viewBox={`0 0 ${W} ${H}`}
                width="100%"
                style={{ display: 'block' }}
                role="img"
                aria-label={
                    point ? `Posisi Anda terhadap ${point.name}` : 'Posisi Anda'
                }
            >
                <defs>
                    <pattern
                        id="grid"
                        width="36"
                        height="36"
                        patternUnits="userSpaceOnUse"
                    >
                        <path
                            d="M36 0H0V36"
                            fill="none"
                            stroke="#dfd9d0"
                            strokeWidth="1"
                        />
                    </pattern>
                </defs>
                <rect width={W} height={H} fill="#ebe7e1" />
                <rect width={W} height={H} fill="url(#grid)" />
                <g stroke="#fff" strokeWidth="14" fill="none" opacity=".9">
                    <path d={`M-10 ${H * 0.72}H${W + 10}`} />
                    <path d={`M${W * 0.22} -10V${H + 10}`} />
                    <path d={`M${W * 0.78} -10V${H + 10}`} strokeWidth="8" />
                </g>
                {point && (
                    <>
                        <circle
                            cx={W / 2}
                            cy={H / 2}
                            r={R}
                            fill="rgba(184,51,54,.13)"
                            stroke="#b83336"
                            strokeWidth="2"
                            strokeDasharray="7 6"
                        />
                        <circle cx={W / 2} cy={H / 2} r="9" fill="#fff" />
                        <circle cx={W / 2} cy={H / 2} r="6" fill="#b83336" />
                    </>
                )}
                {hasUser && (
                    <>
                        <circle
                            cx={point ? px : W / 2}
                            cy={point ? py : H / 2}
                            r={Math.min(
                                40,
                                Math.max(14, (geo.accuracy ?? 10) * scale),
                            )}
                            fill="rgba(47,111,181,.16)"
                        />
                        <circle
                            cx={point ? px : W / 2}
                            cy={point ? py : H / 2}
                            r="9"
                            fill={inside || !point ? '#2f6fb5' : '#c27a0a'}
                            stroke="#fff"
                            strokeWidth="3.5"
                        />
                    </>
                )}
            </svg>
            {point && (
                <div
                    className="m-chip"
                    style={{
                        position: 'absolute',
                        left: 12,
                        top: 12,
                        background: '#1c1917',
                        color: '#fff',
                    }}
                >
                    {point.name}
                </div>
            )}
            <div style={{ position: 'absolute', right: 12, top: 12 }}>
                {geo.status === 'seeking' && <Chip>Mencari GPS…</Chip>}
                {geo.status === 'ok' && (
                    <Chip
                        tone={(geo.accuracy ?? 999) <= 50 ? 'green' : 'amber'}
                    >
                        GPS ±{geo.accuracy} m
                    </Chip>
                )}
                {geo.status === 'denied' && (
                    <Chip tone="red">Izin lokasi ditolak</Chip>
                )}
                {(geo.status === 'unsupported' || geo.status === 'error') && (
                    <Chip tone="red">GPS tidak tersedia</Chip>
                )}
            </div>
        </div>
    );
}

export default function Absen({
    now,
    timezone,
    schedule,
    employee,
    today,
    noLocation,
    selfie,
    recent,
    point,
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
    recent: Recent[];
    point: Point;
    urls: { clock_in: string; clock_out: string; correction: string };
}) {
    const clock = useServerClock(now, timezone);
    const state = !today?.in ? 'in' : !today.out ? 'out' : 'done';
    const geo = useGeo(!noLocation && state !== 'done');
    const [busy, setBusy] = useState(false);
    const [photo, setPhoto] = useState<File | null>(null);
    const [note, setNote] = useState('');
    const [error, setError] = useState<string | null>(null);
    const fileRef = useRef<HTMLInputElement>(null);
    const preview = useMemo(
        () => (photo ? URL.createObjectURL(photo) : null),
        [photo],
    );

    useEffect(
        () => () => void (preview && URL.revokeObjectURL(preview)),
        [preview],
    );

    const off =
        point && geo.latitude !== null && geo.longitude !== null
            ? offsetMeters(point, {
                  latitude: geo.latitude,
                  longitude: geo.longitude,
              })
            : null;
    const inside = point && off ? off.distance <= point.radius_m : null;

    // Lokasi dibaca ulang saat tombol ditekan (bukan memakai bacaan lama); server yang menilai radius, akurasi, dan selfie.
    const submit = (file: File | null) => {
        setError(null);

        if (!('geolocation' in navigator)) {
            setError('Peramban ini tidak mendukung lokasi.');

            return;
        }

        setBusy(true);
        navigator.geolocation.getCurrentPosition(
            (p) => {
                router.post(
                    state === 'in' ? urls.clock_in : urls.clock_out,
                    {
                        latitude: p.coords.latitude,
                        longitude: p.coords.longitude,
                        accuracy: Math.round(p.coords.accuracy),
                        photo: file,
                        note: state === 'in' ? note : '',
                    },
                    {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () => {
                            setPhoto(null);
                            setNote('');
                        },
                        onError: (e) =>
                            setError(Object.values(e)[0] ?? 'Absen gagal.'),
                        onFinish: () => setBusy(false),
                    },
                );
            },
            (e) => {
                setBusy(false);
                setError(
                    e.code === 1
                        ? 'Izin lokasi ditolak. Izinkan lokasi untuk situs ini di pengaturan peramban.'
                        : 'Lokasi tidak bisa dibaca. Coba lagi di tempat terbuka.',
                );
            },
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
        );
    };

    const press = () => {
        if (busy) {
            return;
        }

        if (selfie && !photo) {
            fileRef.current?.click();

            return;
        }

        submit(photo);
    };

    return (
        <>
            <Head title="Absen" />
            <Title
                title="Absen"
                subtitle={`${clock.date}${schedule ? ` · jadwal ${schedule}` : ''}`}
            />
            <div className="m-mt14" style={{ marginTop: 14 }}>
                {!noLocation && (
                    <Proximity
                        point={point}
                        geo={geo}
                        distance={off?.distance ?? null}
                        dx={off?.dx ?? 0}
                        dy={off?.dy ?? 0}
                    />
                )}
            </div>

            {noLocation ? (
                <div className="m-mt16">
                    <Note tone="red" icon={IconMapPin}>
                        Lokasi kerja Anda belum diatur oleh SDM, jadi absen
                        belum bisa dipakai.
                    </Note>
                </div>
            ) : (
                <>
                    <div className="m-col m-center" style={{ marginTop: 18 }}>
                        <div
                            className="m-num"
                            style={{ fontSize: 46, lineHeight: 1 }}
                        >
                            {clock.time}
                        </div>
                        <div className="m-s m-mt6">
                            {state === 'done'
                                ? 'Absen hari ini selesai. Terima kasih.'
                                : state === 'in'
                                  ? 'Ketuk tombol untuk absen masuk'
                                  : 'Ketuk tombol untuk absen pulang'}
                        </div>
                    </div>

                    {state !== 'done' ? (
                        <div
                            style={{
                                display: 'flex',
                                justifyContent: 'center',
                                margin: '30px 0 22px',
                            }}
                        >
                            <button
                                type="button"
                                onClick={press}
                                disabled={busy}
                                aria-label={
                                    state === 'in'
                                        ? 'Absen masuk'
                                        : 'Absen pulang'
                                }
                                className="m-pulse"
                                style={{
                                    position: 'relative',
                                    width: 148,
                                    height: 148,
                                    borderRadius: '50%',
                                    background:
                                        'linear-gradient(160deg,#c93f42,#a02e31)',
                                    color: '#fff',
                                    boxShadow:
                                        '0 0 0 9px #fff, 0 20px 36px -10px rgba(184,51,54,.8)',
                                    display: 'flex',
                                    flexDirection: 'column',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    gap: 6,
                                }}
                            >
                                {busy ? (
                                    <span
                                        className="m-spin"
                                        style={{ width: 34, height: 34 }}
                                    />
                                ) : state === 'in' ? (
                                    <IconLogin2 size={38} stroke={2} />
                                ) : (
                                    <IconLogout2 size={38} stroke={2} />
                                )}
                                <span style={{ fontSize: 20, fontWeight: 600 }}>
                                    {busy
                                        ? 'Mencatat…'
                                        : state === 'in'
                                          ? 'Masuk'
                                          : 'Pulang'}
                                </span>
                            </button>
                        </div>
                    ) : (
                        <div
                            style={{
                                display: 'flex',
                                justifyContent: 'center',
                                margin: '26px 0 20px',
                            }}
                        >
                            <Tile icon={IconCheck} tone="green" large />
                        </div>
                    )}

                    <input
                        ref={fileRef}
                        type="file"
                        accept="image/*"
                        capture="user"
                        hidden
                        aria-label="Foto selfie"
                        onChange={(e) => {
                            const f = e.target.files?.[0] ?? null;
                            e.target.value = '';
                            setPhoto(f);
                            if (f) {
                                submit(f);
                            }
                        }}
                    />

                    {error && (
                        <div className="m-mb12" style={{ marginBottom: 12 }}>
                            <Note tone="red">{error}</Note>
                        </div>
                    )}

                    {state === 'in' && employee.mode === 'field' && (
                        <div style={{ marginBottom: 12 }}>
                            <TextField
                                label="Catatan lokasi (mis. nama rumah sakit)"
                                value={note}
                                onChange={setNote}
                                maxLength={200}
                            />
                        </div>
                    )}

                    {state !== 'done' && (
                        <div className="m-row m-gap10">
                            <Card className="m-grow" onClick={undefined}>
                                <div className="m-row m-gap10">
                                    <Tile
                                        icon={IconMapPin}
                                        tone={
                                            inside === null
                                                ? 'gray'
                                                : inside
                                                  ? 'green'
                                                  : 'amber'
                                        }
                                        size="sm"
                                    />
                                    <div className="m-grow">
                                        <div
                                            className="m-h3"
                                            style={{ fontSize: 15 }}
                                        >
                                            Lokasi
                                        </div>
                                        <div className="m-xs">
                                            {!point
                                                ? 'Dicatat saat absen'
                                                : off
                                                  ? inside
                                                      ? `Dalam radius, ${meters(off.distance)}`
                                                      : `Di luar radius, ${meters(off.distance)}`
                                                  : 'Menunggu GPS'}
                                        </div>
                                    </div>
                                </div>
                            </Card>
                            <Card className="m-grow">
                                <div className="m-row m-gap10">
                                    {preview ? (
                                        <img
                                            src={preview}
                                            alt="Selfie"
                                            style={{
                                                width: 38,
                                                height: 38,
                                                borderRadius: 13,
                                                objectFit: 'cover',
                                            }}
                                        />
                                    ) : (
                                        <Tile
                                            icon={IconCamera}
                                            tone={selfie ? 'red' : 'gray'}
                                            size="sm"
                                        />
                                    )}
                                    <div className="m-grow">
                                        <div
                                            className="m-h3"
                                            style={{ fontSize: 15 }}
                                        >
                                            Selfie
                                        </div>
                                        <div className="m-xs">
                                            {selfie
                                                ? photo
                                                    ? 'Siap dikirim'
                                                    : 'Saat absen'
                                                : 'Tidak wajib'}
                                        </div>
                                    </div>
                                </div>
                            </Card>
                        </div>
                    )}
                </>
            )}

            <div
                className="m-card m-stat m-mt12"
                style={{ padding: '14px 4px' }}
            >
                <div>
                    <span className="m-xs">Masuk</span>
                    <span className="m-num" style={{ fontSize: 23 }}>
                        {today?.in ?? '--:--'}
                    </span>
                    {!!today?.late_minutes && (
                        <span
                            className="m-xs"
                            style={{ color: 'var(--red-d)' }}
                        >
                            telat {today.late_minutes} mnt
                        </span>
                    )}
                </div>
                <div>
                    <span className="m-xs">Pulang</span>
                    <span className="m-num" style={{ fontSize: 23 }}>
                        {today?.out ?? '--:--'}
                    </span>
                    {!!today?.early_leave_minutes && (
                        <span className="m-xs" style={{ color: '#8a5200' }}>
                            cepat {today.early_leave_minutes} mnt
                        </span>
                    )}
                </div>
                <div>
                    <span className="m-xs">Jam kerja</span>
                    <span className="m-num" style={{ fontSize: 23 }}>
                        {durasi(today?.work_minutes)}
                    </span>
                </div>
            </div>

            <Section title="Riwayat">
                {recent.length === 0 ? (
                    <Card>
                        <div className="m-s">Belum ada absensi.</div>
                    </Card>
                ) : (
                    <Card flat>
                        {recent.slice(0, 7).map((r) => (
                            <div key={r.id} className="m-line">
                                <div className="m-grow">
                                    <div
                                        className="m-h3"
                                        style={{ fontSize: 15 }}
                                    >
                                        {tglPendek(r.date)}
                                    </div>
                                    <div className="m-xs">
                                        {r.mode === 'field'
                                            ? 'Lapangan'
                                            : 'Kantor'}
                                    </div>
                                </div>
                                {r.late_minutes > 0 && (
                                    <Chip tone="amber">
                                        telat {r.late_minutes} mnt
                                    </Chip>
                                )}
                                <span
                                    className="m-num"
                                    style={{ fontSize: 17 }}
                                >
                                    {r.in ?? '--:--'} – {r.out ?? '--:--'}
                                </span>
                            </div>
                        ))}
                    </Card>
                )}
            </Section>

            <Link
                href={urls.correction}
                className="m-card m-row m-between m-mt12"
                style={{ padding: '14px 16px' }}
            >
                <div>
                    <div className="m-h3">Lupa absen?</div>
                    <div className="m-s">Ajukan koreksi absensi</div>
                </div>
                <IconChevronRight size={20} color="#a8a29e" />
            </Link>
        </>
    );
}

Absen.layout = mobileLayout();
