import { Head } from '@inertiajs/react';
import {
    IconAlertTriangle,
    IconCamera,
    IconCheck,
    IconCurrentLocation,
    IconDownload,
    IconWifi,
} from '@tabler/icons-react';
import { useCallback, useEffect, useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import {
    AskAdmin,
    Btn,
    Card,
    Chip,
    deviceLabel,
    Header,
    isInstalled,
    mobileLayout,
    Note,
    Tile,
    usePermission,
} from '@/admin/mobile';
import type { Contact } from '@/admin/mobile';

type Tone = 'green' | 'red' | 'amber' | 'gray';
type Position = {
    status: 'idle' | 'reading' | 'ok' | 'denied' | 'error';
    accuracy: number | null;
};

function Row({
    icon,
    title,
    text,
    tone,
    label,
    action,
}: {
    icon: ComponentType<{ size?: number; stroke?: number }>;
    title: string;
    text: string;
    tone: Tone;
    label: string;
    action?: ReactNode;
}) {
    return (
        <div className="m-line" style={{ flexWrap: 'wrap' }}>
            <Tile icon={icon} tone={tone} size="sm" />
            <span className="m-grow">
                <span
                    className="m-h3"
                    style={{ display: 'block', fontSize: 15.5 }}
                >
                    {title}
                </span>
                <span className="m-xs">{text}</span>
            </span>
            <Chip tone={tone}>{label}</Chip>
            {action && (
                <div style={{ flexBasis: '100%', paddingLeft: 50 }}>
                    {action}
                </div>
            )}
        </div>
    );
}

function Steps({ title, steps }: { title: string; steps: string[] }) {
    return (
        <Card className="m-mt12">
            <div className="m-h3">{title}</div>
            {steps.map((s, i) => (
                <div
                    key={s}
                    className="m-row m-gap12 m-mt8"
                    style={{ alignItems: 'flex-start' }}
                >
                    <span className="m-stepn">{i + 1}</span>
                    <span style={{ fontSize: 15, lineHeight: 1.4 }}>{s}</span>
                </div>
            ))}
        </Card>
    );
}

export default function CekHp({
    contact,
    max_accuracy,
    urls,
}: {
    contact: Contact;
    max_accuracy: number;
    urls: { index: string };
}) {
    const [online, setOnline] = useState(navigator.onLine);
    const [installed] = useState(isInstalled);
    const [geoPermission] = usePermission('geolocation');
    const [cameraPermission, setCameraPermission] = usePermission('camera');
    const [position, setPosition] = useState<Position>({
        status: 'idle',
        accuracy: null,
    });
    const [ask, setAsk] = useState(false);
    const ios = /iPhone|iPad|iPod/.test(navigator.userAgent);

    useEffect(() => {
        const update = () => setOnline(navigator.onLine);
        window.addEventListener('online', update);
        window.addEventListener('offline', update);

        return () => {
            window.removeEventListener('online', update);
            window.removeEventListener('offline', update);
        };
    }, []);

    const readLocation = useCallback(() => {
        if (!navigator.geolocation) {
            setPosition({ status: 'error', accuracy: null });

            return;
        }

        setPosition({ status: 'reading', accuracy: null });
        navigator.geolocation.getCurrentPosition(
            (p) =>
                setPosition({
                    status: 'ok',
                    accuracy: Math.round(p.coords.accuracy),
                }),
            (e) =>
                setPosition({
                    status: e.code === 1 ? 'denied' : 'error',
                    accuracy: null,
                }),
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
        );
    }, []);

    // Izin sudah pernah diberikan: langsung baca, tanpa memunculkan pertanyaan izin baru.
    useEffect(() => {
        if (geoPermission === 'granted') {
            readLocation();
        }
    }, [geoPermission, readLocation]);

    const tryCamera = async () => {
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: true,
            });
            stream.getTracks().forEach((t) => t.stop());
            setCameraPermission('granted');
        } catch {
            setCameraPermission('denied');
        }
    };

    const denied = position.status === 'denied' || geoPermission === 'denied';
    const coarse =
        position.status === 'ok' && (position.accuracy ?? 0) > max_accuracy;
    const problems = [
        !online,
        denied,
        coarse,
        position.status === 'error',
    ].filter(Boolean).length;
    const location: { tone: Tone; label: string; text: string } = denied
        ? {
              tone: 'red',
              label: 'Ditolak',
              text: 'Absen tidak bisa tanpa izin lokasi',
          }
        : position.status === 'ok'
          ? coarse
              ? {
                    tone: 'amber',
                    label: 'Kurang akurat',
                    text: `±${position.accuracy} m, batasnya ${max_accuracy} m. Pindah ke tempat terbuka.`,
                }
              : {
                    tone: 'green',
                    label: 'Baik',
                    text: `Diizinkan, akurasi ±${position.accuracy} m`,
                }
          : position.status === 'reading'
            ? { tone: 'gray', label: 'Membaca…', text: 'Mencari sinyal GPS' }
            : position.status === 'error'
              ? {
                    tone: 'red',
                    label: 'Gagal',
                    text: 'GPS tidak terbaca. Nyalakan lokasi di HP.',
                }
              : {
                    tone: 'gray',
                    label: 'Belum dicek',
                    text: 'Tekan tombol untuk memeriksa',
                };
    const camera: { tone: Tone; label: string } =
        cameraPermission === 'granted'
            ? { tone: 'green', label: 'Baik' }
            : cameraPermission === 'denied'
              ? { tone: 'amber', label: 'Ditolak' }
              : { tone: 'gray', label: 'Belum dicek' };

    const summary = `Cek HP: internet ${online ? 'tersambung' : 'putus'}, lokasi ${location.label.toLowerCase()}${position.accuracy ? ` (±${position.accuracy} m)` : ''}, kamera ${camera.label.toLowerCase()}, ${installed ? 'sudah dipasang' : 'belum dipasang'}`;

    return (
        <>
            <Head title="Cek HP saya" />
            <Header
                title="Cek HP saya"
                subtitle={deviceLabel()}
                back={urls.index}
            />

            {problems > 0 ? (
                <Note tone="amber" icon={IconAlertTriangle}>
                    {problems} hal perlu diperbaiki sebelum absen
                </Note>
            ) : position.status === 'ok' ? (
                <Note tone="green" icon={IconCheck}>
                    HP siap dipakai untuk absen
                </Note>
            ) : null}

            <Card flat className="m-mt12">
                <Row
                    icon={IconWifi}
                    title="Internet"
                    tone={online ? 'green' : 'red'}
                    label={online ? 'Baik' : 'Putus'}
                    text={
                        online
                            ? 'Tersambung'
                            : 'Aplikasi butuh internet untuk absen dan mengirim laporan'
                    }
                />
                <Row
                    icon={IconCurrentLocation}
                    title="Lokasi"
                    tone={location.tone}
                    label={location.label}
                    text={location.text}
                    action={
                        !denied &&
                        position.status !== 'reading' &&
                        (position.status !== 'ok' || coarse) ? (
                            <Btn
                                small
                                auto
                                variant="soft"
                                onClick={readLocation}
                            >
                                Periksa lokasi
                            </Btn>
                        ) : undefined
                    }
                />
                <Row
                    icon={IconCamera}
                    title="Kamera di peramban"
                    tone={camera.tone}
                    label={camera.label}
                    text="Hanya untuk tombol Pindai barcode. Selfie dan foto memakai aplikasi kamera HP."
                    action={
                        cameraPermission === 'granted' ||
                        cameraPermission === 'denied' ? undefined : (
                            <Btn
                                small
                                auto
                                variant="soft"
                                onClick={() => void tryCamera()}
                            >
                                Coba kamera
                            </Btn>
                        )
                    }
                />
                <Row
                    icon={IconDownload}
                    title="Aplikasi"
                    tone={installed ? 'green' : 'amber'}
                    label={installed ? 'Terpasang' : 'Disarankan'}
                    text={
                        installed
                            ? 'Dibuka dari layar utama'
                            : 'Belum dipasang di layar utama'
                    }
                />
            </Card>

            {denied && (
                <Steps
                    title="Cara mengizinkan lokasi"
                    steps={
                        ios
                            ? [
                                  'Buka Pengaturan iPhone, lalu Privasi & Keamanan, lalu Layanan Lokasi.',
                                  'Pastikan menyala, lalu pilih Safari Websites dan "Saat Menggunakan App".',
                                  'Kembali ke sini dan muat ulang halaman.',
                              ]
                            : [
                                  'Ketuk ikon di kiri alamat situs (gembok atau pengatur), atau tahan ikon aplikasi lalu buka Info aplikasi.',
                                  'Pilih Izin, lalu Lokasi, lalu Izinkan.',
                                  'Kembali ke sini dan muat ulang halaman.',
                              ]
                    }
                />
            )}
            {!installed && (
                <Steps
                    title="Cara memasang di layar utama"
                    steps={
                        ios
                            ? [
                                  'Buka aplikasi ini di Safari.',
                                  'Ketuk tombol Bagikan.',
                                  'Pilih "Tambahkan ke Layar Utama".',
                              ]
                            : [
                                  'Buka aplikasi ini di Chrome.',
                                  'Ketuk menu titik tiga di kanan atas.',
                                  'Pilih "Instal aplikasi" atau "Tambahkan ke layar utama".',
                              ]
                    }
                />
            )}

            <div className="m-mt16">
                <Btn onClick={() => window.location.reload()}>
                    Periksa ulang
                </Btn>
            </div>
            {contact.whatsapp && (
                <div className="m-mt10">
                    <Btn variant="line" onClick={() => setAsk(true)}>
                        Kirim hasil ke admin
                    </Btn>
                </div>
            )}
            <AskAdmin
                open={ask}
                onClose={() => setAsk(false)}
                contact={contact}
                context={summary}
            />
        </>
    );
}

CekHp.layout = mobileLayout({ nav: false });
