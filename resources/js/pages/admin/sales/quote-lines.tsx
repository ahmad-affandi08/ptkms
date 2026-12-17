import { Alert, Paper, Text } from '@mantine/core';
import {
    LinesField,
    Money,
    MoneyField,
    NumberField,
    Section,
    SelectField,
    TextField,
    useCan,
} from '@/admin/components';
import type { FormLike } from '@/admin/components';
import type { Option } from './shared';

export type Line = {
    item_id: string;
    description: string;
    qty: number | '';
    unit: string;
    unit_price: number | '';
    discount_pct: number | '';
    tax_rate: number | '';
};

export type ItemOption = Option & {
    description: string;
    unit: string;
    price: number;
    tax_rate: number;
    cost: number | null;
};

export const n = (v: number | '') => Number(v) || 0;

/** Ringkasan angka dan syarat persetujuan, dihitung dari isian supaya sales tahu sebelum mengajukan. */
export function Summary({
    lines,
    items,
    rules,
    currency,
    rate,
    direct = false,
}: {
    lines: Line[];
    items: ItemOption[];
    rules: Rules;
    currency: string;
    rate: number;
    /** Pesanan langsung: tidak ada persetujuan, hanya Direktur yang boleh melewati batas. */
    direct?: boolean;
}) {
    const { can } = useCan();
    const gross = lines.reduce((s, l) => s + n(l.qty) * n(l.unit_price), 0);
    const net = lines.reduce(
        (s, l) =>
            s + n(l.qty) * n(l.unit_price) * (1 - n(l.discount_pct) / 100),
        0,
    );
    const tax = lines.reduce(
        (s, l) =>
            s +
            n(l.qty) *
                n(l.unit_price) *
                (1 - n(l.discount_pct) / 100) *
                (n(l.tax_rate) / 100),
        0,
    );
    const max = Math.max(0, ...lines.map((l) => n(l.discount_pct)));
    const cost = lines.reduce(
        (s, l) =>
            s +
            n(l.qty) * (items.find((i) => i.value === l.item_id)?.cost ?? 0),
        0,
    );
    const level =
        max > rules.discount_manager_max
            ? 'Direktur'
            : max > rules.discount_sales_max
              ? 'manajer'
              : null;

    return (
        <Paper withBorder p="sm" mb="md" radius="md">
            <Text size="sm">
                Subtotal <Money value={gross} currency={currency} /> · diskon{' '}
                <Money value={gross - net} currency={currency} /> · PPN{' '}
                <Money value={tax} currency={currency} />
            </Text>
            <Text fw={600} mt={2}>
                Total <Money value={net + tax} currency={currency} />
            </Text>
            {can('harga-beli.lihat') && cost > 0 && net > 0 && (
                <Text size="sm" c="dimmed" mt={2}>
                    Margin{' '}
                    {(((net * rate - cost) / (net * rate)) * 100).toFixed(1)}%
                    (harga pokok <Money value={cost} />)
                </Text>
            )}
            {level && !(direct && can('penjualan.diskon-bebas')) && (
                <Alert color="orange" mt="xs" p="xs" variant="light">
                    Diskon {max}% melewati batas sales{' '}
                    {rules.discount_sales_max}%:{' '}
                    {direct
                        ? 'pesanan langsung ditolak, buat lewat penawaran supaya disetujui orang lain.'
                        : `perlu persetujuan ${level}.`}
                </Alert>
            )}
        </Paper>
    );
}

export type Rules = {
    discount_sales_max: number;
    discount_manager_max: number;
};

/** Editor baris barang & jasa; dipakai form penawaran dan pesanan langsung. */
export function QuoteLines({
    form,
    items,
    ppnRate,
    itemPrice,
}: {
    form: FormLike;
    items: ItemOption[];
    ppnRate: number;
    itemPrice: (idr: number) => number;
}) {
    return (
        <Section title="Barang & jasa">
            <LinesField<Line>
                form={form}
                name="lines"
                min={1}
                addLabel="Tambah baris"
                newLine={() => ({
                    item_id: '',
                    description: '',
                    qty: 1,
                    unit: 'unit',
                    unit_price: '',
                    discount_pct: 0,
                    tax_rate: ppnRate,
                })}
                columns={[
                    {
                        key: 'item',
                        label: 'Barang (opsional)',
                        width: 200,
                        render: (c) => (
                            <SelectField
                                form={form}
                                name={c.path('item_id')}
                                options={items}
                                aria-label="Barang"
                                clearable
                                onValueChange={(v) => {
                                    const item = items.find(
                                        (i) => i.value === v,
                                    );
                                    c.patch(
                                        item
                                            ? {
                                                  item_id: v,
                                                  description: item.description,
                                                  unit: item.unit,
                                                  unit_price: itemPrice(
                                                      item.price,
                                                  ),
                                                  tax_rate: item.tax_rate,
                                              }
                                            : { item_id: '' },
                                    );
                                }}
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
                        width: 90,
                        render: (c) => (
                            <NumberField
                                form={form}
                                name={c.path('qty')}
                                aria-label="Jumlah"
                                min={0.01}
                                decimalScale={2}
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
                        key: 'unit_price',
                        label: 'Harga satuan',
                        width: 150,
                        render: (c) => (
                            <MoneyField
                                form={form}
                                name={c.path('unit_price')}
                                aria-label="Harga satuan"
                            />
                        ),
                    },
                    {
                        key: 'discount_pct',
                        label: 'Diskon (%)',
                        width: 90,
                        render: (c) => (
                            <NumberField
                                form={form}
                                name={c.path('discount_pct')}
                                aria-label="Diskon"
                                min={0}
                                max={100}
                                decimalScale={2}
                            />
                        ),
                    },
                    {
                        key: 'tax_rate',
                        label: 'PPN (%)',
                        width: 90,
                        render: (c) => (
                            <NumberField
                                form={form}
                                name={c.path('tax_rate')}
                                aria-label="PPN"
                                min={0}
                                max={100}
                                decimalScale={2}
                            />
                        ),
                    },
                    {
                        key: 'sub',
                        label: 'Jumlah',
                        align: 'right',
                        width: 130,
                        render: (c) => (
                            <Money
                                value={
                                    n(c.row.qty) *
                                    n(c.row.unit_price) *
                                    (1 - n(c.row.discount_pct) / 100)
                                }
                            />
                        ),
                    },
                ]}
            />
        </Section>
    );
}
