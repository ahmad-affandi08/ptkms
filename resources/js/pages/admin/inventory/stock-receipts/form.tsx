import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Autocomplete,
    Button,
    Group,
    SimpleGrid,
    TagsInput,
    Text,
} from '@mantine/core';
import {
    ActionButton,
    DateField,
    LinesField,
    NumberField,
    MoneyField,
    PageHeader,
    Section,
    SelectField,
    TextareaField,
    TextField,
} from '@/admin/components';

type Line = {
    purchase_order_line_id: number | null;
    item_id: string;
    qty: number | '';
    unit_cost: number | '';
    batch_no: string;
    expiry_date: string;
    serials: string[];
};

type Option = { value: string; label: string };
type ItemOption = Option & { tracking: string; cost: number };

type Receipt = {
    id: number | null;
    number: string | null;
    warehouse_id: string;
    received_on: string;
    supplier_name: string;
    supplier_doc_no: string;
    notes: string;
    purchase_order: string | null;
    lines: Line[];
};

export default function StockReceiptForm({
    receipt,
    items,
    warehouses,
    suppliers,
    urls,
}: {
    receipt: Receipt;
    items: ItemOption[];
    warehouses: Option[];
    suppliers: string[];
    urls: {
        index: string;
        save: string;
        post: string | null;
        destroy: string | null;
    };
}) {
    const form = useForm({
        warehouse_id: receipt.warehouse_id,
        received_on: receipt.received_on,
        supplier_name: receipt.supplier_name,
        supplier_doc_no: receipt.supplier_doc_no,
        notes: receipt.notes,
        lines: receipt.lines,
    });
    const editing = receipt.id !== null;
    const trackingOf = (id: string) =>
        items.find((i) => i.value === id)?.tracking;

    return (
        <>
            <Head
                title={
                    editing ? `Penerimaan ${receipt.number}` : 'Terima barang'
                }
            />
            <PageHeader
                title={
                    editing ? `Penerimaan ${receipt.number}` : 'Terima barang'
                }
                breadcrumbs={[
                    { label: 'Stok & Pengiriman' },
                    { label: 'Penerimaan Barang', url: urls.index },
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
                                        title: 'Posting penerimaan',
                                        message:
                                            'Barang masuk ke stok dan dokumen terkunci. Salah input dikoreksi lewat Penyesuaian Stok. Simpan perubahan lebih dulu bila ada.',
                                        confirmLabel: 'Posting',
                                    }}
                                />
                            )}
                            {urls.destroy && (
                                <ActionButton
                                    label="Hapus"
                                    url={urls.destroy}
                                    method="delete"
                                    confirm="Hapus draf penerimaan ini?"
                                />
                            )}
                        </>
                    )
                }
            />
            {receipt.purchase_order && (
                <Alert variant="light" color="blue" mb="md">
                    Dibuat dari pesanan pembelian{' '}
                    <strong>{receipt.purchase_order}</strong>. Atur jumlah,
                    batch, dan nomor seri sesuai barang yang datang.
                </Alert>
            )}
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
                <Section title="Penerimaan">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="warehouse_id"
                            label="Gudang"
                            options={warehouses}
                            required
                            allowDeselect={false}
                        />
                        <DateField
                            form={form}
                            name="received_on"
                            label="Tanggal terima"
                            required
                        />
                        <Autocomplete
                            name="supplier_name"
                            label="Pemasok"
                            data={suppliers}
                            value={form.data.supplier_name}
                            onChange={(v) => form.setData('supplier_name', v)}
                            error={form.errors.supplier_name}
                            limit={20}
                        />
                        <TextField
                            form={form}
                            name="supplier_doc_no"
                            label="No. surat jalan / faktur pemasok"
                        />
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan"
                            minRows={2}
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
                <Section title="Barang diterima" flush>
                    <LinesField<Line>
                        form={form}
                        min={1}
                        addLabel="Tambah barang"
                        newLine={() => ({
                            purchase_order_line_id: null,
                            item_id: '',
                            qty: 1,
                            unit_cost: '',
                            batch_no: '',
                            expiry_date: '',
                            serials: [],
                        })}
                        columns={[
                            {
                                key: 'item',
                                label: 'Barang',
                                render: (c) => (
                                    <SelectField
                                        form={form}
                                        name={c.path('item_id')}
                                        options={items}
                                        aria-label="Barang"
                                        placeholder="Pilih barang"
                                        onValueChange={(v) =>
                                            c.patch({
                                                item_id: v ?? '',
                                                unit_cost:
                                                    c.row.unit_cost === '' ||
                                                    c.row
                                                        .purchase_order_line_id ===
                                                        null
                                                        ? (items.find(
                                                              (i) =>
                                                                  i.value === v,
                                                          )?.cost ?? 0)
                                                        : c.row.unit_cost,
                                            })
                                        }
                                    />
                                ),
                            },
                            {
                                key: 'qty',
                                label: 'Jumlah',
                                width: 110,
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
                                key: 'cost',
                                label: 'Harga beli / unit',
                                width: 170,
                                render: (c) => (
                                    <MoneyField
                                        form={form}
                                        name={c.path('unit_cost')}
                                        aria-label="Harga beli per unit"
                                    />
                                ),
                            },
                            {
                                key: 'track',
                                label: 'Batch / nomor seri',
                                width: 280,
                                render: (c) => {
                                    const tracking = trackingOf(c.row.item_id);

                                    if (tracking === 'batch') {
                                        return (
                                            <Group
                                                gap="xs"
                                                wrap="nowrap"
                                                align="flex-start"
                                            >
                                                <TextField
                                                    form={form}
                                                    name={c.path('batch_no')}
                                                    aria-label="No. batch"
                                                    placeholder="No. batch"
                                                    maxLength={64}
                                                />
                                                <DateField
                                                    form={form}
                                                    name={c.path('expiry_date')}
                                                    aria-label="Kedaluwarsa"
                                                    placeholder="Kedaluwarsa"
                                                    clearable
                                                />
                                            </Group>
                                        );
                                    }

                                    if (tracking === 'serial') {
                                        return (
                                            <TagsInput
                                                aria-label="Nomor seri"
                                                placeholder="Satu nomor seri per unit; Enter tiap nomor"
                                                value={c.row.serials}
                                                onChange={(v) =>
                                                    c.patch({ serials: v })
                                                }
                                                error={
                                                    (
                                                        form.errors as Record<
                                                            string,
                                                            string | undefined
                                                        >
                                                    )[c.path('serials')]
                                                }
                                            />
                                        );
                                    }

                                    return (
                                        <Text size="sm" c="dimmed">
                                            -
                                        </Text>
                                    );
                                },
                            },
                        ]}
                    />
                </Section>
                <Group justify="flex-end">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Simpan draf
                    </Button>
                </Group>
            </form>
        </>
    );
}
