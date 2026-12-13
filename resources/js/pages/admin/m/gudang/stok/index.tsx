import { Head, router } from '@inertiajs/react';
import {
    IconAlertTriangle,
    IconBoxSeam,
    IconSearch,
} from '@tabler/icons-react';
import { useEffect, useRef, useState } from 'react';
import {
    Card,
    Chip,
    Empty,
    Header,
    Note,
    Section,
    mobileLayout,
} from '@/admin/mobile';
import { ScanButton, qty } from '../_parts';

type Item = {
    id: number;
    sku: string;
    name: string;
    description: string;
    unit: string;
    tracking: string;
    total: number;
    min_stock: number | null;
    low: boolean;
    warehouses: { name: string; qty: number }[];
    serial: {
        serial_no: string;
        status: string;
        warehouse: string | null;
    } | null;
    url: string;
};

type Props = {
    q: string;
    mode: 'cari' | 'minimum';
    items: Item[];
    more: boolean;
    limit: number;
    urls: { index: string; home: string };
};

function ItemCard({ item }: { item: Item }) {
    return (
        <Card href={item.url}>
            <div className="m-row m-gap12" style={{ alignItems: 'flex-start' }}>
                <div className="m-grow">
                    <div className="m-xs">{item.sku}</div>
                    <div className="m-h3" style={{ marginTop: 2 }}>
                        {item.name}
                    </div>
                    {item.description && (
                        <div className="m-s m-mt4">{item.description}</div>
                    )}
                </div>
                <div style={{ textAlign: 'right', flex: 'none' }}>
                    <div
                        className="m-num"
                        style={{
                            fontSize: 32,
                            lineHeight: 1,
                            color: item.low ? 'var(--red)' : 'var(--ink)',
                        }}
                    >
                        {qty(item.total)}
                    </div>
                    <div className="m-xs m-mt4">{item.unit}</div>
                </div>
            </div>
            {(item.low || item.serial) && (
                <div
                    className="m-row m-gap6 m-mt10"
                    style={{ flexWrap: 'wrap' }}
                >
                    {item.low && (
                        <Chip tone="red">
                            Di bawah minimum ({qty(item.min_stock)})
                        </Chip>
                    )}
                    {item.serial && (
                        <Chip tone="blue">
                            SN {item.serial.serial_no} · {item.serial.status}
                            {item.serial.warehouse
                                ? ` · ${item.serial.warehouse}`
                                : ''}
                        </Chip>
                    )}
                </div>
            )}
            {item.warehouses.length > 0 && (
                <div className="m-s m-mt10">
                    {item.warehouses
                        .map((w) => `${w.name}: ${qty(w.qty)}`)
                        .join(' · ')}
                </div>
            )}
        </Card>
    );
}

export default function StokIndex({
    q,
    mode,
    items,
    more,
    limit,
    urls,
}: Props) {
    const [term, setTerm] = useState(q);
    const [loading, setLoading] = useState(false);
    const first = useRef(true);

    // Cari otomatis sebentar setelah berhenti mengetik; hasil pindaian dicari langsung (lewat `term`).
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        if (term.trim() === q) {
            return;
        }

        const timer = setTimeout(
            () =>
                router.get(
                    urls.index,
                    term.trim() === '' ? {} : { q: term.trim() },
                    {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                        only: ['q', 'mode', 'items', 'more'],
                        onStart: () => setLoading(true),
                        onFinish: () => setLoading(false),
                    },
                ),
            350,
        );

        return () => clearTimeout(timer);
    }, [term, q, urls.index]);

    return (
        <>
            <Head title="Cek stok" />
            <Header title="Cek stok" back={urls.home} />
            <div className="m-row m-gap10 m-mt8">
                <label
                    className="m-field m-grow m-row m-gap10"
                    style={{
                        display: 'flex',
                        minHeight: 56,
                        alignItems: 'center',
                    }}
                >
                    <IconSearch size={22} color="var(--s5)" />
                    <input
                        type="search"
                        enterKeyHint="search"
                        value={term}
                        onChange={(e) => setTerm(e.target.value)}
                        placeholder="Nama, SKU, model, atau nomor seri"
                        aria-label="Cari barang"
                        autoComplete="off"
                        style={{ marginTop: 0 }}
                    />
                </label>
                <ScanButton onScan={setTerm} />
            </div>
            <div
                className="m-mt16"
                aria-busy={loading}
                style={{ opacity: loading ? 0.6 : 1 }}
            >
                {mode === 'minimum' && items.length > 0 && (
                    <Section title="Di bawah stok minimum" />
                )}
                <div className="m-list">
                    {items.map((i) => (
                        <ItemCard key={i.id} item={i} />
                    ))}
                </div>
                {items.length === 0 &&
                    (mode === 'cari' ? (
                        <Empty
                            icon={IconBoxSeam}
                            title="Barang tidak ditemukan"
                            text={`Tidak ada barang aktif yang cocok dengan "${q}".`}
                        />
                    ) : (
                        <Empty
                            icon={IconBoxSeam}
                            title="Tidak ada stok di bawah minimum"
                            text="Ketik nama, SKU, model, atau nomor seri untuk mencari barang."
                        />
                    ))}
                {more && (
                    <div className="m-mt12">
                        <Note tone="amber" icon={IconAlertTriangle}>
                            Menampilkan {limit} barang pertama. Perjelas
                            pencarian untuk mempersempit.
                        </Note>
                    </div>
                )}
            </div>
        </>
    );
}

StokIndex.layout = mobileLayout({ nav: true });
