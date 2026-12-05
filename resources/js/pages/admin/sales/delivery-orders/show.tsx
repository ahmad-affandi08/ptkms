import { Head, Link } from '@inertiajs/react';
import { Anchor, Badge, Button } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { DELIVERY_STATUS, DocTable, qty } from '../shared';

type Props = {
    delivery: {
        id: number;
        number: string;
        status: string;
        delivery_date: string;
        warehouse: string;
        carrier: string | null;
        vehicle_no: string | null;
        driver: string | null;
        received_by: string | null;
        notes: string | null;
        customer: string;
        order: { number: string; url: string | null };
    };
    lines: {
        id: number;
        description: string;
        qty: number;
        unit: string;
        batch: string | null;
        serials: string[];
    }[];
    urls: {
        index: string;
        pdf: string;
        bast: string;
        edit_url: string | null;
        delete_url: string | null;
        ship_url: string | null;
        invoice_url: string | null;
    };
};

export default function DeliveryOrderShow({ delivery: d, lines, urls }: Props) {
    return (
        <>
            <Head title={d.number} />
            <PageHeader
                title={d.number}
                breadcrumbs={[
                    { label: 'Stok & Pengiriman' },
                    { label: 'Surat Jalan', url: urls.index },
                    { label: d.number },
                ]}
                actions={
                    <>
                        {urls.edit_url && (
                            <Button component={Link} href={urls.edit_url}>
                                Ubah
                            </Button>
                        )}
                        {urls.ship_url && (
                            <ActionButton
                                label="Kirim"
                                url={urls.ship_url}
                                icon="truck"
                                color="green"
                                confirm={{
                                    message:
                                        'Stok keluar dari gudang, nomor seri tercatat terjual dengan garansi, dan pesanan diperbarui. Tidak bisa dibatalkan.',
                                    confirmLabel: 'Kirim',
                                }}
                            />
                        )}
                        {urls.invoice_url && (
                            <ActionButton
                                label="Buat faktur"
                                url={urls.invoice_url}
                                icon="file-invoice"
                            />
                        )}
                        <ActionButton
                            label="Surat jalan PDF"
                            url={urls.pdf}
                            method="get"
                            newTab
                            icon="printer"
                        />
                        <ActionButton
                            label="Cetak BAST"
                            url={urls.bast}
                            method="get"
                            newTab
                            icon="certificate"
                        />
                        {urls.delete_url && (
                            <ActionButton
                                label="Hapus"
                                url={urls.delete_url}
                                method="delete"
                                confirm="Hapus surat jalan draf ini?"
                            />
                        )}
                    </>
                }
            />
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={d.status}
                                    map={DELIVERY_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Pesanan',
                            value: d.order.url ? (
                                <Anchor component={Link} href={d.order.url}>
                                    {d.order.number}
                                </Anchor>
                            ) : (
                                d.order.number
                            ),
                        },
                        { label: 'Pelanggan', value: d.customer },
                        {
                            label: 'Tanggal kirim',
                            value: <DateText value={d.delivery_date} />,
                        },
                        { label: 'Gudang asal', value: d.warehouse },
                        { label: 'Ekspedisi / pengirim', value: d.carrier },
                        { label: 'No. kendaraan', value: d.vehicle_no },
                        { label: 'Pengemudi', value: d.driver },
                        { label: 'Diterima oleh', value: d.received_by },
                        { label: 'Catatan', value: d.notes, wide: true },
                    ]}
                />
            </Section>
            <Section title="Barang dikirim" flush>
                <DocTable
                    rows={lines}
                    columns={[
                        { label: 'Barang', render: (l) => l.description },
                        {
                            label: 'Jumlah',
                            align: 'right',
                            render: (l) => `${qty(l.qty)} ${l.unit}`,
                        },
                        { label: 'Batch', render: (l) => l.batch ?? '—' },
                        {
                            label: 'Nomor seri',
                            render: (l) =>
                                l.serials.length ? (
                                    <span className="inline-flex flex-wrap gap-1">
                                        {l.serials.map((s) => (
                                            <Badge
                                                key={s}
                                                variant="light"
                                                color="gray"
                                            >
                                                {s}
                                            </Badge>
                                        ))}
                                    </span>
                                ) : (
                                    '—'
                                ),
                        },
                    ]}
                />
            </Section>
        </>
    );
}
