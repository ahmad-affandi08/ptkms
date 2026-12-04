import { Head, Link, useForm } from '@inertiajs/react';
import {
    ActionIcon,
    Button,
    Group,
    Paper,
    SimpleGrid,
    TagsInput,
    Text,
    Tooltip,
} from '@mantine/core';
import { IconTrash } from '@tabler/icons-react';
import {
    DateField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextareaField,
    TextField,
} from '@/admin/components';
import type { Option } from '../shared';
import { qty } from '../shared';

type Line = {
    sales_order_line_id: number;
    qty: number | '';
    batch_id: string;
    serials: string[];
};

type OrderLine = {
    id: number;
    description: string;
    unit: string;
    remaining: number;
    tracking: 'none' | 'serial' | 'batch';
    batches: Option[];
};

type Props = {
    delivery: {
        sales_order_id: number;
        warehouse_id: number;
        delivery_date: string;
        carrier: string | null;
        vehicle_no: string | null;
        driver: string | null;
        received_by: string | null;
        notes: string | null;
        lines: {
            sales_order_line_id: number;
            qty: number;
            batch_id: number | null;
            serials: string[];
        }[];
    } | null;
    defaults: {
        sales_order_id: number | '';
        warehouse_id: number | '';
        delivery_date: string;
    };
    options: { orders: Option[]; warehouses: Record<string, string> };
    orderLines: Record<string, OrderLine[]>;
    urls: { submit: string; index: string };
};

/** Baris surat jalan dari sisa pesanan yang belum terkirim. */
const linesFor = (
    orderLines: Record<string, OrderLine[]>,
    orderId: string,
): Line[] =>
    (orderLines[orderId] ?? [])
        .filter((l) => l.remaining > 0)
        .map((l) => ({
            sales_order_line_id: l.id,
            qty: l.remaining,
            batch_id: '',
            serials: [],
        }));

