import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    Card,
    Chip,
    Header,
    Note,
    Section,
    hariTanggal,
    mobileLayout,
    rupiah,
} from '@/admin/mobile';
import { DesktopLink, SerialList, qty, tglJam } from '../_parts';

type Warehouse = { name: string; qty: number };

type Props = {
    item: {
        id: number;
        sku: string;
        name: string;
        description: string;
        unit: string;
        tracking: string;
        tracking_label: string;
        kind: string;
        total: number;
        min_stock: number | null;
        low: boolean;
    };
    warehouses: Warehouse[];
    cost: { avg: number; value: number } | null;
    batches:
        | {
              id: number;
              batch_no: string;
              expiry_date: string | null;
              on_hand: number;
              expired: boolean;
              expiring: boolean;
          }[]
        | null;
    serials: {
        items: { id: number; serial_no: string; warehouse: string | null }[];
        more: boolean;
        focus: {
            serial_no: string;
            status: string;
            status_label: string;
            warehouse: string | null;
            customer: string | null;
            delivered_on: string | null;
            warranty_until: string | null;
        } | null;
    } | null;
    movements: {
        id: number;
        moved_at: string;
        type: string;
        type_label: string;
        qty: number;
        warehouse: string;
        document: string | null;
        batch: string | null;
        serial: string | null;
        user: string | null;
    }[];
    urls: { index: string; desktop: string };
};

const date = (iso: string) =>
    hariTanggal(iso, { day: 'numeric', month: 'short', year: 'numeric' });

function Kv({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="m-kv">
            <span>{label}</span>
            <span>{children}</span>
        </div>
    );
}

