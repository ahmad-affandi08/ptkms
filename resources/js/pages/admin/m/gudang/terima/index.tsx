import { Head, router } from '@inertiajs/react';
import { IconPackageImport } from '@tabler/icons-react';
import { useState } from 'react';
import {
    Btn,
    Card,
    Chip,
    Empty,
    Header,
    Note,
    Section,
    Seg,
    mobileLayout,
    tglPendek,
} from '@/admin/mobile';

type Receipt = {
    id: number;
    number: string;
    received_on: string;
    warehouse: string;
    supplier_name: string | null;
    reference: string;
    lines_count: number;
    status: string;
    url: string;
};

type Order = {
    id: number;
    number: string;
    supplier: string;
    expected_date: string | null;
    late: boolean;
    status: string;
    status_label: string;
    lines_count: number;
    receive_url: string;
};

type Tab = 'draf' | 'selesai';

type Props = {
    tab: Tab;
    receipts: Receipt[];
    orders: Order[] | null;
    statuses: Record<string, string>;
    limits: { draf: number; selesai: number; orders: number };
    urls: { index: string; home: string };
};

function ReceiptCard({
    r,
    statuses,
}: {
    r: Receipt;
    statuses: Props['statuses'];
}) {
    return (
        <Card href={r.url}>
            <div
                className="m-row m-between m-gap10"
                style={{ alignItems: 'flex-start' }}
            >
                <div className="m-grow">
                    <div className="m-xs">{r.number}</div>
                    <div className="m-h3" style={{ marginTop: 2 }}>
                        {r.supplier_name ?? 'Tanpa pemasok'}
                    </div>
                    <div className="m-s m-mt4">
                        {[r.reference, r.warehouse, `${r.lines_count} barang`]
                            .filter(Boolean)
                            .join(' · ')}
                    </div>
                </div>
                <div
                    className="m-col m-gap6"
                    style={{ alignItems: 'flex-end' }}
                >
                    <Chip tone={r.status === 'draft' ? 'amber' : 'green'}>
                        {statuses[r.status] ?? r.status}
                    </Chip>
                    <span className="m-xs">{tglPendek(r.received_on)}</span>
                </div>
            </div>
        </Card>
    );
}

export default function TerimaIndex({
    tab,
    receipts,
    orders,
    statuses,
    limits,
    urls,
}: Props) {
    const [loading, setLoading] = useState(false);
    const [receiving, setReceiving] = useState<number | null>(null);

    const change = (next: Tab) =>
        router.get(
            urls.index,
            { tab: next },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['tab', 'receipts', 'orders'],
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );

    const receive = (o: Order) =>
        router.post(
            o.receive_url,
            {},
            {
                onStart: () => setReceiving(o.id),
                onFinish: () => setReceiving(null),
            },
        );

    return (
        <>
            <Head title="Penerimaan barang" />
            <Header title="Penerimaan barang" back={urls.home} />
            <div className="m-mt8">
                <Seg<Tab>
                    options={[
                        { value: 'draf', label: 'Draf' },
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
                {receipts.length === 0 ? (
                    <Empty
                        icon={IconPackageImport}
                        title={
                            tab === 'draf'
                                ? 'Tidak ada draf penerimaan'
                                : 'Belum ada penerimaan selesai'
                        }
                        text={
                            tab === 'draf'
                                ? 'Draf muncul dari pesanan pembelian yang diterima atau dibuat di tampilan lengkap.'
                                : 'Penerimaan yang sudah diposting muncul di sini.'
                        }
                    />
                ) : (
                    receipts.map((r) => (
                        <ReceiptCard key={r.id} r={r} statuses={statuses} />
                    ))
                )}
                {receipts.length >= limits[tab] && (
                    <Note tone="amber">
                        {tab === 'draf'
                            ? `Menampilkan ${limits.draf} draf terbaru.`
                            : `Menampilkan ${limits.selesai} penerimaan terbaru. Riwayat lengkap ada di tampilan lengkap.`}
                    </Note>
                )}
            </div>

            {orders && orders.length > 0 && (
                <>
                    <Section title="Pesanan menunggu barang" />
                    <div className="m-list">
                        {orders.map((o) => (
                            <Card key={o.id}>
                                <div
                                    className="m-row m-between m-gap10"
                                    style={{ alignItems: 'flex-start' }}
                                >
                                    <div className="m-grow">
                                        <div className="m-xs">{o.number}</div>
                                        <div
                                            className="m-h3"
                                            style={{ marginTop: 2 }}
                                        >
                                            {o.supplier}
                                        </div>
                                        <div className="m-s m-mt4">
                                            {[
                                                `${o.lines_count} barang`,
                                                o.expected_date &&
                                                    `Perkiraan ${tglPendek(o.expected_date)}`,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </div>
                                    </div>
                                    <Chip
                                        tone={
                                            o.late
                                                ? 'red'
                                                : o.status === 'partial'
                                                  ? 'blue'
                                                  : 'gray'
                                        }
                                    >
                                        {o.late ? 'Terlambat' : o.status_label}
                                    </Chip>
                                </div>
                                <div className="m-mt12">
                                    <Btn
                                        variant="soft"
                                        loading={receiving === o.id}
                                        disabled={receiving !== null}
                                        onClick={() => receive(o)}
                                    >
                                        Terima barang
                                    </Btn>
                                </div>
                            </Card>
                        ))}
                        {orders.length >= limits.orders && (
                            <Note tone="amber">
                                Menampilkan {limits.orders} pesanan teratas
                                menurut perkiraan tiba.
                            </Note>
                        )}
                    </div>
                </>
            )}
        </>
    );
}

TerimaIndex.layout = mobileLayout({ nav: true });
