import { Head, Link } from '@inertiajs/react';
import { Anchor, Button, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { formatNumber } from '@/admin/lib/format';
import { BILL_STATUS, LinesTable, PO_STATUS } from '../shared';
import type { PricedLine } from '../shared';

type Line = PricedLine & {
    id: number;
    qty_received: number;
    qty_billed: number;
};

type Order = {
    id: number;
    number: string;
    status: string;
    subject: string | null;
    supplier: string;
    warehouse: string;
    order_date: string;
    expected_date: string | null;
    creator: string | null;
    approver: string | null;
    approved_at: string | null;
    approval_note: string | null;
    terms: string | null;
    notes: string | null;
    subtotal: number;
    discount_total: number;
    tax_total: number;
    total: number;
    currency: string;
    exchange_rate: number;
    lines: Line[];
    receipts: {
        id: number;
        number: string;
        status: string;
        received_on: string;
        url: string | null;
    }[];
    bills: {
        id: number;
        number: string;
        supplier_invoice_no: string;
        total: number;
        currency: string;
        status: string;
        url: string;
    }[];
};

type Abilities = {
    edit: boolean;
    submit: boolean;
    decide: boolean;
    receive: boolean;
    bill: boolean;
    close: boolean;
    cancel: boolean;
    pdf: boolean;
};

export default function PurchaseOrderShow({
    order: o,
    abilities,
    submit_hint,
    urls,
}: {
    order: Order;
    abilities: Abilities;
    submit_hint: string;
    urls: Record<
        | 'index'
        | 'edit'
        | 'submit'
        | 'approve'
        | 'send_back'
        | 'receive'
        | 'bill'
        | 'close'
        | 'cancel'
        | 'pdf',
        string
    >;
}) {
    return (
        <>
            <Head title={`Pesanan ${o.number}`} />
            <PageHeader
                title={o.number}
                description={o.subject ?? undefined}
                breadcrumbs={[
                    { label: 'Pembelian' },
                    { label: 'Pesanan Pembelian', url: urls.index },
                ]}
                actions={
                    <>
                        {abilities.pdf && (
                            <ActionButton
                                label="PDF"
                                url={urls.pdf}
                                method="get"
                                newTab
                                icon="printer"
                            />
                        )}
                        {abilities.edit && (
                            <Button
                                component={Link}
                                href={urls.edit}
                                variant="default"
                            >
                                Ubah
                            </Button>
                        )}
                        {abilities.submit && (
                            <ActionButton
                                label="Ajukan"
                                url={urls.submit}
                                icon="send"
                                variant="filled"
                                confirm={{
                                    title: 'Ajukan pesanan',
                                    message: submit_hint,
                                    confirmLabel: 'Ajukan',
                                }}
                            />
                        )}
                        {abilities.decide && (
                            <>
                                <ActionButton
                                    label="Setujui"
                                    url={urls.approve}
                                    icon="check"
                                    color="green"
                                    variant="filled"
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
                        {abilities.receive && (
                            <ActionButton
                                label="Terima barang"
                                url={urls.receive}
                                icon="download"
                                color="green"
                                confirm={{
                                    title: 'Terima barang',
                                    message:
                                        'Membuat draf Penerimaan Barang berisi sisa pesanan. Atur jumlah, batch, dan nomor seri, lalu posting.',
                                    confirmLabel: 'Buat draf penerimaan',
                                }}
                            />
                        )}
                        {abilities.bill && (
                            <ActionButton
                                label="Catat tagihan pemasok"
                                url={urls.bill}
                                icon="receipt-2"
                                color="blue"
                                fields={[
                                    {
                                        name: 'supplier_invoice_no',
                                        label: 'No. faktur pemasok',
                                        required: true,
                                    },
                                ]}
                            />
                        )}
                        {abilities.close && (
                            <ActionButton
                                label="Tutup pesanan"
                                url={urls.close}
                                icon="lock"
                                confirm="Sisa barang yang belum datang dianggap tidak akan dikirim pemasok."
                            />
                        )}
                        {abilities.cancel && (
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
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge value={o.status} map={PO_STATUS} />
                            ),
                        },
                        { label: 'Pemasok', value: o.supplier },
                        { label: 'Kirim ke gudang', value: o.warehouse },
                        {
                            label: 'Tanggal pesanan',
                            value: <DateText value={o.order_date} long />,
                        },
                        {
                            label: 'Perkiraan tiba',
                            value: <DateText value={o.expected_date} long />,
                        },
                        { label: 'Dibuat oleh', value: o.creator },
                        {
                            label: 'Disetujui oleh',
                            value: o.approver ? (
                                <>
                                    {o.approver} (
                                    <DateText value={o.approved_at} time />)
                                </>
                            ) : null,
                        },
                        {
                            label: 'Catatan persetujuan',
                            value: o.approval_note,
                            wide: true,
                        },
                    ]}
                />
            </Section>
            <Section title="Barang dipesan" flush>
                <LinesTable
                    currency={o.currency}
                    lines={o.lines}
                    extraHead={
                        <>
                            <Table.Th ta="right">Diterima</Table.Th>
                            <Table.Th ta="right">Ditagih</Table.Th>
                        </>
                    }
                    extraCells={(l) => {
                        const x = l as Line;

                        return (
                            <>
                                <Table.Td ta="right" className="tnum">
                                    {formatNumber(x.qty_received)}
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    {formatNumber(x.qty_billed)}
                                </Table.Td>
                            </>
                        );
                    }}
                />
                <div className="p-3 text-right md:p-4">
                    <Text size="sm">
                        Jumlah{' '}
                        <Money
                            value={o.subtotal - o.discount_total}
                            currency={o.currency}
                        />{' '}
                        · PPN{' '}
                        <Money value={o.tax_total} currency={o.currency} />
                    </Text>
                    <Text fw={700}>
                        Total <Money value={o.total} currency={o.currency} />
                    </Text>
                </div>
            </Section>
            {(o.receipts.length > 0 || o.bills.length > 0) && (
                <Section title="Dokumen terkait">
                    <KeyValue
                        columns={2}
                        items={[
                            {
                                label: 'Penerimaan barang',
                                value: o.receipts.length
                                    ? o.receipts.map((r) => (
                                          <div key={r.id}>
                                              {r.url ? (
                                                  <Anchor
                                                      component={Link}
                                                      href={r.url}
                                                  >
                                                      {r.number}
                                                  </Anchor>
                                              ) : (
                                                  r.number
                                              )}{' '}
                                              (
                                              {r.status === 'posted'
                                                  ? 'diposting'
                                                  : 'draf'}
                                              ,{' '}
                                              <DateText value={r.received_on} />
                                              )
                                          </div>
                                      ))
                                    : null,
                            },
                            {
                                label: 'Tagihan pemasok',
                                value: o.bills.length
                                    ? o.bills.map((b) => (
                                          <div key={b.id}>
                                              <Anchor
                                                  component={Link}
                                                  href={b.url}
                                              >
                                                  {b.number}
                                              </Anchor>{' '}
                                              (faktur {b.supplier_invoice_no}){' '}
                                              <Money
                                                  value={b.total}
                                                  currency={b.currency}
                                              />{' '}
                                              <StatusBadge
                                                  value={b.status}
                                                  map={BILL_STATUS}
                                                  size="xs"
                                              />
                                          </div>
                                      ))
                                    : null,
                            },
                        ]}
                    />
                </Section>
            )}
            {(o.terms || o.notes) && (
                <Section title="Syarat dan catatan">
                    <KeyValue
                        columns={1}
                        items={[
                            {
                                label: 'Syarat pembelian',
                                value: (
                                    <Text
                                        size="sm"
                                        className="whitespace-pre-line"
                                    >
                                        {o.terms}
                                    </Text>
                                ),
                            },
                            { label: 'Catatan internal', value: o.notes },
                        ]}
                    />
                </Section>
            )}
        </>
    );
}
