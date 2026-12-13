import { Head, router } from '@inertiajs/react';
import {
    IconFileText,
    IconNavigation,
    IconPhone,
    IconTruckDelivery,
} from '@tabler/icons-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    Btn,
    Card,
    Chip,
    Dock,
    Header,
    Note,
    Section,
    Sheet,
    Tile,
    hariTanggal,
    mobileLayout,
} from '@/admin/mobile';
import { DesktopLink, SerialList, qty } from '../_parts';

type Props = {
    delivery: {
        id: number;
        number: string;
        status: string;
        status_label: string;
        delivery_date: string;
        warehouse: string;
        order: string;
        carrier: string | null;
        vehicle_no: string | null;
        driver: string | null;
        received_by: string | null;
        notes: string | null;
        customer: {
            name: string;
            address: string | null;
            phone: string | null;
            phone_href: string | null;
            maps_url: string;
        };
        lines: {
            id: number;
            description: string;
            qty: number;
            unit: string;
            batch: string | null;
            serials: string[];
        }[];
    };
    can_ship: boolean;
    urls: {
        index: string;
        ship: string;
        pdf: string;
        bast: string;
        desktop: string;
    };
};

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="m-line">
            <div className="m-grow">
                <div className="m-xs">{label}</div>
                <div
                    style={{
                        fontWeight: 600,
                        overflowWrap: 'anywhere',
                        whiteSpace: 'pre-line',
                    }}
                >
                    {children}
                </div>
            </div>
        </div>
    );
}

export default function KirimShow({ delivery: d, can_ship, urls }: Props) {
    const [confirm, setConfirm] = useState(false);
    const [shipping, setShipping] = useState(false);
    const shipped = d.status === 'shipped';

    const ship = () =>
        router.post(
            urls.ship,
            {},
            {
                onStart: () => setShipping(true),
                onFinish: () => {
                    setShipping(false);
                    setConfirm(false);
                },
            },
        );

    return (
        <>
            <Head title={d.number} />
            <Header
                title={d.number}
                subtitle={d.order}
                back={urls.index}
                right={
                    <Chip tone={shipped ? 'green' : 'amber'}>
                        {shipped ? 'Terkirim' : 'Menunggu'}
                    </Chip>
                }
            />

            <Card>
                <div className="m-row m-gap12">
                    <Tile icon={IconTruckDelivery} tone="blue" />
                    <div className="m-grow">
                        <div className="m-h3">{d.customer.name}</div>
                        <div
                            className="m-s m-mt4"
                            style={{ overflowWrap: 'anywhere' }}
                        >
                            {d.customer.address ?? 'Alamat belum dicatat'}
                        </div>
                    </div>
                </div>
                <div className="m-row m-gap10 m-mt12">
                    <Btn
                        small
                        variant="soft"
                        icon={IconNavigation}
                        href={d.customer.maps_url}
                        external
                    >
                        Peta
                    </Btn>
                    {d.customer.phone_href && (
                        <Btn
                            small
                            variant="line"
                            icon={IconPhone}
                            href={d.customer.phone_href}
                            external
                            sameTab
                        >
                            Telepon
                        </Btn>
                    )}
                </div>
            </Card>

            <Section title="Barang yang dikirim" />
            <div className="m-list">
                {d.lines.map((l) => (
                    <Card key={l.id}>
                        <div
                            className="m-row m-between m-gap10"
                            style={{ alignItems: 'flex-start' }}
                        >
                            <div className="m-h3 m-grow">{l.description}</div>
                            <div style={{ textAlign: 'right', flex: 'none' }}>
                                <span
                                    className="m-num"
                                    style={{ fontSize: 30, lineHeight: 1 }}
                                >
                                    {qty(l.qty)}
                                </span>
                                <span className="m-xs"> {l.unit}</span>
                            </div>
                        </div>
                        {l.batch && (
                            <div className="m-s m-mt6">Batch {l.batch}</div>
                        )}
                        {l.serials.length > 0 && (
                            <div className="m-mt10">
                                <div
                                    className="m-xs"
                                    style={{ marginBottom: 6 }}
                                >
                                    Nomor seri yang harus dikirim (
                                    {l.serials.length})
                                </div>
                                <SerialList serials={l.serials} />
                            </div>
                        )}
                    </Card>
                ))}
            </div>

            <Section title="Rincian" />
            <div className="m-card m-flat">
                <Fact label="Tanggal kirim">
                    {hariTanggal(d.delivery_date, {
                        weekday: 'long',
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                    })}
                </Fact>
                <Fact label="Gudang asal">{d.warehouse}</Fact>
                {d.carrier && <Fact label="Ekspedisi">{d.carrier}</Fact>}
                {d.vehicle_no && (
                    <Fact label="No. kendaraan">{d.vehicle_no}</Fact>
                )}
                {d.driver && <Fact label="Pengemudi">{d.driver}</Fact>}
                {d.received_by && (
                    <Fact label="Diterima oleh">{d.received_by}</Fact>
                )}
                {d.notes && <Fact label="Catatan">{d.notes}</Fact>}
            </div>

            <div className="m-row m-gap10 m-mt16">
                <Btn
                    small
                    variant="line"
                    icon={IconFileText}
                    href={urls.pdf}
                    external
                >
                    Surat jalan PDF
                </Btn>
                <Btn
                    small
                    variant="line"
                    icon={IconFileText}
                    href={urls.bast}
                    external
                >
                    BAST PDF
                </Btn>
            </div>
            <div className="m-mt12">
                <DesktopLink href={urls.desktop} />
            </div>

            {can_ship && (
                <>
                    <Dock>
                        <Btn onClick={() => setConfirm(true)}>Kirim barang</Btn>
                    </Dock>
                    <Sheet
                        open={confirm}
                        onClose={() => !shipping && setConfirm(false)}
                        title="Kirim barang?"
                    >
                        <div className="m-s">
                            Stok di {d.warehouse} berkurang, nomor seri tercatat
                            terjual dengan garansinya, dan jurnal harga pokok
                            dibuat. Surat jalan yang sudah dikirim tidak bisa
                            diubah.
                        </div>
                        <div className="m-col m-gap10 m-mt16">
                            <Btn loading={shipping} onClick={ship}>
                                Ya, kirim {d.number}
                            </Btn>
                            <Btn
                                variant="line"
                                disabled={shipping}
                                onClick={() => setConfirm(false)}
                            >
                                Batal
                            </Btn>
                        </div>
                    </Sheet>
                </>
            )}
            {!can_ship && !shipped && (
                <Note tone="amber">
                    Anda hanya bisa melihat surat jalan ini.
                </Note>
            )}
        </>
    );
}

KirimShow.layout = mobileLayout({ nav: false, dock: true });
