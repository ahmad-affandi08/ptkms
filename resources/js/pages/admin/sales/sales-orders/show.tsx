import { Head, Link } from '@inertiajs/react';
import { Alert, Anchor, Button } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import {
    DELIVERY_STATUS,
    DocTable,
    ORDER_STATUS,
    PAYMENT_STATUS,
    Totals,
    qty,
} from '../shared';

type Props = {
    order: {
        id: number;
        number: string;
        status: string;
        order_date: string;
        customer_po_no: string | null;
        customer_po_date: string | null;
        delivery_address: string | null;
        notes: string | null;
        customer: string;
        owner: string | null;
        quotation: { number: string; url: string | null } | null;
        subtotal: number;
        discount_total: number;
        tax_total: number;
        total: number;
        currency: string;
        exchange_rate: number;
        credit_warning: string | null;
    };
    lines: {
        id: number;
        description: string;
        qty: number;
        unit: string;
        qty_delivered: number;
        qty_invoiced: number;
        unit_price: number;
        discount_pct: number;
        tax_rate: number;
        line_total: number;
    }[];
    deliveries: {
        id: number;
        number: string;
        status: string;
        date: string;
        url: string;
    }[];
    invoices: {
        id: number;
        number: string;
        payment_status: string;
        total: number;
        currency: string;
        url: string;
    }[];
    actions: { deliver: boolean; edit: boolean; cancel: boolean };
    urls: { index: string; deliver: string; update: string; cancel: string };
};

export default function SalesOrderShow({
    order: o,
    lines,
    deliveries,
    invoices,
    actions,
    urls,
}: Props) {
    return (
        <>
            <Head title={o.number} />
            <PageHeader
                title={o.number}
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Pesanan Penjualan', url: urls.index },
                    { label: o.number },
                ]}
                actions={
                    <>
                        {actions.deliver && (
                            <Button
                                component={Link}
                                href={urls.deliver}
                                color="green"
                            >
                                Buat surat jalan
                            </Button>
                        )}
                        {actions.edit && (
                            <ActionButton
                                label="Ubah PO / alamat"
                                url={urls.update}
                                method="put"
                                icon="pencil"
                                fields={[
                                    {
                                        name: 'customer_po_no',
                                        label: 'No. PO pelanggan',
                                        defaultValue: o.customer_po_no ?? '',
                                    },
                                    {
                                        name: 'customer_po_date',
                                        label: 'Tanggal PO',
                                        type: 'date',
                                        defaultValue: o.customer_po_date ?? '',
                                    },
                                    {
                                        name: 'delivery_address',
                                        label: 'Alamat pengiriman',
                                        type: 'textarea',
                                        defaultValue: o.delivery_address ?? '',
                                    },
                                    {
                                        name: 'notes',
                                        label: 'Catatan',
                                        type: 'textarea',
                                        defaultValue: o.notes ?? '',
                                    },
                                ]}
                            />
                        )}
                        {actions.cancel && (
                            <ActionButton
                                label="Batalkan"
                                url={urls.cancel}
                                color="red"
                                confirm="Batalkan pesanan ini?"
                            />
                        )}
                    </>
                }
            />
            {o.credit_warning && (
                <Alert
                    color="orange"
                    mb="md"
                    variant="light"
                    title="Peringatan batas kredit"
                >
                    {o.credit_warning}
                </Alert>
            )}
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={o.status}
                                    map={ORDER_STATUS}
                                />
                            ),
                        },
                        { label: 'Pelanggan', value: o.customer },
                        {
                            label: 'Tanggal',
                            value: <DateText value={o.order_date} />,
                        },
                        {
                            label: 'Dari penawaran',
                            value:
                                o.quotation &&
                                (o.quotation.url ? (
                                    <Anchor
                                        component={Link}
                                        href={o.quotation.url}
                                    >
                                        {o.quotation.number}
                                    </Anchor>
                                ) : (
                                    o.quotation.number
                                )),
                        },
                        { label: 'No. PO pelanggan', value: o.customer_po_no },
                        {
                            label: 'Tanggal PO',
                            value: o.customer_po_date && (
                                <DateText value={o.customer_po_date} />
                            ),
                        },
                        { label: 'Sales', value: o.owner },
                        {
                            label: 'Alamat pengiriman',
                            value: o.delivery_address,
                            wide: true,
                        },
                        { label: 'Catatan', value: o.notes, wide: true },
                    ]}
                />
            </Section>
            <Section title="Barang & jasa" flush>
                <DocTable
                    rows={lines}
                    columns={[
                        { label: 'Deskripsi', render: (l) => l.description },
                        {
                            label: 'Dipesan',
                            align: 'right',
                            render: (l) => `${qty(l.qty)} ${l.unit}`,
                        },
                        {
                            label: 'Terkirim',
                            align: 'right',
                            render: (l) => qty(l.qty_delivered),
                        },
                        {
                            label: 'Difakturkan',
                            align: 'right',
                            render: (l) => qty(l.qty_invoiced),
                        },
                        {
                            label: 'Harga satuan',
                            align: 'right',
                            render: (l) => (
                                <Money
                                    value={l.unit_price}
                                    currency={o.currency}
                                />
                            ),
                        },
                        {
                            label: 'Jumlah',
                            align: 'right',
                            render: (l) => (
                                <Money
                                    value={l.line_total}
                                    currency={o.currency}
                                />
                            ),
                        },
                    ]}
                />
                <Totals
                    currency={o.currency}
                    rows={[
                        { label: 'Subtotal', value: o.subtotal },
                        { label: 'Diskon', value: o.discount_total },
                        { label: 'PPN', value: o.tax_total },
                        { label: 'Total', value: o.total, strong: true },
                    ]}
                />
            </Section>
            <Section title="Surat jalan" flush>
                <DocTable
                    rows={deliveries}
                    empty="Belum ada surat jalan."
                    columns={[
                        {
                            label: 'Nomor',
                            render: (d) => (
                                <Anchor component={Link} href={d.url}>
                                    {d.number}
                                </Anchor>
                            ),
                        },
                        {
                            label: 'Tanggal',
                            render: (d) => <DateText value={d.date} />,
                        },
                        {
                            label: 'Status',
                            render: (d) => (
                                <StatusBadge
                                    value={d.status}
                                    map={DELIVERY_STATUS}
                                />
                            ),
                        },
                    ]}
                />
            </Section>
            <Section title="Faktur" flush>
                <DocTable
                    rows={invoices}
                    empty="Belum ada faktur."
                    columns={[
                        {
                            label: 'Nomor',
                            render: (i) => (
                                <Anchor component={Link} href={i.url}>
                                    {i.number}
                                </Anchor>
                            ),
                        },
                        {
                            label: 'Status',
                            render: (i) => (
                                <StatusBadge
                                    value={i.payment_status}
                                    map={PAYMENT_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Total',
                            align: 'right',
                            render: (i) => (
                                <Money value={i.total} currency={i.currency} />
                            ),
                        },
                    ]}
                />
            </Section>
        </>
    );
}
