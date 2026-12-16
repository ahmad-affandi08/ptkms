import { Head, Link, useForm } from '@inertiajs/react';
import {
    Anchor,
    Button,
    Group,
    Modal,
    Stack,
    Table,
    Text,
} from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DateText,
    FileField,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { formatDate } from '@/admin/lib/format';
import { voucherStatusMap } from '../shared';

type Props = {
    voucher: {
        id: number;
        voucher_no: string;
        voucher_date: string;
        pay_to: string;
        bank_name: string | null;
        amount_in_words: string | null;
        note: string | null;
        total_amount: string;
        status: string;
        maker: string | null;
        checker: string | null;
        signer: string | null;
        items: {
            id: number;
            acc_no: string;
            account_name: string;
            description: string | null;
            amount: string;
        }[];
        files: { key: string; label: string; url: string; name: string }[];
        logs: {
            id: number;
            at: string | null;
            user: string | null;
            action: string;
            status: string;
            note: string | null;
        }[];
    };
    can: { edit: boolean; submit: boolean; review: boolean; sign: boolean };
    statuses: Record<string, string>;
    urls: {
        index: string;
        edit: string;
        submit: string;
        approve: string;
        reject: string;
        sign: string;
    };
};

const QR_TYPES = 'image/jpeg,image/png,image/webp,application/pdf';

/** Modal unggah QR (setujui: opsional, tandatangani: wajib); dikirim sebagai multipart. */
function QrModal({
    title,
    label,
    url,
    required,
    onClose,
}: {
    title: string;
    label: string;
    url: string;
    required: boolean;
    onClose: () => void;
}) {
    const form = useForm({ qr: null as File | null });

    return (
        <Modal opened onClose={onClose} title={title}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(url, {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: onClose,
                    });
                }}
            >
                <Stack gap="md">
                    <FileField
                        form={form}
                        name="qr"
                        label={label}
                        accept={QR_TYPES}
                        required={required}
                    />
                    <Group justify="flex-end">
                        <Button variant="default" onClick={onClose}>
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            color="green"
                            loading={form.processing}
                        >
                            {title}
                        </Button>
                    </Group>
                </Stack>
            </form>
        </Modal>
    );
}

export default function FinanceVoucherShow({
    voucher,
    can,
    statuses,
    urls,
}: Props) {
    const [modal, setModal] = useState<'approve' | 'sign' | null>(null);
    const map = voucherStatusMap(statuses);

    return (
        <>
            <Head title={voucher.voucher_no} />
            <PageHeader
                title={voucher.voucher_no}
                description={<StatusBadge value={voucher.status} map={map} />}
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Voucher Pembayaran', url: urls.index },
                    { label: voucher.voucher_no },
                ]}
                actions={
                    <>
                        {can.edit && (
                            <Button
                                component={Link}
                                href={urls.edit}
                                variant="default"
                            >
                                Ubah
                            </Button>
                        )}
                        {can.submit && (
                            <ActionButton
                                label="Ajukan"
                                url={urls.submit}
                                icon="send"
                                confirm="Setelah diajukan, voucher tidak bisa diubah sampai ditolak pemeriksa."
                            />
                        )}
                        {can.review && (
                            <>
                                <Button
                                    color="green"
                                    onClick={() => setModal('approve')}
                                >
                                    Setujui
                                </Button>
                                <ActionButton
                                    label="Tolak"
                                    url={urls.reject}
                                    icon="x"
                                    color="red"
                                    fields={[
                                        {
                                            name: 'note',
                                            label: 'Alasan penolakan',
                                            type: 'textarea',
                                            required: true,
                                        },
                                    ]}
                                />
                            </>
                        )}
                        {can.sign && (
                            <Button
                                color="green"
                                onClick={() => setModal('sign')}
                            >
                                Tandatangani
                            </Button>
                        )}
                    </>
                }
            />
            <Section title="Voucher">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Tanggal',
                            value: (
                                <DateText value={voucher.voucher_date} long />
                            ),
                        },
                        { label: 'Dibayarkan kepada', value: voucher.pay_to },
                        { label: 'Bank', value: voucher.bank_name },
                        { label: 'Dibuat oleh', value: voucher.maker },
                        { label: 'Diperiksa oleh', value: voucher.checker },
                        { label: 'Ditandatangani oleh', value: voucher.signer },
                        {
                            label: 'Terbilang',
                            value: voucher.amount_in_words,
                            wide: true,
                        },
                        { label: 'Catatan', value: voucher.note, wide: true },
                    ]}
                />
            </Section>
            <Section title="Rincian" flush>
                <Table.ScrollContainer minWidth={560}>
                    <Table verticalSpacing={6} horizontalSpacing="sm">
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>No. akun</Table.Th>
                                <Table.Th>Nama akun</Table.Th>
                                <Table.Th>Keterangan</Table.Th>
                                <Table.Th ta="right">Jumlah</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {voucher.items.map((i) => (
                                <Table.Tr key={i.id}>
                                    <Table.Td>{i.acc_no}</Table.Td>
                                    <Table.Td>{i.account_name}</Table.Td>
                                    <Table.Td>{i.description ?? '-'}</Table.Td>
                                    <Table.Td ta="right">
                                        <Money value={i.amount} />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        <Table.Tfoot>
                            <Table.Tr fw={700}>
                                <Table.Td colSpan={3}>Total</Table.Td>
                                <Table.Td ta="right">
                                    <Money value={voucher.total_amount} />
                                </Table.Td>
                            </Table.Tr>
                        </Table.Tfoot>
                    </Table>
                </Table.ScrollContainer>
            </Section>
            <Section title="Tanda tangan / QR">
                <KeyValue
                    columns={3}
                    items={voucher.files.map((f) => ({
                        label: f.label,
                        value: f.url ? (
                            <Anchor
                                href={f.url}
                                target="_blank"
                                rel="noreferrer"
                            >
                                {f.name}
                            </Anchor>
                        ) : null,
                    }))}
                />
            </Section>
            <Section title="Riwayat" flush>
                <Table.ScrollContainer minWidth={520}>
                    <Table verticalSpacing={6} horizontalSpacing="sm">
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Waktu</Table.Th>
                                <Table.Th>Oleh</Table.Th>
                                <Table.Th>Aksi</Table.Th>
                                <Table.Th>Status</Table.Th>
                                <Table.Th>Catatan</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {voucher.logs.map((l) => (
                                <Table.Tr key={l.id}>
                                    <Table.Td>
                                        {formatDate(l.at, { time: true })}
                                    </Table.Td>
                                    <Table.Td>{l.user ?? '-'}</Table.Td>
                                    <Table.Td>{l.action}</Table.Td>
                                    <Table.Td>{l.status}</Table.Td>
                                    <Table.Td>
                                        <Text size="sm">{l.note ?? '-'}</Text>
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                            {voucher.logs.length === 0 && (
                                <Table.Tr>
                                    <Table.Td colSpan={5} c="dimmed">
                                        Belum ada riwayat.
                                    </Table.Td>
                                </Table.Tr>
                            )}
                        </Table.Tbody>
                    </Table>
                </Table.ScrollContainer>
            </Section>
            {modal === 'approve' && (
                <QrModal
                    title="Setujui"
                    label="QR pemeriksa (opsional)"
                    url={urls.approve}
                    required={false}
                    onClose={() => setModal(null)}
                />
            )}
            {modal === 'sign' && (
                <QrModal
                    title="Tandatangani"
                    label="QR penanda tangan (bukti diterima)"
                    url={urls.sign}
                    required
                    onClose={() => setModal(null)}
                />
            )}
        </>
    );
}
