import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid, Text } from '@mantine/core';
import {
    ActionButton,
    DateField,
    LinesField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';

type Line = { item_id: string; batch_id: string; qty_diff: number | '' };
type Option = { value: string; label: string };
type ItemOption = Option & { tracking: string };

export default function StockAdjustmentForm({
    adjustment,
    items,
    batches,
    warehouses,
    urls,
}: {
    adjustment: {
        id: number | null;
        number: string | null;
        warehouse_id: string;
        adjusted_on: string;
        reason: string;
        lines: Line[];
    };
    items: ItemOption[];
    batches: Record<string, Option[]>;
    warehouses: Option[];
    urls: {
        index: string;
        save: string;
        post: string | null;
        destroy: string | null;
    };
}) {
    const form = useForm({
        warehouse_id: adjustment.warehouse_id,
        adjusted_on: adjustment.adjusted_on,
        reason: adjustment.reason,
        lines: adjustment.lines,
    });
    const editing = adjustment.id !== null;
    const title = editing
        ? `Penyesuaian ${adjustment.number}`
        : 'Buat penyesuaian stok';

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Stok & Pengiriman' },
                    { label: 'Penyesuaian Stok', url: urls.index },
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
                                        title: 'Posting penyesuaian',
                                        message:
                                            'Stok berubah sesuai selisih dan dokumen terkunci. Simpan perubahan lebih dulu bila ada.',
                                        confirmLabel: 'Posting',
                                    }}
                                />
                            )}
                            {urls.destroy && (
                                <ActionButton
                                    label="Hapus"
                                    url={urls.destroy}
                                    method="delete"
                                    confirm="Hapus draf penyesuaian ini?"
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
                <Section title="Penyesuaian">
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
                            name="adjusted_on"
                            label="Tanggal"
                            required
                        />
                        <TextField
                            form={form}
                            name="reason"
                            label="Alasan"
                            required
                            maxLength={200}
                            placeholder="Mis. Opname akhir tahun, barang rusak"
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
                <Section
                    title="Selisih stok"
                    description="Barang bernomor seri berubah lewat penerimaan barang."
                    flush
                >
                    <LinesField<Line>
                        form={form}
                        min={1}
                        addLabel="Tambah barang"
                        newLine={() => ({
                            item_id: '',
                            batch_id: '',
                            qty_diff: '',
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
                                                batch_id: '',
                                            })
                                        }
                                    />
                                ),
                            },
                            {
                                key: 'batch',
                                label: 'Batch',
                                width: 200,
                                render: (c) =>
                                    items.find((i) => i.value === c.row.item_id)
                                        ?.tracking === 'batch' ? (
                                        <SelectField
                                            form={form}
                                            name={c.path('batch_id')}
                                            options={
                                                batches[c.row.item_id] ?? []
                                            }
                                            aria-label="Batch"
                                            placeholder="Pilih batch"
                                        />
                                    ) : (
                                        <Text size="sm" c="dimmed">
                                            -
                                        </Text>
                                    ),
                            },
                            {
                                key: 'diff',
                                label: 'Selisih (+ lebih / - kurang)',
                                width: 190,
                                render: (c) => (
                                    <NumberField
                                        form={form}
                                        name={c.path('qty_diff')}
                                        aria-label="Selisih"
                                        allowNegative
                                        placeholder="Mis. -3"
                                    />
                                ),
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
