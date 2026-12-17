import { Head, Link, useForm } from '@inertiajs/react';
import { Anchor, Button, Group, Modal, Stack } from '@mantine/core';
import { useDisclosure } from '@mantine/hooks';
import {
    ActionButton,
    DateField,
    DateText,
    KeyValue,
    Money,
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    StatusBadge,
    TextField,
} from '@/admin/components';
import { formatCurrency, toIsoDate } from '@/admin/lib/format';
import { DocTable, PAYMENT_STATUS, Totals, qty } from '../shared';

type Props = {
    invoice: {
        id: number;
        number: string;
        status: string;
        payment_status: string;
        customer: string;
        invoice_date: string;
        due_date: string;
        tax_invoice_no: string | null;
        notes: string | null;
        void_reason: string | null;
        order: { number: string; url: string | null } | null;
        delivery: string | null;
        subtotal: number;
        discount_total: number;
        tax_total: number;
        total: number;
        currency: string;
        exchange_rate: number;
        paid_total: number;
        outstanding: number;
    };
    lines: {
        id: number;
        description: string;
        qty: number;
        unit: string;
        unit_price: number;
        discount_pct: number;
        tax_rate: number;
        line_total: number;
    }[];
    payments: {
        id: number;
        paid_on: string;
        amount: number;
        method: string;
        reference: string | null;
        receipt_url: string | null;
    }[];
    returns: {
        id: number;
        number: string;
        date: string;
        total: number;
        currency: string;
        url: string;
    }[];
    methods: Record<string, string>;
    accounts: Record<string, string>;
    credit_available: number;
    rates: Record<string, number>;
    actions: {
        use_credit: boolean;
        return: boolean;
        tax_no: boolean;
        take_tax_no: boolean;
        void: boolean;
        pay: boolean;
    };
    urls: {
        index: string;
        pdf: string;
        use_credit: string;
        return: string;
        update: string;
        void: string;
        pay: string;
        take_tax_no: string;
    };
};

function PaymentButton({
    outstanding,
    currency,
    rate,
    methods,
    accounts,
    url,
}: {
    outstanding: number;
    currency: string;
    rate: number | undefined;
    methods: Record<string, string>;
    accounts: Record<string, string>;
    url: string;
}) {
    const [opened, { open, close }] = useDisclosure(false);
    const form = useForm({
        amount: outstanding as number | '',
        paid_on: toIsoDate(new Date()),
        method: 'transfer',
        account_id: '',
        reference: '',
        exchange_rate: '' as number | '',
    });
    const foreign = currency !== 'IDR';

    return (
        <>
            <Button onClick={open}>Catat pembayaran</Button>
            <Modal
                opened={opened}
                onClose={close}
                title="Catat pembayaran"
                size="md"
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(url, {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                close();
                            },
                        });
                    }}
                >
                    <Stack gap="md">
                        <MoneyField
                            form={form}
                            name="amount"
                            label={`Jumlah (${currency})`}
                            required
                            min={0.01}
                            description={`Sisa tagihan ${formatCurrency(outstanding, currency)}`}
                        />
                        {foreign && (
                            <NumberField
                                form={form}
                                name="exchange_rate"
                                label={`Kurs terima (Rp per 1 ${currency})`}
                                min={0}
                                decimalScale={6}
                                description={
                                    rate
                                        ? `Kosongkan untuk kurs tanggal bayar (terbaru Rp ${rate.toLocaleString('id-ID')}). Selisih dengan kurs faktur menjadi laba/rugi selisih kurs.`
                                        : 'Kurs belum diisi di Mata Uang & Kurs; isi di sini.'
                                }
                            />
                        )}
                        <DateField
                            form={form}
                            name="paid_on"
                            label="Tanggal bayar"
                            required
                            maxDate={new Date()}
                        />
                        <SelectField
                            form={form}
                            name="method"
                            label="Cara"
                            options={methods}
                            required
                            allowDeselect={false}
                        />
                        <SelectField
                            form={form}
                            name="account_id"
                            label="Masuk ke akun kas/bank"
                            placeholder="Otomatis menurut cara bayar"
                            options={accounts}
                            clearable
                        />
                        <TextField
                            form={form}
                            name="reference"
                            label="Referensi (no. transfer / giro)"
                        />
                    </Stack>
                    <Group justify="flex-end" mt="lg" gap="xs">
                        <Button
                            variant="default"
                            onClick={close}
                            disabled={form.processing}
                        >
                            Batal
                        </Button>
                        <Button type="submit" loading={form.processing}>
                            Catat pembayaran
                        </Button>
                    </Group>
                </form>
            </Modal>
        </>
    );
}

