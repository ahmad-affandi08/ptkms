import { Head, Link } from '@inertiajs/react';
import {
    IconActivity,
    IconBell,
    IconBuildingWarehouse,
    IconChecklist,
    IconCalendar,
    IconCheck,
    IconChevronRight,
    IconEdit,
    IconFilter,
    IconHelp,
    IconLogin2,
    IconLogout2,
    IconMoon,
    IconReceipt,
    IconTool,
    IconWallet,
} from '@tabler/icons-react';
import type { ComponentType } from 'react';
import {
    Btn,
    Card,
    Chip,
    IconBtn,
    initials,
    mobileLayout,
    Note,
    Rings,
    Section,
    Tile,
    tglPendek,
    useServerClock,
    usePush,
} from '@/admin/mobile';
import type { MobileProps } from '@/admin/mobile';
import { usePage } from '@inertiajs/react';

type Attendance = {
    state: 'in' | 'out' | 'done';
    in: string | null;
    out: string | null;
    late_minutes: number;
    schedule: string | null;
    location: string | null;
    timezone: string;
    now: string;
    no_location: boolean;
    url: string;
};
type Action = { key: string; label: string; url: string; badge?: number };
type Job = {
    id: number;
    dispatch_no: string;
    customer: string;
    device: string;
    status: string;
    opened_at: string;
    url: string | null;
};

const ACTIONS: Record<
    string,
    {
        icon: ComponentType<{ size?: number; stroke?: number }>;
        tone: string;
        bg: string;
        fg: string;
    }
> = {
    persetujuan: {
        icon: IconChecklist,
        tone: 'm-amber',
        bg: '#fcefd0',
        fg: '#8a5200',
    },
    gudang: {
        icon: IconBuildingWarehouse,
        tone: 'm-blue',
        bg: '#e0ecf9',
        fg: '#1f5a99',
    },
    prospek: {
        icon: IconFilter,
        tone: 'm-green',
        bg: '#dcf2e6',
        fg: '#146c43',
    },
    servis: { icon: IconTool, tone: 'm-red', bg: '#fbe6e6', fg: '#b83336' },
    cuti: { icon: IconCalendar, tone: 'm-red', bg: '#fbe6e6', fg: '#b83336' },
    lembur: { icon: IconMoon, tone: 'm-blue', bg: '#e0ecf9', fg: '#1f5a99' },
    koreksi: { icon: IconEdit, tone: 'm-amber', bg: '#fcefd0', fg: '#8a5200' },
    klaim: { icon: IconReceipt, tone: 'm-amber', bg: '#fcefd0', fg: '#8a5200' },
    slip: { icon: IconWallet, tone: 'm-green', bg: '#dcf2e6', fg: '#146c43' },
};

function ClockCard({ a }: { a: Attendance }) {
    const clock = useServerClock(a.now, a.timezone);
    const label =
        a.state === 'in'
            ? 'Absen masuk'
            : a.state === 'out'
              ? 'Absen pulang'
              : 'Absen hari ini selesai';

    return (
        <div className="m-hero m-mt16">
            <Rings />
            <div className="m-row m-between">
                <span style={{ fontSize: 14.5, opacity: 0.9 }}>
                    {clock.date}
                </span>
                {a.schedule && (
                    <span className="m-chip">
                        Shift {a.schedule.replace(' – ', ' – ')}
                    </span>
                )}
            </div>
            <div className="m-big m-mt16">{clock.time}</div>
            <div className="m-mt6" style={{ fontSize: 15, opacity: 0.9 }}>
                {a.state === 'in' && 'Belum absen masuk'}
                {a.state === 'out' &&
                    `Masuk ${a.in}${a.late_minutes ? `, terlambat ${a.late_minutes} menit` : ''}`}
                {a.state === 'done' && `Masuk ${a.in}, pulang ${a.out}`}
            </div>
            {a.no_location ? (
                <div
                    className="m-mt16"
                    style={{
                        fontSize: 14,
                        background: 'rgba(255,255,255,.16)',
                        borderRadius: 16,
                        padding: '12px 14px',
                    }}
                >
                    Lokasi kerja Anda belum diatur SDM, jadi absen belum bisa
                    dipakai.
                </div>
            ) : a.state === 'done' ? (
                <div
                    className="m-btn m-light m-mt16"
                    style={{ pointerEvents: 'none' }}
                >
                    <IconCheck size={22} /> Sampai besok
                </div>
            ) : (
                <Btn
                    variant="light"
                    href={a.url}
                    icon={a.state === 'in' ? IconLogin2 : IconLogout2}
                    className="m-mt16"
                >
                    {label}
                </Btn>
            )}
            {a.location && (
                <div
                    className="m-row m-gap8 m-mt12"
                    style={{ fontSize: 13, opacity: 0.92 }}
                >
                    <span
                        style={{
                            width: 8,
                            height: 8,
                            borderRadius: 4,
                            background: '#7ee2a8',
                        }}
                    />
                    {a.location}
                </div>
            )}
        </div>
    );
}