export default function DeliveryOrderForm({
    delivery,
    defaults,
    options,
    orderLines,
    urls,
}: Props) {
    const initialOrder = String(
        delivery?.sales_order_id ?? defaults.sales_order_id,
    );
    const form = useForm({
        sales_order_id: initialOrder,
        warehouse_id: String(delivery?.warehouse_id ?? defaults.warehouse_id),
        delivery_date: delivery?.delivery_date ?? defaults.delivery_date,
        carrier: delivery?.carrier ?? '',
        vehicle_no: delivery?.vehicle_no ?? '',
        driver: delivery?.driver ?? '',
        received_by: delivery?.received_by ?? '',
        notes: delivery?.notes ?? '',
        lines: (delivery
            ? delivery.lines.map((l) => ({
                  ...l,
                  batch_id: l.batch_id ? String(l.batch_id) : '',
              }))
            : linesFor(orderLines, initialOrder)) as Line[],
    });
    const known = orderLines[String(form.data.sales_order_id)] ?? [];
    const title = delivery ? 'Ubah surat jalan' : 'Buat surat jalan';

    const patchLine = (i: number, values: Partial<Line>) =>
        form.setData(
            'lines',
            form.data.lines.map((l, k) => (k === i ? { ...l, ...values } : l)),
        );

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Stok & Pengiriman' },
                    { label: 'Surat Jalan', url: urls.index },
                    { label: title },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (delivery) {
                        form.put(urls.submit);
                    } else {
                        form.post(urls.submit);
                    }
                }}
            >
                <Section title="Pengiriman">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="sales_order_id"
                            label="Pesanan"
                            options={options.orders}
                            required
                            disabled={!!delivery}
                            onValueChange={(v) =>
                                form.setData(
                                    'lines',
                                    linesFor(orderLines, String(v ?? '')),
                                )
                            }
                        />
                        <SelectField
                            form={form}
                            name="warehouse_id"
                            label="Gudang asal"
                            options={options.warehouses}
                            required
                            allowDeselect={false}
                        />
                        <DateField
                            form={form}
                            name="delivery_date"
                            label="Tanggal kirim"
                            required
                        />
                        <TextField
                            form={form}
                            name="carrier"
                            label="Ekspedisi / pengirim"
                        />
                        <TextField
                            form={form}
                            name="vehicle_no"
                            label="No. kendaraan"
                        />
                        <TextField
                            form={form}
                            name="driver"
                            label="Pengemudi"
                        />
                        <TextField
                            form={form}
                            name="received_by"
                            label="Diterima oleh (nama penerima)"
                            description="Isi setelah barang sampai."
                        />
                        <div className="md:col-span-2">
                            <TextareaField
                                form={form}
                                name="notes"
                                label="Catatan"
                                minRows={2}
                            />
                        </div>
                    </SimpleGrid>
                </Section>
                <Section
                    title="Barang dikirim"
                    description="Dikirim sebanyak sisa pesanan; ubah jumlahnya bila dikirim bertahap."
                >
                    {form.errors.lines && (
                        <Text c="red" size="sm" mb="xs">
                            {form.errors.lines}
                        </Text>
                    )}
                    {form.data.lines.length === 0 && (
                        <Text size="sm" c="dimmed">
                            Pilih pesanan untuk memuat barangnya.
                        </Text>
                    )}
                    <div className="grid gap-3">
                        {form.data.lines.map((line, i) => {
                            const info = known.find(
                                (k) => k.id === line.sales_order_line_id,
                            );

                            return (
                                <Paper
                                    key={line.sales_order_line_id}
                                    withBorder
                                    p="sm"
                                    radius="md"
                                >
                                    <Group
                                        justify="space-between"
                                        wrap="nowrap"
                                        align="flex-start"
                                        mb="xs"
                                    >
                                        <div>
                                            <Text fw={600} size="sm">
                                                {info?.description ??
                                                    `Baris #${line.sales_order_line_id}`}
                                            </Text>
                                            {info && (
                                                <Text size="xs" c="dimmed">
                                                    Sisa pesanan{' '}
                                                    {qty(info.remaining)}{' '}
                                                    {info.unit}
                                                </Text>
                                            )}
                                        </div>
                                        <Tooltip label="Hapus baris">
                                            <ActionIcon
                                                color="red"
                                                variant="subtle"
                                                aria-label="Hapus baris"
                                                onClick={() =>
                                                    form.setData(
                                                        'lines',
                                                        form.data.lines.filter(
                                                            (_, k) => k !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <IconTrash size={16} />
                                            </ActionIcon>
                                        </Tooltip>
                                    </Group>
                                    <SimpleGrid cols={{ base: 1, sm: 3 }}>
                                        <NumberField
                                            form={form}
                                            name={`lines.${i}.qty`}
                                            label="Jumlah kirim"
                                            min={0.01}
                                            decimalScale={2}
                                            required
                                        />
                                        {info?.tracking === 'batch' && (
                                            <SelectField
                                                form={form}
                                                name={`lines.${i}.batch_id`}
                                                label="Batch (kosong = kedaluwarsa terdekat dulu)"
                                                placeholder="Otomatis (FEFO)"
                                                options={info.batches}
                                                clearable
                                            />
                                        )}
                                    </SimpleGrid>
                                    {info?.tracking === 'serial' && (
                                        <TagsInput
                                            mt="xs"
                                            label="Nomor seri yang dikirim (satu per unit)"
                                            description="Ketik nomor seri lalu Enter."
                                            required
                                            value={line.serials}
                                            onChange={(v) =>
                                                patchLine(i, { serials: v })
                                            }
                                            error={
                                                form.errors[
                                                    `lines.${i}.serials`
                                                ]
                                            }
                                        />
                                    )}
                                </Paper>
                            );
                        })}
                    </div>
                </Section>
                <Group justify="flex-end">
                    <Button
                        variant="default"
                        component={Link}
                        href={urls.index}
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