export default function InvoiceShow({
    invoice: i,
    lines,
    payments,
    returns,
    methods,
    accounts,
    credit_available,
    rates,
    actions,
    urls,
}: Props) {
    return (
        <>
            <Head title={i.number} />
            <PageHeader
                title={i.number}
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Faktur Penjualan', url: urls.index },
                    { label: i.number },
                ]}
                actions={
                    <>
                        {actions.pay && (
                            <PaymentButton
                                outstanding={i.outstanding}
                                currency={i.currency}
                                rate={rates[i.currency]}
                                methods={methods}
                                accounts={accounts}
                                url={urls.pay}
                            />
                        )}
                        {actions.use_credit && (
                            <ActionButton
                                label="Pakai saldo kredit"
                                url={urls.use_credit}
                                icon="wallet"
                                modalTitle={`Pakai saldo kredit pelanggan (tersedia ${formatCurrency(credit_available, i.currency)})`}
                                fields={[
                                    {
                                        name: 'amount',
                                        label: `Jumlah (${i.currency})`,
                                        type: 'number',
                                        required: true,
                                        defaultValue: Math.min(
                                            credit_available,
                                            i.outstanding,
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
                        {actions.return && (
                            <ActionButton
                                label="Retur"
                                url={urls.return}
                                method="get"
                                icon="arrow-back-up"
                            />
                        )}
                        <ActionButton
                            label="PDF"
                            url={urls.pdf}
                            method="get"
                            newTab
                            icon="printer"
                        />
                        {actions.take_tax_no && (
                            <ActionButton
                                label="Ambil nomor faktur pajak"
                                url={urls.take_tax_no}
                                icon="id"
                                confirm={{
                                    message:
                                        'Nomor seri berikutnya dipakai untuk faktur ini dan tidak bisa dikembalikan, meskipun faktur nanti dibatalkan.',
                                    confirmLabel: 'Ambil nomor',
                                }}
                            />
                        )}
                        {actions.tax_no && (
                            <ActionButton
                                label="No. faktur pajak"
                                url={urls.update}
                                method="put"
                                icon="id"
                                fields={[
                                    {
                                        name: 'tax_invoice_no',
                                        label: 'No. faktur pajak',
                                        description:
                                            'Boleh diisi manual dari e-Faktur/Coretax. Tidak boleh sama dengan faktur lain.',
                                        defaultValue: i.tax_invoice_no ?? '',
                                    },
                                    {
                                        name: 'notes',
                                        label: 'Catatan di faktur',
                                        type: 'textarea',
                                        defaultValue: i.notes ?? '',
                                    },
                                ]}
                            />
                        )}
                        {actions.void && (
                            <ActionButton
                                label="Batalkan faktur"
                                url={urls.void}
                                icon="x"
                                color="red"
                                confirm={{
                                    message:
                                        'Barang pada faktur ini bisa difakturkan ulang. Faktur dengan pembayaran tidak bisa dibatalkan.',
                                    confirmLabel: 'Batalkan faktur',
                                }}
                                fields={[
                                    {
                                        name: 'reason',
                                        label: 'Alasan',
                                        required: true,
                                    },
                                ]}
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
                                    value={i.payment_status}
                                    map={PAYMENT_STATUS}
                                />
                            ),
                        },
                        { label: 'Pelanggan', value: i.customer },
                        {
                            label: 'Pesanan / surat jalan',
                            value: [
                                i.order ? (
                                    i.order.url ? (
                                        <Anchor
                                            key="o"
                                            component={Link}
                                            href={i.order.url}
                                        >
                                            {i.order.number}
                                        </Anchor>
                                    ) : (
                                        i.order.number
                                    )
                                ) : null,
                                i.delivery,
                            ]
                                .filter(Boolean)
                                .map((v, k) => (
                                    <span key={k}>
                                        {k > 0 && ' · '}
                                        {v}
                                    </span>
                                )),
                        },
                        {
                            label: 'Tanggal',
                            value: <DateText value={i.invoice_date} />,
                        },
                        {
                            label: 'Jatuh tempo',
                            value: <DateText value={i.due_date} />,
                        },
                        { label: 'No. faktur pajak', value: i.tax_invoice_no },
                        ...(i.void_reason
                            ? [
                                  {
                                      label: 'Alasan pembatalan',
                                      value: i.void_reason,
                                      wide: true,
                                  },
                              ]
                            : []),
                        { label: 'Catatan', value: i.notes, wide: true },
                    ]}
                />
            </Section>
            <Section title="Rincian" flush>
                <DocTable
                    rows={lines}
                    columns={[
                        { label: 'Deskripsi', render: (l) => l.description },
                        {
                            label: 'Jumlah',
                            align: 'right',
                            render: (l) => `${qty(l.qty)} ${l.unit}`,
                        },
                        {
                            label: 'Harga satuan',
                            align: 'right',
                            render: (l) => (
                                <Money
                                    value={l.unit_price}
                                    currency={i.currency}
                                />
                            ),
                        },
                        {
                            label: 'Diskon',
                            align: 'right',
                            render: (l) =>
                                l.discount_pct
                                    ? `${qty(l.discount_pct)}%`
                                    : '—',
                        },
                        {
                            label: 'Jumlah (setelah diskon)',
                            align: 'right',
                            render: (l) => (
                                <Money
                                    value={l.line_total}
                                    currency={i.currency}
                                />
                            ),
                        },
                    ]}
                />
                <Totals
                    currency={i.currency}
                    rows={[
                        { label: 'Subtotal', value: i.subtotal },
                        { label: 'Diskon', value: i.discount_total },
                        { label: 'PPN', value: i.tax_total },
                        { label: 'Total', value: i.total, strong: true },
                        { label: 'Dibayar', value: i.paid_total },
                        {
                            label: 'Sisa tagihan',
                            value: i.outstanding,
                            strong: true,
                        },
                    ]}
                />
            </Section>
            <Section title="Pembayaran" flush>
                <DocTable
                    rows={payments}
                    empty="Belum ada pembayaran."
                    columns={[
                        {
                            label: 'Tanggal',
                            render: (p) => <DateText value={p.paid_on} />,
                        },
                        {
                            label: 'Jumlah',
                            align: 'right',
                            render: (p) => (
                                <Money value={p.amount} currency={i.currency} />
                            ),
                        },
                        {
                            label: 'Cara',
                            render: (p) => methods[p.method] ?? p.method,
                        },
                        {
                            label: 'Referensi',
                            render: (p) => p.reference ?? '—',
                        },
                        {
                            label: '',
                            align: 'right',
                            render: (p) =>
                                p.receipt_url && (
                                    <Anchor
                                        href={p.receipt_url}
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        Kwitansi
                                    </Anchor>
                                ),
                        },
                    ]}
                />
            </Section>
            {returns.length > 0 && (
                <Section title="Retur" flush>
                    <DocTable
                        rows={returns}
                        empty="Belum ada retur."
                        columns={[
                            {
                                label: 'Nomor',
                                render: (r) => (
                                    <Anchor component={Link} href={r.url}>
                                        {r.number}
                                    </Anchor>
                                ),
                            },
                            {
                                label: 'Tanggal',
                                render: (r) => <DateText value={r.date} />,
                            },
                            {
                                label: 'Total',
                                align: 'right',
                                render: (r) => (
                                    <Money
                                        value={r.total}
                                        currency={i.currency}
                                    />
                                ),
                            },
                        ]}
                    />
                </Section>
            )}
        </>
    );
}
