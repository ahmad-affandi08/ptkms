import { Head, Link } from '@inertiajs/react';
import { Alert, Anchor, Button, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { formatCurrency } from '@/admin/lib/format';
import { BILL_STATUS, LinesTable, PAYMENT_STATUS } from '../shared';
import type { PricedLine } from '../shared';

type Bill = {
    id: number;
    number: string;
    status: string;
    raw_status: string;
    supplier: string;
    supplier_invoice_no: string;
    tax_invoice_no: string | null;
    purchase_order: { number: string; url: string } | null;
    bill_date: string;
    due_date: string;
    hold_reason: string | null;
    void_reason: string | null;
    variance: number;
    notes: string | null;
    subtotal: number;
    discount_total: number;
    tax_total: number;
    total: number;
    currency: string;
    exchange_rate: number;
    paid_total: number;
    outstanding: number;
    lines: (PricedLine & { id: number })[];
    returns: {
        id: number;
        number: string;
        date: string;
        total: number;
        currency: string;
        url: string;
    }[];
    payments: {
        id: number;
        number: string;
        status: string;
        amount: number;
        url: string;
    }[];
};

type Abilities = {
    use_credit: boolean;
    return: boolean;
    edit: boolean;
    post: boolean;
    delete: boolean;
    release: boolean;
    tax_number: boolean;
    void: boolean;
};

export default function SupplierBillShow({
    bill: b,
    abilities,
    credit_available,
    tolerance_pct,
    urls,
}: {
    bill: Bill;
    abilities: Abilities;
    credit_available: number;
    tolerance_pct: number;
    urls: Record<
        | 'index'
        | 'use_credit'
        | 'return'
        | 'edit'
        | 'post'
        | 'destroy'
        | 'release'
        | 'tax_number'
        | 'void',
        string
    >;
}) {
    return (
        <>
            <Head title={`Tagihan ${b.number}`} />
            <PageHeader
                title={b.number}
                description={`Faktur ${b.supplier_invoice_no}`}
                breadcrumbs={[
                    { label: 'Utang Usaha' },
                    { label: 'Tagihan Pemasok', url: urls.index },
                ]}
                actions={
                    <>
                        {abilities.edit && (
                            <Button
                                component={Link}
                                href={urls.edit}
                                variant="default"
                            >
                                Ubah
                            </Button>
                        )}
                        {abilities.post && (
                            <ActionButton
                                label="Posting"
                                url={urls.post}
                                icon="check"
                                color="green"
                                variant="filled"
                                confirm={{
                                    title: 'Posting tagihan',
                                    message: `Tagihan dicocokkan dengan barang yang diterima dan harga pesanan, lalu terkunci. Selisih harga di atas ${tolerance_pct}% menahan tagihan.`,
                                    confirmLabel: 'Posting',
                                }}
                            />
                        )}
                        {abilities.use_credit && (
                            <ActionButton
                                label="Pakai piutang pemasok"
                                url={urls.use_credit}
                                icon="wallet"
                                modalTitle={`Pakai piutang ke pemasok (tersedia ${formatCurrency(credit_available, b.currency)})`}
                                fields={[
                                    {
                                        name: 'amount',
                                        label: `Jumlah (${b.currency})`,
                                        type: 'number',
                                        required: true,
                                        defaultValue: Math.min(
                                            credit_available,
                                            b.outstanding,
                                        ),
                                    },
                                    {
                                        name: 'used_on',
                                        label: 'Tanggal',
                                        type: 'date',
                                        required: true,
                                        defaultValue: new Date()
                                            .toISOString()
                                            .slice(0, 10),
                                    },
                                ]}
                            />
                        )}
                        {abilities.return && (
                            <ActionButton
                                label="Retur"
                                url={urls.return}
                                method="get"
                                icon="arrow-back-up"
                            />
                        )}
                        {abilities.release && (
                            <ActionButton
                                label="Lepas tahanan"
                                url={urls.release}
                                icon="lock-open"
                                color="orange"
                                fields={[
                                    {
                                        name: 'note',
                                        label: 'Alasan melepas',
                                        required: true,
                                    },
                                ]}
                            />
                        )}
                        {abilities.tax_number && (
                            <ActionButton
                                label="No. faktur pajak"
                                url={urls.tax_number}
                                method="put"
                                fields={[
                                    {
                                        name: 'tax_invoice_no',
                                        label: 'No. faktur pajak masukan',
                                        defaultValue: b.tax_invoice_no ?? '',
                                    },
                                ]}
                            />
                        )}
                        {abilities.void && (
                            <ActionButton
                                label="Batalkan tagihan"
                                url={urls.void}
                                color="red"
                                confirm="Barang pada tagihan ini bisa ditagih ulang. Tagihan yang sudah dibayar tidak bisa dibatalkan."
                                fields={[
                                    {
                                        name: 'reason',
                                        label: 'Alasan',
                                        required: true,
                                    },
                                ]}
                            />
                        )}
                        {abilities.delete && (
                            <ActionButton
                                label="Hapus"
                                url={urls.destroy}
                                method="delete"
                                confirm="Hapus draf tagihan ini?"
                            />
                        )}
                    </>
                }
            />
            {b.hold_reason && b.raw_status === 'hold' && (
                <Alert color="orange" title="Tagihan ditahan" mb="md">
                    {b.hold_reason} Pihak berwenang (bukan yang memposting)
                    dapat melepasnya.
                </Alert>
            )}
            {b.void_reason && (
                <Alert color="gray" title="Tagihan dibatalkan" mb="md">
                    {b.void_reason}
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
                                    value={b.status}
                                    map={BILL_STATUS}
                                />
                            ),
                        },
                        { label: 'Pemasok', value: b.supplier },
                        {
                            label: 'Pesanan pembelian',
                            value: b.purchase_order ? (
                                <Anchor
                                    component={Link}
                                    href={b.purchase_order.url}
                                >
                                    {b.purchase_order.number}
                                </Anchor>
                            ) : (
                                'Tanpa pesanan (biaya langsung)'
                            ),
                        },
                        {
                            label: 'Tanggal faktur',
                            value: <DateText value={b.bill_date} long />,
                        },
                        {
                            label: 'Jatuh tempo',
                            value: <DateText value={b.due_date} long />,
                        },
                        {
                            label: 'No. faktur pajak masukan',
                            value: b.tax_invoice_no,
                        },
                        {
                            label: 'Selisih harga dari pesanan',
                            value:
                                b.variance !== 0 ? (
                                    <Money
                                        value={b.variance}
                                        currency={b.currency}
                                        colorize
                                    />
                                ) : null,
                        },
                        { label: 'Catatan', value: b.notes, wide: true },
                    ]}
                />
            </Section>
            <Section title="Rincian tagihan" flush>
                <LinesTable lines={b.lines} currency={b.currency} />
                <div className="p-3 text-right md:p-4">
                    <Text size="sm">
                        Jumlah{' '}
                        <Money
                            value={b.subtotal - b.discount_total}
                            currency={b.currency}
                        />{' '}
                        · PPN{' '}
                        <Money value={b.tax_total} currency={b.currency} />
                    </Text>
                    <Text fw={700}>
                        Total <Money value={b.total} currency={b.currency} />
                    </Text>
                    <Text size="sm">
                        Dibayar{' '}
                        <Money value={b.paid_total} currency={b.currency} /> ·
                        Sisa{' '}
                        <Money value={b.outstanding} currency={b.currency} />
                    </Text>
                </div>
            </Section>
            {b.returns.length > 0 && (
                <Section title="Retur" flush>
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Nomor</Table.Th>
                                <Table.Th>Tanggal</Table.Th>
                                <Table.Th ta="right">Total</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {b.returns.map((r) => (
                                <Table.Tr key={r.id}>
                                    <Table.Td>
                                        <Anchor component={Link} href={r.url}>
                                            {r.number}
                                        </Anchor>
                                    </Table.Td>
                                    <Table.Td>{r.date}</Table.Td>
                                    <Table.Td ta="right">
                                        <Money
                                            value={r.total}
                                            currency={b.currency}
                                        />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Section>
            )}
            {b.payments.length > 0 && (
                <Section title="Pembayaran" flush>
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Nomor</Table.Th>
                                <Table.Th>Status</Table.Th>
                                <Table.Th ta="right">Jumlah</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {b.payments.map((p) => (
                                <Table.Tr key={p.id}>
                                    <Table.Td>
                                        <Anchor component={Link} href={p.url}>
                                            {p.number}
                                        </Anchor>
                                    </Table.Td>
                                    <Table.Td>
                                        <StatusBadge
                                            value={p.status}
                                            map={PAYMENT_STATUS}
                                        />
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        <Money
                                            value={p.amount}
                                            currency={b.currency}
                                        />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Section>
            )}
        </>
    );
}
