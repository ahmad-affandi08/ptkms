import { Head, router } from '@inertiajs/react';
import { IconTruckDelivery } from '@tabler/icons-react';
import { useState } from 'react';
import {
    Card,
    Chip,
    Empty,
    Header,
    Note,
    Seg,
    mobileLayout,
    tglPendek,
} from '@/admin/mobile';

type Delivery = {
    id: number;
    number: string;
    order: string;
    customer: string;
    delivery_date: string;
    warehouse: string;
    lines_count: number;
    status: string;
    url: string;
};

type Tab = 'menunggu' | 'terkirim';

type Props = {
    tab: Tab;
    deliveries: Delivery[];
    limits: Record<Tab, number>;
    urls: { index: string; home: string };
};

export default function KirimIndex({ tab, deliveries, limits, urls }: Props) {
    const [loading, setLoading] = useState(false);

    const change = (next: Tab) =>
        router.get(
            urls.index,
            { tab: next },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['tab', 'deliveries'],
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );

    return (
        <>
            <Head title="Pengiriman" />
            <Header title="Pengiriman" back={urls.home} />
            <div className="m-mt8">
                <Seg<Tab>
                    options={[
                        { value: 'menunggu', label: 'Menunggu' },
                        { value: 'terkirim', label: 'Terkirim' },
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
                {deliveries.length === 0 ? (
                    <Empty
                        icon={IconTruckDelivery}
                        title={
                            tab === 'menunggu'
                                ? 'Tidak ada surat jalan menunggu'
                                : 'Belum ada pengiriman'
                        }
                        text={
                            tab === 'menunggu'
                                ? 'Surat jalan draf dari pesanan penjualan akan muncul di sini.'
                                : 'Surat jalan yang sudah dikirim muncul di sini.'
                        }
                    />
                ) : (
                    deliveries.map((d) => (
                        <Card key={d.id} href={d.url}>
                            <div
                                className="m-row m-between m-gap10"
                                style={{ alignItems: 'flex-start' }}
                            >
                                <div className="m-grow">
                                    <div className="m-xs">{d.number}</div>
                                    <div
                                        className="m-h3"
                                        style={{ marginTop: 2 }}
                                    >
                                        {d.customer}
                                    </div>
                                    <div className="m-s m-mt4">
                                        {[
                                            d.order,
                                            d.warehouse,
                                            `${d.lines_count} barang`,
                                        ].join(' · ')}
                                    </div>
                                </div>
                                <div
                                    className="m-col m-gap6"
                                    style={{ alignItems: 'flex-end' }}
                                >
                                    <Chip
                                        tone={
                                            d.status === 'draft'
                                                ? 'amber'
                                                : 'green'
                                        }
                                    >
                                        {d.status === 'draft'
                                            ? 'Menunggu'
                                            : 'Terkirim'}
                                    </Chip>
                                    <span className="m-xs">
                                        {tglPendek(d.delivery_date)}
                                    </span>
                                </div>
                            </div>
                        </Card>
                    ))
                )}
                {deliveries.length >= limits[tab] && (
                    <Note tone="amber">
                        {tab === 'menunggu'
                            ? `Menampilkan ${limits.menunggu} surat jalan menunggu tertua.`
                            : `Menampilkan ${limits.terkirim} pengiriman terbaru. Riwayat lengkap ada di tampilan lengkap.`}
                    </Note>
                )}
            </div>
        </>
    );
}

KirimIndex.layout = mobileLayout({ nav: true });
