import { Head, router } from '@inertiajs/react';
import { IconNavigation, IconTool } from '@tabler/icons-react';
import { useState } from 'react';
import {
    Btn,
    Card,
    Chip,
    Empty,
    Note,
    Seg,
    Title,
    mobileLayout,
    tglPendek,
} from '@/admin/mobile';

type Report = {
    id: number;
    dispatch_no: string;
    customer_name: string;
    device_name: string;
    serial_number: string | null;
    opened_at: string;
    status: string;
    technician: string | null;
    urgent: boolean;
    maps_url: string;
    url: string;
};

type Tab = 'aktif' | 'selesai';

type Props = {
    tab: Tab;
    reports: Report[];
    counts: { aktif: number };
    limits: Record<Tab, number>;
    statuses: Record<string, string>;
    url: string;
};

const TONE = { open: 'red', progress: 'amber', done: 'green' } as const;

function ReportCard({
    report,
    statuses,
    done,
}: {
    report: Report;
    statuses: Props['statuses'];
    done: boolean;
}) {
    const [day, month] = tglPendek(report.opened_at).split(' ');
    const tone = TONE[report.status as keyof typeof TONE];

    return (
        <Card highlight={report.urgent}>
            <div className="m-row m-gap12" style={{ alignItems: 'flex-start' }}>
                <div style={{ width: 46, flex: 'none', textAlign: 'center' }}>
                    <div
                        className="m-num"
                        style={{ fontSize: 30, lineHeight: 1 }}
                    >
                        {day}
                    </div>
                    <div className="m-xs m-mt4">{month}</div>
                </div>
                <div className="m-grow">
                    <div className="m-xs">{report.dispatch_no}</div>
                    <div className="m-h3" style={{ marginTop: 2 }}>
                        {report.customer_name}
                    </div>
                    <div className="m-s m-mt4">
                        {report.device_name}
                        {report.serial_number
                            ? ` · SN ${report.serial_number}`
                            : ''}
                    </div>
                    <div
                        className="m-row m-gap6 m-mt10"
                        style={{ flexWrap: 'wrap' }}
                    >
                        <Chip tone={tone}>
                            {statuses[report.status] ?? report.status}
                        </Chip>
                        {report.technician && <Chip>{report.technician}</Chip>}
                    </div>
                </div>
            </div>
            <div className="m-row m-gap10" style={{ marginTop: 14 }}>
                {!done && (
                    <Btn
                        small
                        variant="soft"
                        icon={IconNavigation}
                        href={report.maps_url}
                        external
                    >
                        Navigasi
                    </Btn>
                )}
                <Btn small href={report.url}>
                    {done ? 'Lihat laporan' : 'Buka'}
                </Btn>
            </div>
        </Card>
    );
}

export default function ServisIndex({
    tab,
    reports,
    counts,
    limits,
    statuses,
    url,
}: Props) {
    const [loading, setLoading] = useState(false);

    const change = (next: Tab) =>
        router.get(
            url,
            { tab: next },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['tab', 'reports'],
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );

    return (
        <>
            <Head title="Servis" />
            <Title
                title="Servis"
                subtitle={
                    counts.aktif > 0
                        ? `${counts.aktif} laporan aktif`
                        : 'Tidak ada laporan aktif'
                }
            />
            <div className="m-mt16">
                <Seg
                    options={[
                        { value: 'aktif', label: 'Aktif' },
                        { value: 'selesai', label: 'Selesai' },
                    ]}
                    value={tab}
                    onChange={change}
                />
            </div>
            <div
                className="m-list m-mt16"
                aria-busy={loading}
                style={{ opacity: loading ? 0.6 : 1 }}
            >
                {reports.length === 0 ? (
                    <Empty
                        icon={IconTool}
                        title={
                            tab === 'aktif'
                                ? 'Belum ada tugas servis'
                                : 'Belum ada laporan selesai'
                        }
                        text={
                            tab === 'aktif'
                                ? 'Penugasan baru akan muncul di sini.'
                                : 'Laporan yang sudah diselesaikan akan muncul di sini.'
                        }
                    />
                ) : (
                    reports.map((r) => (
                        <ReportCard
                            key={r.id}
                            report={r}
                            statuses={statuses}
                            done={tab === 'selesai'}
                        />
                    ))
                )}
                {reports.length >= limits[tab] && (
                    <Note tone="amber">
                        {tab === 'aktif'
                            ? `Menampilkan ${limits.aktif} laporan aktif terlama.`
                            : `Menampilkan ${limits.selesai} laporan selesai terbaru. Riwayat lengkap ada di panel desktop.`}
                    </Note>
                )}
            </div>
        </>
    );
}

ServisIndex.layout = mobileLayout({ nav: true });