export default function Home({
    greeting,
    name,
    attendance,
    actions,
    jobs,
    jobs_url,
    waiting,
    announcements,
    announcements_url,
    reviews,
}: {
    greeting: string;
    name: string;
    today: string;
    attendance: Attendance | null;
    actions: Action[];
    jobs: Job[];
    jobs_url: string | null;
    waiting: { count: number; url: string | null };
    announcements: {
        id: number;
        title: string;
        body: string;
        pinned: boolean;
        at: string;
    }[];
    announcements_url: string | null;
    reviews: { count: number; url: string } | null;
}) {
    const { mobile } = usePage<{ mobile: MobileProps }>().props;
    const push = usePush();

    return (
        <>
            <Head title="Beranda" />
            <div className="m-row m-between">
                <div className="m-row m-gap12">
                    <div className="m-avatar">{initials(name)}</div>
                    <div>
                        <div className="m-s">{greeting}</div>
                        <div className="m-h2">{name}</div>
                    </div>
                </div>
                <div className="m-row m-gap8">
                    <IconBtn
                        icon={IconHelp}
                        label="Panduan"
                        href={mobile.urls.help}
                    />
                    <IconBtn
                        icon={IconBell}
                        label="Notifikasi"
                        href={mobile.urls.notifications}
                        dot={mobile.unread > 0}
                    />
                </div>
            </div>

            {attendance && <ClockCard a={attendance} />}

            {reviews && reviews.count > 0 && (
                <div className="m-mt12">
                    <Link href={reviews.url}>
                        <Note tone="amber" icon={IconActivity}>
                            {reviews.count} penilaian kinerja menunggu Anda
                        </Note>
                    </Link>
                </div>
            )}

            {push.state === 'off' && (
                <div className="m-mt12">
                    <Card>
                        <div className="m-row m-gap12">
                            <Tile icon={IconBell} tone="red" />
                            <div className="m-grow">
                                <div className="m-h3">Aktifkan notifikasi</div>
                                <div className="m-s m-mt4">
                                    Dapat kabar persetujuan dan pengumuman di HP
                                    walau aplikasi tertutup.
                                </div>
                            </div>
                        </div>
                        <div className="m-mt12">
                            <Btn small onClick={push.enable}>
                                Aktifkan
                            </Btn>
                        </div>
                    </Card>
                </div>
            )}

            {waiting.count > 0 && waiting.url && (
                <div className="m-mt12">
                    <Link href={waiting.url}>
                        <Note tone="amber" icon={IconActivity}>
                            {waiting.count} pengajuan menunggu keputusan Anda
                        </Note>
                    </Link>
                </div>
            )}

            {announcements.length > 0 && (
                <div className="m-mt16">
                    <Section
                        title="Pengumuman"
                        action={
                            announcements_url ? (
                                <Link href={announcements_url}>Semua</Link>
                            ) : undefined
                        }
                    >
                        <div className="m-list">
                            {announcements.map((a) => (
                                <Card
                                    key={a.id}
                                    href={announcements_url ?? undefined}
                                >
                                    <div className="m-h3">{a.title}</div>
                                    <div
                                        className="m-s m-mt4"
                                        style={{
                                            display: '-webkit-box',
                                            WebkitLineClamp: 2,
                                            WebkitBoxOrient: 'vertical',
                                            overflow: 'hidden',
                                        }}
                                    >
                                        {a.body}
                                    </div>
                                </Card>
                            ))}
                        </div>
                    </Section>
                </div>
            )}

            {actions.length > 0 && (
                <div
                    className="m-qa m-mt20"
                    style={{
                        gridTemplateColumns: `repeat(${Math.min(4, actions.length)}, 1fr)`,
                    }}
                >
                    {actions.map((a) => {
                        const {
                            icon: Icon,
                            bg,
                            fg,
                        } = ACTIONS[a.key] ?? ACTIONS.slip;

                        return (
                            <Link key={a.key} href={a.url}>
                                <div
                                    className="m-qt"
                                    style={{
                                        background: bg,
                                        color: fg,
                                        position: 'relative',
                                    }}
                                >
                                    <Icon size={27} stroke={1.8} />
                                    {!!a.badge && (
                                        <span
                                            className="m-badge"
                                            aria-label={`${a.badge} menunggu`}
                                        >
                                            {a.badge > 99 ? '99+' : a.badge}
                                        </span>
                                    )}
                                </div>
                                {a.label}
                            </Link>
                        );
                    })}
                </div>
            )}

            {jobs_url && (
                <Section
                    title="Servis berjalan"
                    action={<Link href={jobs_url}>Lihat semua</Link>}
                >
                    {jobs.length === 0 ? (
                        <Card>
                            <div className="m-s">
                                Tidak ada laporan servis yang menunggu.
                            </div>
                        </Card>
                    ) : (
                        <Card flat>
                            {jobs.map((j) => {
                                const body = (
                                    <>
                                        <Tile
                                            icon={IconActivity}
                                            tone={
                                                j.status === 'progress'
                                                    ? 'blue'
                                                    : 'red'
                                            }
                                        />
                                        <div className="m-grow">
                                            <div className="m-h3 m-trunc">
                                                {j.customer}
                                            </div>
                                            <div className="m-s m-trunc">
                                                {j.device} · {j.dispatch_no}
                                            </div>
                                        </div>
                                        <div
                                            className="m-col"
                                            style={{
                                                alignItems: 'flex-end',
                                                gap: 4,
                                            }}
                                        >
                                            <Chip
                                                tone={
                                                    j.status === 'progress'
                                                        ? 'blue'
                                                        : 'red'
                                                }
                                            >
                                                {j.status === 'progress'
                                                    ? 'Dikerjakan'
                                                    : 'Baru'}
                                            </Chip>
                                            <span className="m-xs">
                                                {tglPendek(j.opened_at)}
                                            </span>
                                        </div>
                                    </>
                                );

                                return j.url ? (
                                    <Link
                                        key={j.id}
                                        href={j.url}
                                        className="m-line"
                                    >
                                        {body}
                                    </Link>
                                ) : (
                                    <div key={j.id} className="m-line">
                                        {body}
                                    </div>
                                );
                            })}
                        </Card>
                    )}
                </Section>
            )}

            {!attendance && actions.length === 0 && !jobs_url && (
                <Card className="m-mt20">
                    <div className="m-h3">
                        Akun Anda belum terhubung ke data karyawan
                    </div>
                    <div className="m-s m-mt6">
                        Absen, pengajuan, dan slip gaji muncul di sini setelah
                        SDM menghubungkan akun Anda. Menu lain tersedia di
                        tampilan lengkap.
                    </div>
                    <div className="m-mt12">
                        <Btn
                            small
                            variant="soft"
                            href={mobile.urls.desktop}
                            external
                            sameTab
                        >
                            Buka tampilan lengkap <IconChevronRight size={16} />
                        </Btn>
                    </div>
                </Card>
            )}
        </>
    );
}

Home.layout = mobileLayout();
