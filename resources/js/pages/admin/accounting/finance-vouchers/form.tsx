import { Head, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid, Text } from '@mantine/core';
import {
    DateField,
    FileField,
    LinesField,
    Money,
    MoneyField,
    PageHeader,
    Section,
    TextareaField,
    TextField,
} from '@/admin/components';

type Item = {
    id: number | null;
    acc_no: string;
    account_name: string;
    description: string;
    amount: number | '';
};

type Props = {
    voucher: {
        voucher_no: string;
        voucher_date: string;
        pay_to: string;
        bank_name: string;
        amount_in_words: string;
        note: string;
        items: Item[];
        processed_url: string | null;
    };
    company: { name: string; address: string };
    label: string;
    editing: boolean;
    urls: { index: string; save: string };
};

const QR_TYPES = 'image/jpeg,image/png,image/webp,application/pdf';

export default function FinanceVoucherForm({
    voucher,
    company,
    label,
    editing,
    urls,
}: Props) {
    const form = useForm({
        _method: editing ? 'put' : 'post',
        voucher_no: voucher.voucher_no,
        voucher_date: voucher.voucher_date,
        pay_to: voucher.pay_to,
        bank_name: voucher.bank_name,
        amount_in_words: voucher.amount_in_words,
        note: voucher.note,
        items: voucher.items,
        processed: null as File | null,
    });
    const title = editing ? 'Ubah voucher' : 'Buat voucher';

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Voucher Pembayaran', url: urls.index },
                    { label: title },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.save, { forceFormData: true });
                }}
            >
                <Section
                    title="Bank Payment Voucher"
                    description={`${company.name} · ${company.address}`}
                >
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <TextField
                            form={form}
                            name="voucher_no"
                            label="No. voucher"
                            maxLength={64}
                            placeholder="Dibuat otomatis bila kosong"
                        />
                        <DateField
                            form={form}
                            name="voucher_date"
                            label="Tanggal"
                            required
                        />
                        <TextField
                            form={form}
                            name="pay_to"
                            label="Dibayarkan kepada"
                            required
                            maxLength={160}
                        />
                        <TextField
                            form={form}
                            name="bank_name"
                            label="Bank"
                            maxLength={120}
                        />
                    </SimpleGrid>
                    <TextareaField
                        form={form}
                        name="amount_in_words"
                        label="Terbilang (In Words)"
                        mt="sm"
                    />
                </Section>
                <Section title="Rincian">
                    <LinesField<Item>
                        form={form}
                        name="items"
                        min={1}
                        addLabel="Tambah baris"
                        newLine={() => ({
                            id: null,
                            acc_no: '',
                            account_name: '',
                            description: '',
                            amount: '',
                        })}
                        columns={[
                            {
                                key: 'acc_no',
                                label: 'No. akun',
                                width: 130,
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('acc_no')}
                                        aria-label="No. akun"
                                        maxLength={32}
                                    />
                                ),
                            },
                            {
                                key: 'account_name',
                                label: 'Nama akun',
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('account_name')}
                                        aria-label="Nama akun"
                                        maxLength={160}
                                    />
                                ),
                            },
                            {
                                key: 'description',
                                label: 'Keterangan',
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('description')}
                                        aria-label="Keterangan"
                                        maxLength={255}
                                    />
                                ),
                            },
                            {
                                key: 'amount',
                                label: 'Jumlah (Rp)',
                                width: 170,
                                render: (c) => (
                                    <MoneyField
                                        form={form}
                                        name={c.path('amount')}
                                        aria-label="Jumlah"
                                    />
                                ),
                            },
                        ]}
                        footer={(items) => (
                            <Text fw={600} mt="xs">
                                Total:{' '}
                                <Money
                                    value={items.reduce(
                                        (s, i) => s + (Number(i.amount) || 0),
                                        0,
                                    )}
                                />
                            </Text>
                        )}
                    />
                    <TextareaField
                        form={form}
                        name="note"
                        label="Catatan"
                        mt="sm"
                    />
                </Section>
                <Section
                    title="Tanda tangan / QR"
                    description="File QR tiap pihak (JPG, PNG, WEBP atau PDF, maks. 4 MB). Pemeriksa dan penanda tangan mengunggahnya saat menyetujui/menandatangani."
                >
                    <FileField
                        form={form}
                        name="processed"
                        label={label}
                        accept={QR_TYPES}
                        current={voucher.processed_url}
                    />
                </Section>
                <Group justify="flex-end">
                    <Button variant="default" component="a" href={urls.index}>
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
