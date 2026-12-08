import { Head, Link, useForm } from '@inertiajs/react';
import {
    Button,
    Group,
    SimpleGrid,
    Table,
    Text,
    TextInput,
} from '@mantine/core';
import {
    DateField,
    DateText,
    MoneyField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    StatusBadge,
    SwitchField,
    TextareaField,
    TextField,
} from '@/admin/components';
import { formatNumber, formatRupiah } from '@/admin/lib/format';
import { WebsiteSection } from './website';
import type { Website } from './website';
import type { StatusMap } from '@/admin/lib/types';

type Item = {
    id: number | null;
    sku: string;
    name: string;
    kind: string;
    brand_id: string;
    model: string;
    product_category_id: string;
    unit: string;
    tracking: string;
    sell_price: number | '';
    min_stock: number | '';
    warranty_months: number | '';
    registration_no: string;
    registration_expires: string;
    tax_exempt: boolean;
    is_active: boolean;
    description: string;
    avg_cost: number | null;
};

type Serial = {
    id: number;
    serial_no: string;
    status: string;
    warehouse: string | null;
    customer: string | null;
    delivered_on: string | null;
    warranty_until: string | null;
    warranty_expired: boolean;
};
type Batch = {
    id: number;
    batch_no: string;
    expiry_date: string | null;
    on_hand: number;
    expired: boolean;
    expiring: boolean;
};
type Movement = {
    id: number;
    moved_at: string;
    type: string;
    qty: number;
    warehouse: string;
    batch: string | null;
    serial: string | null;
    user: string | null;
};

const SERIAL_STATUS: StatusMap = {
    in_stock: { label: 'Di gudang', color: 'green' },
    sold: { label: 'Terjual', color: 'blue' },
    scrapped: { label: 'Dihapus (rusak)', color: 'red' },
    returned: { label: 'Dikembalikan ke pemasok', color: 'orange' },
};
const MOVEMENT_TYPE: Record<string, string> = {
    receipt: 'Barang masuk',
    delivery: 'Pengiriman',
    adjustment: 'Penyesuaian',
    return: 'Retur',
};

