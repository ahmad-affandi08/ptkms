import { Head, Link } from '@inertiajs/react';
import { Anchor, Table } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { PAYMENT_STATUS } from '../shared';

type Payment = {
    id: number;
    number: string;
    status: string;
    supplier: string;
    paid_on: string;
    method: string;
    account: string | null;
    reference: string | null;
    amount: number;
    currency: string;
    exchange_rate: number;
    amount_base: number;
    creator: string | null;
    approved_at: string | null;
    notes: string | null;
    allocations: {
        id: number;
        number: string;
        supplier_invoice_no: string;
        amount: number;
        url: string;
    }[];
};

export default function SupplierPaymentShow({
    payment: p,
    abilities,
    urls,
}: {
    payment: Payment;
    abilities: { approve: boolean; cancel: boolean };
    urls: { index: string; approve: string; cancel: string };
}) {
    return (
        <>
            <Head title={`Pembayaran ${p.number}`} />
            <PageHeader
                title={p.number}
                breadcrumbs={[
                    { label: 'Utang Usaha' },
                    { label: 'Pembayaran Pemasok', url: urls.index },
                ]}
                actions={
                    <>
                        {abilities.approve && (
                            <ActionButton
                                label="Setujui dan bayar"
                                url={urls.approve}
                                icon="check"
                                color="green"
                                variant="filled"
                                confirm={{
                                    title: 'Setujui pembayaran',
                                    message:
                                        'Tagihan diperiksa ulang dan ditandai terbayar. Pastikan transfer atau giro sudah Anda siapkan sesuai rekening pemasok.',
                                    confirmLabel: 'Setujui dan bayar',
                                }}
                            />
                        )}
                        {abilities.cancel && (
                            <ActionButton
                                label="Batalkan"
                                url={urls.cancel}
                                icon="x"
                                color="red"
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
                                    value={p.status}
                                    map={PAYMENT_STATUS}
                                />
                            ),
                        },
                        { label: 'Pemasok', value: p.supplier },
                        {
                            label: 'Jumlah',
                            value: (
                                <Money value={p.amount} currency={p.currency} />
                            ),
                        },
                        ...(p.currency !== 'IDR'
                            ? [
                                  {
                                      label: 'Kurs pembayaran',
                                      value: `1 ${p.currency} = Rp ${p.exchange_rate.toLocaleString('id-ID')}`,
                                  },
                                  {
                                      label: 'Uang keluar (rupiah)',
                                      value: <Money value={p.amount_base} />,
                                  },
                              ]
                            : []),
                        {
                            label: 'Tanggal bayar',
                            value: <DateText value={p.paid_on} long />,
                        },
                        { label: 'Cara bayar', value: p.method },
                        { label: 'Akun kas/bank', value: p.account },
                        { label: 'Referensi', value: p.reference },
                        { label: 'Diajukan oleh', value: p.creator },
                        {
                            label: 'Disetujui pada',
                            value: p.approved_at ? (
                                <DateText value={p.approved_at} time />
                            ) : null,
                        },
                        { label: 'Catatan', value: p.notes, wide: true },
                    ]}
                />
            </Section>
            <Section title="Tagihan yang dibayar" flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Tagihan</Table.Th>
                            <Table.Th>No. faktur pemasok</Table.Th>
                            <Table.Th ta="right">Jumlah</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {p.allocations.map((a) => (
                            <Table.Tr key={a.id}>
                                <Table.Td>
                                    <Anchor component={Link} href={a.url}>
                                        {a.number}
                                    </Anchor>
                                </Table.Td>
                                <Table.Td>{a.supplier_invoice_no}</Table.Td>
                                <Table.Td ta="right">
                                    <Money
                                        value={a.amount}
                                        currency={p.currency}
                                    />
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
        </>
    );
}
