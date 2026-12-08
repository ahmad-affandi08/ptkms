import { Head, Link } from '@inertiajs/react';
import { Alert, Anchor, Button, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { DocTable, QUOTATION_STATUS, Totals, qty } from '../shared';

type Props = {
    quotation: {
        id: number;
        number: string;
        subject: string | null;
        status: string;
        approval_level: string;
        approval_note: string | null;
        quote_date: string;
        valid_until: string;
        customer: { name: string; url: string };
        contact: string | null;
        opportunity: { title: string; url: string } | null;
        owner: string | null;
        approver: string | null;
        approved_at: string | null;
        terms: string | null;
        notes: string | null;
        subtotal: number;
        discount_total: number;
        tax_total: number;
        total: number;
        currency: string;
        exchange_rate: number;
        max_discount: number;
        required_level: 'none' | 'manager' | 'director';
        margin: { pct: number; cost: number } | null;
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
    actions: {
        edit: boolean;
        submit: boolean;
        decide: boolean;
        sent: boolean;
        answer: boolean;
        duplicate: boolean;
        cancel: boolean;
    };
    urls: Record<
        | 'index'
        | 'edit'
        | 'pdf'
        | 'submit'
        | 'approve'
        | 'send_back'
        | 'sent'
        | 'accept'
        | 'decline'
        | 'duplicate'
        | 'cancel',
        string
    >;
};

const LEVEL = {
    none: 'Tanpa persetujuan',
    manager: 'Manajer',
    director: 'Direktur',
};

export default function QuotationShow({
    quotation: q,
    lines,
    actions,
    urls,
}: Props) {
    return (
        <>
            <Head title={q.number} />
            <PageHeader
                title={q.number}
                description={q.subject ?? undefined}
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Penawaran', url: urls.index },
                    { label: q.number },
                ]}
                actions={
                    <>
                        {actions.edit && (
                            <Button component={Link} href={urls.edit}>
                                Ubah
                            </Button>
                        )}
                        <ActionButton
                            label="PDF"
                            url={urls.pdf}
                            method="get"
                            newTab
                            icon="printer"
                        />
                        {actions.submit && (
                            <ActionButton
                                label="Ajukan"
                                url={urls.submit}
                                icon="send"
                                confirm="Diskon diperiksa terhadap batas Anda. Di atas batas, penawaran menunggu persetujuan atasan."
                            />
                        )}
                        {actions.decide && (
                            <>
                                <ActionButton
                                    label="Setujui"
                                    url={urls.approve}
                                    icon="check"
                                    color="green"
                                    fields={[
                                        {
                                            name: 'note',
                                            label: 'Catatan (opsional)',
                                        },
                                    ]}
                                />
                                <ActionButton
                                    label="Kembalikan"
                                    url={urls.send_back}
                                    icon="arrow-back-up"
                                    color="red"
                                    fields={[
                                        {
                                            name: 'note',
                                            label: 'Alasan',
                                            required: true,
                                        },
                                    ]}
                                />
                            </>
                        )}
                        {actions.sent && (
                            <ActionButton
                                label="Tandai terkirim"
                                url={urls.sent}
                                icon="mail"
                                color="blue"
                            />
                        )}
                        {actions.answer && (
                            <>
                                <ActionButton
                                    label="Diterima pelanggan"
                                    url={urls.accept}
                                    icon="check"
                                    color="green"
                                    fields={[
                                        {
                                            name: 'make_order',
                                            label: 'Buat pesanan penjualan sekarang',
                                            type: 'switch',
                                            defaultValue: true,
                                        },
                                        {
                                            name: 'po_no',
                                            label: 'No. PO pelanggan',
                                        },
                                        {
                                            name: 'po_date',
                                            label: 'Tanggal PO',
                                            type: 'date',
                                        },
                                    ]}
                                />
                                <ActionButton
                                    label="Ditolak pelanggan"
                                    url={urls.decline}
                                    icon="x"
                                    color="red"
                                    fields={[
                                        {
                                            name: 'reason',
                                            label: 'Alasan (opsional)',
                                        },
                                    ]}
                                />
                            </>
                        )}
                        {actions.duplicate && (
                            <ActionButton
                                label="Salin"
                                url={urls.duplicate}
                                icon="plus"
                            />
                        )}
                        {actions.cancel && (
                            <ActionButton
                                label="Batalkan"
                                url={urls.cancel}
                                color="gray"
                                confirm="Batalkan penawaran ini?"
                            />
                        )}
                    </>
                }
            />
            {q.status === 'pending_approval' && (
                <Alert color="orange" mb="md" variant="light">
                    Menunggu persetujuan {LEVEL[q.required_level].toLowerCase()}{' '}
                    (diskon tertinggi {q.max_discount}%).
                </Alert>
            )}
            {q.status === 'draft' && q.approval_note && (
                <Alert color="red" mb="md" variant="light" title="Dikembalikan">
                    {q.approval_note}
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
                                    value={q.status}
                                    map={QUOTATION_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Pelanggan',
                            value: (
                                <Anchor component={Link} href={q.customer.url}>
                                    {q.customer.name}
                                </Anchor>
                            ),
                        },
                        { label: 'Kontak (Up.)', value: q.contact },
                        {
                            label: 'Tanggal',
                            value: <DateText value={q.quote_date} />,
                        },
                        {
                            label: 'Berlaku sampai',
                            value: <DateText value={q.valid_until} />,
                        },
                        { label: 'Sales', value: q.owner },
                        {
                            label: 'Prospek terkait',
                            value: q.opportunity && (
                                <Anchor
                                    component={Link}
                                    href={q.opportunity.url}
                                >
                                    {q.opportunity.title}
                                </Anchor>
                            ),
                        },
                        {
                            label: 'Persetujuan',
                            value: q.approver ? (
                                <>
                                    {q.approver} (
                                    <DateText value={q.approved_at} time />)
                                </>
                            ) : (
                                LEVEL[q.approval_level as keyof typeof LEVEL]
                            ),
                        },
                        ...(q.approval_note && q.status !== 'draft'
                            ? [
                                  {
                                      label: 'Catatan persetujuan',
                                      value: q.approval_note,
                                  },
                              ]
                            : []),
                    ]}
                />
            </Section>
            <Section title="Barang & jasa" flush>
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
                                    currency={q.currency}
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
                            label: 'PPN',
                            align: 'right',
                            render: (l) =>
                                l.tax_rate ? `${qty(l.tax_rate)}%` : '—',
                        },
                        {
                            label: 'Jumlah',
                            align: 'right',
                            render: (l) => (
                                <Money
                                    value={l.line_total}
                                    currency={q.currency}
                                />
                            ),
                        },
                    ]}
                />
                <Totals
                    currency={q.currency}
                    rows={[
                        { label: 'Subtotal', value: q.subtotal },
                        { label: 'Diskon', value: q.discount_total },
                        { label: 'PPN', value: q.tax_total },
                        { label: 'Total', value: q.total, strong: true },
                    ]}
                />
                {q.margin && (
                    <Text size="sm" c="dimmed" px="md" pb="sm" ta="right">
                        Margin {q.margin.pct}% (harga pokok{' '}
                        <Money value={q.margin.cost} />)
                    </Text>
                )}
            </Section>
            <Section title="Syarat & catatan">
                <KeyValue
                    columns={1}
                    items={[
                        {
                            label: 'Syarat & ketentuan',
                            value: q.terms && (
                                <span className="whitespace-pre-line">
                                    {q.terms}
                                </span>
                            ),
                        },
                        {
                            label: 'Catatan internal',
                            value: q.notes && (
                                <span className="whitespace-pre-line">
                                    {q.notes}
                                </span>
                            ),
                        },
                    ]}
                />
            </Section>
        </>
    );
}