export default function ItemForm({
    item,
    can_edit,
    tracking_locked,
    options,
    website,
    serials,
    batches,
    movements,
    urls,
}: {
    item: Item;
    can_edit: boolean;
    tracking_locked: boolean;
    options: {
        brands: Record<string, string>;
        kind: Record<string, string>;
        tracking: Record<string, string>;
        categories: Record<string, string>;
    };
    website: Website | null;
    serials: Serial[] | null;
    batches: Batch[] | null;
    movements: Movement[];
    urls: {
        index: string;
        save: string;
        website: string | null;
        categories: string;
    };
}) {
    const form = useForm({
        sku: item.sku,
        name: item.name,
        kind: item.kind,
        brand_id: item.brand_id,
        model: item.model,
        product_category_id: item.product_category_id,
        unit: item.unit,
        tracking: item.tracking,
        sell_price: item.sell_price,
        min_stock: item.min_stock,
        warranty_months: item.warranty_months,
        registration_no: item.registration_no,
        registration_expires: item.registration_expires,
        tax_exempt: item.tax_exempt,
        is_active: item.is_active,
        description: item.description,
    });
    const editing = item.id !== null;
    const off = !can_edit;

    return (
        <>
            <Head title={editing ? item.name : 'Tambah barang'} />
            <PageHeader
                title={editing ? item.name : 'Tambah barang'}
                breadcrumbs={[
                    { label: 'Stok & Pengiriman' },
                    { label: 'Barang & Stok', url: urls.index },
                ]}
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
                <Section title="Data barang">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField
                            form={form}
                            name="name"
                            label="Nama barang"
                            required
                            disabled={off}
                            maxLength={160}
                            className="md:col-span-2"
                        />
                        <TextField
                            form={form}
                            name="sku"
                            label="Kode (SKU)"
                            required
                            disabled={off}
                            maxLength={40}
                        />
                        <SelectField
                            form={form}
                            name="kind"
                            label="Jenis"
                            options={options.kind}
                            required
                            disabled={off}
                            allowDeselect={false}
                        />
                        <SelectField
                            form={form}
                            name="brand_id"
                            label="Merek"
                            options={options.brands}
                            disabled={off}
                            clearable
                            description="Daftar merek diatur di menu Merek (Brand)."
                        />
                        <TextField
                            form={form}
                            name="model"
                            label="Tipe / model"
                            disabled={off}
                        />
                        <SelectField
                            form={form}
                            name="product_category_id"
                            label="Kategori"
                            options={options.categories}
                            disabled={off}
                            clearable
                            description="Daftar kategori diatur di menu Kategori Barang."
                        />
                        <TextField
                            form={form}
                            name="unit"
                            label="Satuan"
                            required
                            disabled={off}
                            maxLength={16}
                        />
                        <SelectField
                            form={form}
                            name="tracking"
                            label="Pelacakan stok"
                            options={options.tracking}
                            required
                            allowDeselect={false}
                            disabled={off || tracking_locked}
                            description="Alat bernomor seri: tiap unit dicatat (untuk garansi dan servis). Barang habis pakai: batch dan kedaluwarsa. Tidak bisa diubah setelah ada pergerakan stok."
                        />
                        <MoneyField
                            form={form}
                            name="sell_price"
                            label="Harga jual"
                            required
                            disabled={off}
                        />
                        {item.avg_cost !== null && (
                            <TextInput
                                label="Harga pokok rata-rata"
                                description="Dihitung otomatis dari penerimaan barang."
                                value={formatRupiah(item.avg_cost)}
                                readOnly
                                disabled
                            />
                        )}
                        <NumberField
                            form={form}
                            name="min_stock"
                            label="Stok minimum"
                            min={0}
                            disabled={off}
                            description="Peringatan muncul bila stok di bawah ini."
                        />
                        <NumberField
                            form={form}
                            name="warranty_months"
                            label="Garansi (bulan)"
                            min={0}
                            decimalScale={0}
                            disabled={off}
                            description="Dihitung sejak tanggal kirim."
                        />
                        <TextField
                            form={form}
                            name="registration_no"
                            label="Nomor izin edar (AKL/AKD/PKD)"
                            disabled={off}
                            maxLength={60}
                            description="Alat kesehatan wajib punya izin edar Kemenkes."
                        />
                        <DateField
                            form={form}
                            name="registration_expires"
                            label="Izin edar berlaku sampai"
                            disabled={off}
                            clearable
                        />
                        <SwitchField
                            form={form}
                            name="tax_exempt"
                            label="Bebas PPN"
                            description="Untuk alat kesehatan tertentu yang dibebaskan PPN; cek ketentuan terbaru."
                            disabled={off}
                        />
                        <SwitchField
                            form={form}
                            name="is_active"
                            label="Aktif"
                            disabled={off}
                        />
                        <TextareaField
                            form={form}
                            name="description"
                            label="Deskripsi"
                            disabled={off}
                            minRows={2}
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
                <Group justify="flex-end" mb="lg">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        {off ? 'Kembali' : 'Batal'}
                    </Button>
                    {can_edit && (
                        <Button type="submit" loading={form.processing}>
                            Simpan
                        </Button>
                    )}
                </Group>
            </form>

            {website && urls.website && (
                <WebsiteSection
                    website={website}
                    url={urls.website}
                    software={item.kind === 'software'}
                />
            )}

            {serials && (
                <Section title="Nomor seri" flush>
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Nomor seri</Table.Th>
                                <Table.Th>Status</Table.Th>
                                <Table.Th>Gudang</Table.Th>
                                <Table.Th>Pelanggan</Table.Th>
                                <Table.Th>Dikirim</Table.Th>
                                <Table.Th>Garansi s/d</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {serials.length === 0 && (
                                <Table.Tr>
                                    <Table.Td colSpan={6}>
                                        <Text size="sm" c="dimmed">
                                            Belum ada nomor seri.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            )}
                            {serials.map((s) => (
                                <Table.Tr key={s.id}>
                                    <Table.Td>{s.serial_no}</Table.Td>
                                    <Table.Td>
                                        <StatusBadge
                                            value={s.status}
                                            map={SERIAL_STATUS}
                                        />
                                    </Table.Td>
                                    <Table.Td>{s.warehouse ?? '-'}</Table.Td>
                                    <Table.Td>{s.customer ?? '-'}</Table.Td>
                                    <Table.Td>
                                        <DateText value={s.delivered_on} />
                                    </Table.Td>
                                    <Table.Td
                                        c={
                                            s.warranty_expired
                                                ? 'red'
                                                : undefined
                                        }
                                    >
                                        <DateText value={s.warranty_until} />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Section>
            )}

            {batches && (
                <Section title="Batch & kedaluwarsa" flush>
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Batch</Table.Th>
                                <Table.Th>Kedaluwarsa</Table.Th>
                                <Table.Th ta="right">Stok</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {batches.length === 0 && (
                                <Table.Tr>
                                    <Table.Td colSpan={3}>
                                        <Text size="sm" c="dimmed">
                                            Belum ada batch.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            )}
                            {batches.map((b) => (
                                <Table.Tr key={b.id}>
                                    <Table.Td>{b.batch_no}</Table.Td>
                                    <Table.Td
                                        c={
                                            b.expired
                                                ? 'red'
                                                : b.expiring
                                                  ? 'orange'
                                                  : undefined
                                        }
                                    >
                                        <DateText value={b.expiry_date} />
                                    </Table.Td>
                                    <Table.Td ta="right" className="tnum">
                                        {formatNumber(b.on_hand)}
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Section>
            )}

            {editing && (
                <Section
                    title="Riwayat stok"
                    description="50 pergerakan terakhir."
                    flush
                >
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Waktu</Table.Th>
                                <Table.Th>Jenis</Table.Th>
                                <Table.Th ta="right">Jumlah</Table.Th>
                                <Table.Th>Gudang</Table.Th>
                                <Table.Th>Batch</Table.Th>
                                <Table.Th>No. seri</Table.Th>
                                <Table.Th>Oleh</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {movements.length === 0 && (
                                <Table.Tr>
                                    <Table.Td colSpan={7}>
                                        <Text size="sm" c="dimmed">
                                            Belum ada pergerakan stok.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            )}
                            {movements.map((m) => (
                                <Table.Tr key={m.id}>
                                    <Table.Td>
                                        <DateText value={m.moved_at} time />
                                    </Table.Td>
                                    <Table.Td>
                                        {MOVEMENT_TYPE[m.type] ?? m.type}
                                    </Table.Td>
                                    <Table.Td
                                        ta="right"
                                        c={m.qty < 0 ? 'red' : 'green'}
                                        className="tnum"
                                    >
                                        {m.qty > 0 ? '+' : ''}
                                        {formatNumber(m.qty)}
                                    </Table.Td>
                                    <Table.Td>{m.warehouse}</Table.Td>
                                    <Table.Td>{m.batch ?? '-'}</Table.Td>
                                    <Table.Td>{m.serial ?? '-'}</Table.Td>
                                    <Table.Td>{m.user ?? '-'}</Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Section>
            )}
        </>
    );
}
