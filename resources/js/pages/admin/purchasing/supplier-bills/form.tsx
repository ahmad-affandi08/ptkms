import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Anchor,
    Button,
    Group,
    SimpleGrid,
    Stack,
    Text,
} from '@mantine/core';
import {
    ActionButton,
    CurrencyFields,
    DateField,
    LinesField,
    Money,
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextareaField,
    TextField,
} from '@/admin/components';
import { totalsOf } from '../shared';

type Line = {
    purchase_order_line_id: number | null;
    account_id: string;
    description: string;
    qty: number | '';
    unit: string;
    unit_price: number | '';
    discount_pct: number | '';
    tax_rate: number | '';
};
type Option = { value: string; label: string };

export default function SupplierBillForm({
    bill,
    suppliers,
    accounts,
    tolerance_pct,
    ppn_rate,
    currencies,
    rates,
    urls,
}: {
    bill: {
        id: number | null;
        number: string | null;
        supplier_id: string;
        supplier_invoice_no: string;
        tax_invoice_no: string;
        bill_date: string;
        due_date: string;
        notes: string;
        purchase_order: { number: string; url: string } | null;
        currency: string;
        exchange_rate: number | '';
        lines: Line[];
    };
    currencies: Record<string, string>;
    rates: Record<string, number>;
    suppliers: Option[];
    accounts: Option[];
    tolerance_pct: number;
    ppn_rate: number;
    urls: {
        index: string;
        save: string;
        post: string | null;
        destroy: string | null;
    };
}) {
    const form = useForm({
        supplier_id: bill.supplier_id,
        supplier_invoice_no: bill.supplier_invoice_no,
        tax_invoice_no: bill.tax_invoice_no,
        bill_date: bill.bill_date,
        due_date: bill.due_date,
        notes: bill.notes,
        currency: bill.currency,
        exchange_rate: bill.exchange_rate,
        lines: bill.lines,
    });
    const editing = bill.id !== null;
    const t = totalsOf(form.data.lines);
    const title = editing
        ? `Ubah tagihan ${bill.number}`
        : 'Catat tagihan tanpa pesanan';

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Pembelian' },
                    { label: 'Tagihan Pemasok', url: urls.index },
                ]}
                actions={
                    editing && (
                        <>
                            {urls.post && (
                                <ActionButton
                                    label="Posting"
                                    url={urls.post}
                                    icon="check"
                                    color="green"
                                    variant="filled"
                                    confirm={{
                                        title: 'Posting tagihan',
                                        message:
                                            'Tagihan dicocokkan dengan barang yang diterima dan harga pesanan, lalu terkunci. Selisih harga di atas toleransi menahan tagihan. Simpan perubahan lebih dulu bila ada.',
                                        confirmLabel: 'Posting',
                                    }}
                                />
                            )}
                            {urls.destroy && (
                                <ActionButton
                                    label="Hapus"
                                    url={urls.destroy}
                                    method="delete"
                                    confirm="Hapus draf tagihan ini?"
                                />
                            )}
                        </>
                    )
                }
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (editing) {
                        form.put(urls.save);
                    } else {
                        form.post(urls.save);
                    }
                }}
            >
                <Section title="Faktur pemasok">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="supplier_id"
                            label="Pemasok"
                            options={suppliers}
                            required
                            allowDeselect={false}
                            disabled={!!bill.purchase_order}
                        />
                        <TextField
                            form={form}
                            name="supplier_invoice_no"
                            label="No. faktur pemasok"
                            required
                            maxLength={80}
                        />
                        <div>
                            <Text size="sm" fw={500}>
                                Pesanan pembelian
                            </Text>
                            <Text size="sm">
                                {bill.purchase_order ? (
                                    <Anchor
                                        component={Link}
                                        href={bill.purchase_order.url}
                                    >
                                        {bill.purchase_order.number}
                                    </Anchor>
                                ) : (
                                    'Tanpa pesanan (biaya langsung)'
                                )}
                            </Text>
                        </div>
                        <TextField
                            form={form}
                            name="tax_invoice_no"
                            label="No. faktur pajak masukan"
                        />
                        <DateField
                            form={form}
                            name="bill_date"
                            label="Tanggal faktur"
                            required
                        />
                        <DateField
                            form={form}
                            name="due_date"
                            label="Jatuh tempo"
                            clearable
                            description="Kosongkan: mengikuti termin pemasok."
                        />
                        <CurrencyFields
                            form={form}
                            currencies={currencies}
                            rates={rates}
                            lockCurrency={!!bill.purchase_order}
                        />
                    </SimpleGrid>
                </Section>
                <Section title="Rincian tagihan" flush>
                    <LinesField<Line>
                        form={form}
                        min={1}
                        addLabel="Tambah baris"
                        newLine={() => ({
                            purchase_order_line_id: null,
                            account_id: '',
                            description: '',
                            qty: 1,
                            unit: 'unit',
                            unit_price: '',
                            discount_pct: 0,
                            tax_rate: ppn_rate,
                        })}
                        columns={[
                            {
                                key: 'account',
                                label: 'Akun biaya',
                                width: 220,
                                render: (c) =>
                                    c.row.purchase_order_line_id ? (
                                        <Text size="sm" c="dimmed">
                                            Persediaan (dari pesanan)
                                        </Text>
                                    ) : (
                                        <SelectField
                                            form={form}
                                            name={c.path('account_id')}
                                            options={accounts}
                                            aria-label="Akun biaya"
                                            placeholder="Biaya bawaan"
                                            clearable
                                        />
                                    ),
                            },
                            {
                                key: 'description',
                                label: 'Deskripsi',
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('description')}
                                        aria-label="Deskripsi"
                                        maxLength={255}
                                    />
                                ),
                            },
                            {
                                key: 'qty',
                                label: 'Jumlah',
                                width: 100,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('qty')}
                                        aria-label="Jumlah"
                                        min={0}
                                    />
                                ),
                            },
                            {
                                key: 'unit',
                                label: 'Satuan',
                                width: 90,
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('unit')}
                                        aria-label="Satuan"
                                        maxLength={16}
                                    />
                                ),
                            },
                            {
                                key: 'price',
                                label: 'Harga',
                                width: 150,
                                render: (c) => (
                                    <MoneyField
                                        form={form}
                                        name={c.path('unit_price')}
                                        aria-label="Harga"
                                    />
                                ),
                            },
                            {
                                key: 'disc',
                                label: 'Diskon (%)',
                                width: 90,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('discount_pct')}
                                        aria-label="Diskon persen"
                                        min={0}
                                        max={100}
                                    />
                                ),
                            },
                            {
                                key: 'tax',
                                label: 'PPN (%)',
                                width: 90,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('tax_rate')}
                                        aria-label="PPN persen"
                                        min={0}
                                        max={100}
                                    />
                                ),
                            },
                        ]}
                        footer={() => (
                            <Stack gap={2} align="flex-end" p="xs">
                                <Text size="sm">
                                    Jumlah{' '}
                                    <Money
                                        value={t.net}
                                        currency={form.data.currency}
                                    />{' '}
                                    · PPN{' '}
                                    <Money
                                        value={t.tax}
                                        currency={form.data.currency}
                                    />
                                </Text>
                                <Text fw={700}>
                                    Total{' '}
                                    <Money
                                        value={t.total}
                                        currency={form.data.currency}
                                    />
                                </Text>
                                <Text size="xs" c="dimmed">
                                    Harga yang berbeda dari pesanan lebih dari{' '}
                                    {tolerance_pct}% menahan tagihan saat
                                    diposting.
                                </Text>
                            </Stack>
                        )}
                    />
                </Section>
                <Section>
                    <TextareaField
                        form={form}
                        name="notes"
                        label="Catatan"
                        minRows={2}
                    />
                </Section>
                {form.errors.lines && (
                    <Alert color="red" mb="md">
                        {form.errors.lines}
                    </Alert>
                )}
                <Group justify="flex-end">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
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
