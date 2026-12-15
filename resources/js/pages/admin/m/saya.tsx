import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    IconBell,
    IconCalendar,
    IconHelp,
    IconChevronRight,
    IconDeviceDesktop,
    IconDownload,
    IconLock,
    IconLogout,
    IconStar,
    IconWallet,
} from '@tabler/icons-react';
import { useEffect, useState } from 'react';
import type { ComponentType } from 'react';
import {
    Btn,
    Card,
    Chip,
    initials,
    mobileLayout,
    Note,
    Tile,
    Title,
} from '@/admin/mobile';
import type { MobileProps } from '@/admin/mobile';
import { usePush } from '@/admin/mobile';

type BeforeInstall = Event & { prompt: () => Promise<void> };
type Icon = ComponentType<{ size?: number; stroke?: number }>;

function Item({
    icon,
    tone,
    label,
    href,
    plain,
    right,
}: {
    icon: Icon;
    tone: 'red' | 'green' | 'blue' | 'amber' | 'gray';
    label: string;
    href: string;
    plain?: boolean;
    right?: React.ReactNode;
}) {
    const inner = (
        <>
            <Tile icon={icon} tone={tone} size="sm" />
            <span
                className="m-grow m-h3"
                style={{ fontSize: 15.5, fontWeight: 500 }}
            >
                {label}
            </span>
            {right}
            <IconChevronRight size={19} color="#a8a29e" />
        </>
    );

    return plain ? (
        <a href={href} className="m-line">
            {inner}
        </a>
    ) : (
        <Link href={href} className="m-line">
            {inner}
        </Link>
    );
}

/** Pemasangan ke layar utama: Android/Chrome menawarkannya lewat `beforeinstallprompt`; iOS hanya lewat menu Bagikan. */
function useInstall() {
    const [event, setEvent] = useState<BeforeInstall | null>(null);
    const standalone =
        typeof window !== 'undefined' &&
        (window.matchMedia('(display-mode: standalone)').matches ||
            (navigator as { standalone?: boolean }).standalone === true);
    const ios =
        typeof navigator !== 'undefined' &&
        /iPhone|iPad|iPod/.test(navigator.userAgent);

    useEffect(() => {
        const on = (e: Event) => {
            e.preventDefault();
            setEvent(e as BeforeInstall);
        };
        window.addEventListener('beforeinstallprompt', on);

        return () => window.removeEventListener('beforeinstallprompt', on);
    }, []);

    return {
        event,
        standalone,
        ios,
        install: async () => {
            await event?.prompt();
            setEvent(null);
        },
    };
}