export default function StokShow({
    item,
    warehouses,
    cost,
    batches,
    serials,
    movements,
    urls,
}: Props) {
    return (
        <>
            <Head title={item.name} />
            <Header title={item.name} subtitle={item.sku} back={urls.index} />

            <Card>
                <div
                    className="m-row m-between"
                    style={{ alignItems: 'flex-end' }}
                >
                    <div>
                        <div className="m-xs">Total stok</div>
                        <div
                            className="m-num"
                            style={{
                                fontSize: 52,
                                lineHeight: 1,
                                color: item.low ? 'var(--red)' : 'var(--ink)',
                            }}
                        >
                            {qty(item.total)}
                            <span className="m-h3" style={{ marginLeft: 8 }}>
                                {item.unit}
                            </span>
                        </div>
                    </div>
                    <div
                        className="m-col m-gap6"
                        style={{ alignItems: 'flex-end' }}
                    >
                        {item.low && <Chip tone="red">Di bawah minimum</Chip>}
                        {item.min_stock !== null && (
                            <span className="m-xs">
                                Minimum {qty(item.min_stock)}
                            </span>
                        )}
                    </div>
                </div>
                <div className="m-s m-mt10">
                    {[item.description, item.kind, item.tracking_label]
                        .filter(Boolean)
                        .join(' · ')}
                </div>
            </Card>

            <Section title="Stok per gudang" />
            {warehouses.length === 0 ? (
                <Note tone="amber">Belum ada stok di gudang mana pun.</Note>
            ) : (
                <div className="m-card m-flat">
                    {warehouses.map((w) => (
                        <Kv key={w.name} label={w.name}>
                            {qty(w.qty)} {item.unit}
                        </Kv>
                    ))}
                </div>
            )}

            {cost && (
                <>
                    <Section title="Harga pokok" />
                    <div className="m-card m-flat">
                        <Kv label="Rata-rata per satuan">{rupiah(cost.avg)}</Kv>
                        <Kv label="Nilai persediaan">{rupiah(cost.value)}</Kv>
                    </div>
                </>
            )}

            {serials?.focus && (
                <>
                    <Section title={`Nomor seri ${serials.focus.serial_no}`} />
                    <div className="m-card m-flat">
                        <Kv label="Status">{serials.focus.status_label}</Kv>
                        {serials.focus.warehouse && (
                            <Kv label="Gudang">{serials.focus.warehouse}</Kv>
                        )}
                        {serials.focus.customer && (
                            <Kv label="Pelanggan">{serials.focus.customer}</Kv>
                        )}
                        {serials.focus.delivered_on && (
                            <Kv label="Dikirim">
                                {date(serials.focus.delivered_on)}
                            </Kv>
                        )}
                        {serials.focus.warranty_until && (
                            <Kv label="Garansi sampai">
                                {date(serials.focus.warranty_until)}
                            </Kv>
                        )}
                    </div>
                </>
            )}

            {batches && (
                <>
                    <Section title="Batch" />
                    {batches.length === 0 ? (
                        <Note tone="amber">
                            Tidak ada batch yang masih berisi.
                        </Note>
                    ) : (
                        <div className="m-card m-flat">
                            {batches.map((b) => (
                                <div className="m-line" key={b.id}>
                                    <div className="m-grow">
                                        <div style={{ fontWeight: 600 }}>
                                            {b.batch_no}
                                        </div>
                                        <div className="m-xs">
                                            {b.expiry_date
                                                ? `Kedaluwarsa ${date(b.expiry_date)}`
                                                : 'Tanpa tanggal kedaluwarsa'}
                                        </div>
                                    </div>
                                    {b.expired ? (
                                        <Chip tone="red">Kedaluwarsa</Chip>
                                    ) : (
                                        b.expiring && (
                                            <Chip tone="amber">
                                                &lt; 90 hari
                                            </Chip>
                                        )
                                    )}
                                    <span
                                        className="m-num"
                                        style={{ fontSize: 22 }}
                                    >
                                        {qty(b.on_hand)}
                                    </span>
                                </div>
                            ))}
                        </div>
                    )}
                </>
            )}

            {serials && (
                <>
                    <Section
                        title={`Nomor seri di gudang (${serials.items.length}${serials.more ? '+' : ''})`}
                    />
                    {serials.items.length === 0 ? (
                        <Note tone="amber">
                            Tidak ada unit berserial di gudang.
                        </Note>
                    ) : (
                        <SerialList
                            serials={serials.items.map(
                                (s) =>
                                    s.serial_no +
                                    (s.warehouse ? ` · ${s.warehouse}` : ''),
                            )}
                        />
                    )}
                    {serials.more && (
                        <div className="m-mt8 m-s">
                            Hanya 100 pertama yang ditampilkan. Cari nomor seri
                            tertentu lewat kotak cari.
                        </div>
                    )}
                </>
            )}

            <Section title="Pergerakan terakhir" />
            {movements.length === 0 ? (
                <Note tone="amber">Belum ada pergerakan stok.</Note>
            ) : (
                <div className="m-card m-flat">
                    {movements.map((m) => (
                        <div className="m-line" key={m.id}>
                            <div className="m-grow">
                                <div style={{ fontWeight: 600 }}>
                                    {m.type_label}
                                    {m.document ? ` · ${m.document}` : ''}
                                </div>
                                <div className="m-xs">
                                    {[
                                        tglJam(m.moved_at),
                                        m.warehouse,
                                        m.batch && `Batch ${m.batch}`,
                                        m.serial && `SN ${m.serial}`,
                                        m.user,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </div>
                            </div>
                            <span
                                className="m-num"
                                style={{
                                    fontSize: 22,
                                    color: m.qty < 0 ? 'var(--red)' : '#116140',
                                }}
                            >
                                {m.qty > 0 ? '+' : ''}
                                {qty(m.qty)}
                            </span>
                        </div>
                    ))}
                </div>
            )}
            <div className="m-mt16">
                <DesktopLink href={urls.desktop}>
                    Riwayat lengkap di tampilan lengkap
                </DesktopLink>
            </div>
        </>
    );
}

StokShow.layout = mobileLayout({ nav: false });