export default function Saya({
    user,
    employee,
    slip_url,
    jadwal_url,
    penilaian_url,
    notifications_url,
    help_url,
}: {
    user: { name: string; email: string; roles: string[] };
    employee: {
        no: string | null;
        job_title: string | null;
        department: string | null;
    } | null;
    slip_url: string | null;
    jadwal_url: string | null;
    penilaian_url: string | null;
    notifications_url: string;
    help_url: string;
}) {
    const { mobile } = usePage<{ mobile: MobileProps }>().props;
    const { event, standalone, ios, install } = useInstall();
    const push = usePush();

    return (
        <>
            <Head title="Saya" />
            <Title title="Saya" />
            <Card className="m-mt16">
                <div className="m-row m-gap14">
                    <div
                        className="m-avatar"
                        style={{ width: 58, height: 58, fontSize: 22 }}
                    >
                        {initials(user.name)}
                    </div>
                    <div className="m-grow">
                        <div className="m-h2 m-trunc">{user.name}</div>
                        <div className="m-s m-trunc">
                            {employee?.job_title ?? user.roles[0] ?? user.email}
                        </div>
                        {employee?.department && (
                            <div className="m-xs m-trunc">
                                {employee.department}
                            </div>
                        )}
                    </div>
                </div>
                <div className="m-hr" />
                <div className="m-xs">{user.email}</div>
                {employee?.no && (
                    <div className="m-xs m-mt4">No. induk {employee.no}</div>
                )}
            </Card>

            <Card flat className="m-mt16">
                {jadwal_url && (
                    <Item
                        icon={IconCalendar}
                        tone="blue"
                        label="Jadwal kerja"
                        href={jadwal_url}
                    />
                )}
                {penilaian_url && (
                    <Item
                        icon={IconStar}
                        tone="amber"
                        label="Penilaian kinerja"
                        href={penilaian_url}
                    />
                )}
                {slip_url && (
                    <Item
                        icon={IconWallet}
                        tone="green"
                        label="Slip gaji"
                        href={slip_url}
                    />
                )}
                <Item
                    icon={IconHelp}
                    tone="amber"
                    label="Panduan"
                    href={help_url}
                />
                <Item
                    icon={IconBell}
                    tone="red"
                    label="Notifikasi"
                    href={notifications_url}
                    right={
                        mobile.unread > 0 ? (
                            <Chip tone="red">{mobile.unread} baru</Chip>
                        ) : undefined
                    }
                />
                <Item
                    icon={IconLock}
                    tone="gray"
                    label="Profil dan kata sandi"
                    href={mobile.urls.profile}
                    plain
                />
                <Item
                    icon={IconDeviceDesktop}
                    tone="blue"
                    label="Buka tampilan lengkap"
                    href={mobile.urls.desktop}
                    plain
                />
            </Card>

            {push.state !== 'unsupported' && (
                <Card className="m-mt16">
                    <div className="m-row m-gap12">
                        <Tile icon={IconBell} tone="red" />
                        <div className="m-grow">
                            <div className="m-h3">Notifikasi di HP</div>
                            <div className="m-s m-mt4">
                                {push.state === 'on'
                                    ? 'Aktif: persetujuan, pengumuman, dan kabar lain masuk ke HP ini walau aplikasi tertutup.'
                                    : push.state === 'blocked'
                                      ? 'Diblokir di pengaturan peramban. Izinkan notifikasi untuk situs ini lalu coba lagi.'
                                      : ios && !standalone
                                        ? 'Di iPhone, pasang dulu ke layar utama, lalu aktifkan dari sini.'
                                        : 'Dapatkan kabar persetujuan dan pengumuman di HP walau aplikasi tertutup.'}
                            </div>
                        </div>
                    </div>
                    {push.state !== 'blocked' && (
                        <div className="m-mt12">
                            {push.state === 'on' ? (
                                <Btn
                                    small
                                    variant="line"
                                    onClick={push.disable}
                                >
                                    Matikan di HP ini
                                </Btn>
                            ) : (
                                <Btn
                                    small
                                    loading={push.state === 'busy'}
                                    onClick={push.enable}
                                >
                                    Aktifkan notifikasi
                                </Btn>
                            )}
                        </div>
                    )}
                </Card>
            )}

            {!standalone && (event || ios) && (
                <Card className="m-mt16">
                    <div className="m-row m-gap12">
                        <Tile icon={IconDownload} tone="red" />
                        <div className="m-grow">
                            <div className="m-h3">Pasang di layar utama</div>
                            <div className="m-s m-mt4">
                                {event
                                    ? 'Buka seperti aplikasi, tanpa bilah peramban.'
                                    : 'Ketuk tombol Bagikan di peramban, lalu pilih "Tambahkan ke Layar Utama".'}
                            </div>
                        </div>
                    </div>
                    {event && (
                        <div className="m-mt12">
                            <Btn small onClick={install}>
                                Pasang aplikasi
                            </Btn>
                        </div>
                    )}
                </Card>
            )}

            <div className="m-mt24">
                <Btn
                    variant="line"
                    icon={IconLogout}
                    onClick={() => router.post(mobile.urls.logout)}
                >
                    Keluar
                </Btn>
            </div>
            <div className="m-xs m-mt16" style={{ textAlign: 'center' }}>
                <Note tone="green">
                    Absen, laporan servis, dan slip gaji butuh sambungan
                    internet.
                </Note>
            </div>
        </>
    );
}

Saya.layout = mobileLayout();
