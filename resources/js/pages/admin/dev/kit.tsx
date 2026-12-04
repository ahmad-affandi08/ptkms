import { Head, useForm } from '@inertiajs/react';
import {
    Anchor,
    Button,
    Group,
    Paper,
    SimpleGrid,
    Stack,
    Text,
} from '@mantine/core';
import {
    ActionButton,
    Can,
    ConfirmModal,
    DataTable,
    DateField,
    DateText,
    EmptyState,
    FileField,
    Icon,
    KeyValue,
    LinesField,
    Money,
    MoneyField,
    MultiSelectField,
    NumberField,
    PageHeader,
    RichTextField,
    Section,
    SelectField,
    StatusBadge,
    SwitchField,
    TextareaField,
    TextField,
    iconNames,
    useCan,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import { formatNumber, formatRupiah } from '@/admin/lib/format';
import type { Paginated, StatusMap } from '@/admin/lib/types';
import { useState } from 'react';

type Row = {
    id: number;
    number: string;
    customer: string;
    date: string;
    status: string;
    total: number;
    url: string;
};

const STATUS: StatusMap = {
    draft: { label: 'Draf', color: 'gray' },
    sent: { label: 'Terkirim', color: 'blue' },
    approved: { label: 'Disetujui', color: 'green' },
    rejected: { label: 'Ditolak', color: 'red' },
    pending: { label: 'Menunggu', color: 'orange' },
};

const ROWS: Row[] = Array.from({ length: 8 }, (_, i) => ({
    id: i + 1,
    number: `QT/2026/12/${String(i + 1).padStart(4, '0')}`,
    customer: [
        'PT Sinar Medika',
        'RS Harapan Bunda',
        'Klinik Pratama Sehat',
        'CV Karya Alkes',
    ][i % 4],
    date: `2026-12-0${(i % 9) + 1}`,
    status: Object.keys(STATUS)[i % 5],
    total: (i + 1) * 1_250_000 + (i % 3) * 375_000,
    url: `/admin/dev/kit?row=${i + 1}`,
}));

const TABLE: Paginated<Row> = {
    data: ROWS,
    meta: { page: 1, last_page: 3, per_page: 8, total: 21 },
    query: { search: null, sort: 'date', dir: 'desc', filters: [], page: 1 },
};

const COLUMNS: Column<Row>[] = [
    { key: 'number', label: 'Nomor', sortable: true },
    { key: 'customer', label: 'Pelanggan', sortable: true },
    {
        key: 'date',
        label: 'Tanggal',
        sortable: true,
        hideOnMobile: true,
        render: (r) => <DateText value={r.date} />,
    },
    {
        key: 'status',
        label: 'Status',
        render: (r) => <StatusBadge value={r.status} map={STATUS} />,
    },
    {
        key: 'total',
        label: 'Total',
        align: 'right',
        sortable: true,
        render: (r) => <Money value={r.total} />,
    },
];

type Line = {
    item: string;
    qty: number | '';
    price: number | '';
    note: string;
};

export default function Kit() {
    const form = useForm({
        name: 'PT Sinar Medika',
        email: '',
        qty: 12 as number | '',
        amount: 1250000 as number | '',
        date: '2026-12-04',
        datetime: '',
        status: 'approved',
        tags: ['a'] as string[],
        notes: '',
        active: true,
        file: null as File | null,
        content: '<p>Isi <strong>artikel</strong> dengan editor teks kaya.</p>',
        lines: [
            { item: 'Tensimeter digital', qty: 2, price: 450000, note: '' },
            { item: 'Termometer inframerah', qty: 5, price: 185000, note: '' },
        ] as Line[],
    });
    const [confirm, setConfirm] = useState(false);
    const { can } = useCan();
    // Contoh galat server: tampilkan lewat form.setError.
    const demoError = () => {
        form.setError({
            name: 'Nama wajib diisi.',
            email: 'Format email tidak valid.',
            'lines.0.qty': 'Jumlah minimal 1.',
        } as never);
    };

    const total = form.data.lines.reduce(
        (s, l) => s + (Number(l.qty) || 0) * (Number(l.price) || 0),
        0,
    );

    return (
        <>
            <Head title="Peragaan kit" />
            <PageHeader
                title="Peragaan kit komponen"
                description="Halaman sementara untuk memeriksa tampilan; dihapus nanti."
                breadcrumbs={[
                    { label: 'Dasbor', url: '/admin' },
                    { label: 'Dev' },
                    { label: 'Kit' },
                ]}
                actions={
                    <>
                        <ActionButton
                            label="Cetak PDF"
                            url="/admin/dev/pdf"
                            method="get"
                            icon="printer"
                            newTab
                        />
                        <Button leftSection={<Icon name="plus" size={16} />}>
                            Tambah
                        </Button>
                    </>
                }
            />

            <Section
                title="DataTable"
                description="Cari, urut, filter, paginasi tersinkron ke URL; kartu di ponsel."
                flush
            >
                <div className="p-3">
                    <DataTable
                        table={TABLE}
                        columns={COLUMNS}
                        filters={[
                            {
                                name: 'status',
                                label: 'Status',
                                type: 'select',
                                options: { draft: 'Draf', sent: 'Terkirim' },
                            },
                            {
                                name: 'customer',
                                label: 'Pelanggan',
                                type: 'text',
                            },
                            {
                                name: 'date',
                                label: 'Tanggal',
                                type: 'date-range',
                            },
                        ]}
                        rowActions={(r) => (
                            <>
                                <ActionButton
                                    label="Setujui"
                                    url={`/admin/dev/approve/${r.id}`}
                                    icon="check"
                                    iconOnly
                                    color="green"
                                    confirm="Setujui penawaran ini?"
                                />
                                <ActionButton
                                    label="Tolak"
                                    url={`/admin/dev/reject/${r.id}`}
                                    icon="x"
                                    iconOnly
                                    color="red"
                                    fields={[
                                        {
                                            name: 'reason',
                                            label: 'Alasan penolakan',
                                            type: 'textarea',
                                            required: true,
                                        },
                                    ]}
                                />
                            </>
                        )}
                    />
                </div>
            </Section>

            <Section title="Tabel kosong">
                <DataTable
                    table={{
                        data: [],
                        meta: { page: 1, last_page: 1, per_page: 25, total: 0 },
                        query: {},
                    }}
                    columns={COLUMNS}
                    emptyText="Belum ada penawaran. Buat yang pertama."
                />
            </Section>

            <Section
                title="Field"
                description="Menerima objek useForm; galat tampil otomatis."
            >
                <form onSubmit={(e) => e.preventDefault()}>
                    <SimpleGrid cols={{ base: 1, md: 2 }} spacing="sm">
                        <TextField
                            form={form}
                            name="name"
                            label="Nama"
                            required
                        />
                        <TextField
                            form={form}
                            name="email"
                            label="Email"
                            type="email"
                            placeholder="nama@contoh.com"
                        />
                        <NumberField
                            form={form}
                            name="qty"
                            label="Jumlah"
                            min={0}
                        />
                        <MoneyField form={form} name="amount" label="Harga" />
                        <DateField form={form} name="date" label="Tanggal" />
                        <DateField
                            form={form}
                            name="datetime"
                            label="Tanggal dan jam"
                            time
                        />
                        <SelectField
                            form={form}
                            name="status"
                            label="Status"
                            options={{ draft: 'Draf', approved: 'Disetujui' }}
                            clearable
                        />
                        <MultiSelectField
                            form={form}
                            name="tags"
                            label="Label"
                            options={['a', 'b', 'c']}
                        />
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan"
                            description="Opsional"
                        />
                        <Stack gap="sm">
                            <SwitchField
                                form={form}
                                name="active"
                                label="Aktif"
                                description="Tampil di daftar"
                            />
                            <FileField
                                form={form}
                                name="file"
                                label="Berkas"
                                accept="application/pdf"
                                current="/storage/contoh.pdf"
                            />
                        </Stack>
                    </SimpleGrid>
                    <div className="mt-3">
                        <FileField
                            form={form}
                            name="file"
                            label="Gambar (dropzone)"
                            dropzone
                            accept="image/png,image/jpeg"
                        />
                    </div>
                    <div className="mt-3">
                        <RichTextField
                            form={form}
                            name="content"
                            label="Isi artikel"
                        />
                    </div>
                    <Group mt="md">
                        <Button variant="light" color="red" onClick={demoError}>
                            Tampilkan galat contoh
                        </Button>
                        <Button
                            variant="default"
                            onClick={() => form.clearErrors()}
                        >
                            Hapus galat
                        </Button>
                    </Group>
                </form>
            </Section>

            <Section
                title="LinesField"
                description="Repeater baris dengan total hidup."
            >
                <LinesField<Line>
                    form={form}
                    name="lines"
                    label="Baris penawaran"
                    min={1}
                    newLine={() => ({ item: '', qty: 1, price: '', note: '' })}
                    columns={[
                        {
                            key: 'item',
                            label: 'Barang',
                            render: (c) => (
                                <TextField
                                    form={form}
                                    name={c.path('item')}
                                    aria-label="Barang"
                                />
                            ),
                        },
                        {
                            key: 'qty',
                            label: 'Jml',
                            width: 110,
                            render: (c) => (
                                <NumberField
                                    form={form}
                                    name={c.path('qty')}
                                    aria-label="Jumlah"
                                />
                            ),
                        },
                        {
                            key: 'price',
                            label: 'Harga',
                            width: 160,
                            render: (c) => (
                                <MoneyField
                                    form={form}
                                    name={c.path('price')}
                                    aria-label="Harga"
                                />
                            ),
                        },
                        {
                            key: 'sub',
                            label: 'Subtotal',
                            width: 130,
                            align: 'right',
                            render: (c) => (
                                <div className="pt-[7px]">
                                    <Money
                                        value={
                                            (Number(c.row.qty) || 0) *
                                            (Number(c.row.price) || 0)
                                        }
                                    />
                                </div>
                            ),
                        },
                    ]}
                    footer={() => (
                        <Text size="sm" fw={600}>
                            Total: <Money value={total} />
                        </Text>
                    )}
                />
            </Section>

            <SimpleGrid cols={{ base: 1, md: 2 }} spacing="md">
                <Section title="KeyValue, StatusBadge, Money, DateText">
                    <KeyValue
                        columns={2}
                        items={[
                            { label: 'Nomor', value: 'QT/2026/12/0001' },
                            {
                                label: 'Status',
                                value: (
                                    <StatusBadge
                                        value="approved"
                                        map={STATUS}
                                    />
                                ),
                            },
                            {
                                label: 'Tanggal',
                                value: <DateText value="2026-12-04" long />,
                            },
                            {
                                label: 'Dibuat',
                                value: (
                                    <DateText
                                        value="2026-12-04T09:30:00"
                                        time
                                    />
                                ),
                            },
                            {
                                label: 'Total',
                                value: <Money value={12_500_000} />,
                            },
                            {
                                label: 'Saldo',
                                value: <Money value={-350_000} colorize />,
                            },
                            { label: 'Catatan', value: null },
                            {
                                label: 'Format',
                                value: `${formatRupiah(1250000)} / ${formatNumber(1234.5)}`,
                            },
                        ]}
                    />
                </Section>
                <Section title="Pembantu">
                    <Stack gap="sm" align="flex-start">
                        <Group gap="xs">
                            <ActionButton
                                label="Posting"
                                url="/admin/dev/post"
                                icon="send"
                                variant="filled"
                                confirm={{
                                    title: 'Posting jurnal',
                                    message:
                                        'Jurnal tidak bisa diubah setelah diposting.',
                                    confirmLabel: 'Posting',
                                }}
                            />
                            <ActionButton
                                label="Hapus"
                                url="/admin/dev/del"
                                method="delete"
                                icon="trash"
                                confirm="Hapus data ini?"
                            />
                            <Button
                                variant="default"
                                onClick={() => setConfirm(true)}
                            >
                                ConfirmModal
                            </Button>
                        </Group>
                        <Can
                            permission="tidak.ada"
                            fallback={
                                <Text size="sm" c="dimmed">
                                    Disembunyikan oleh Can (tak ada izin).
                                    can('x') = {String(can('x'))}
                                </Text>
                            }
                        >
                            <Text>Terlihat</Text>
                        </Can>
                        <Anchor size="sm" href="#ikon">
                            {iconNames.length} ikon terdaftar
                        </Anchor>
                    </Stack>
                    <ConfirmModal
                        opened={confirm}
                        onClose={() => setConfirm(false)}
                        onConfirm={() => setConfirm(false)}
                        title="Konfirmasi"
                        message="Apakah Anda yakin?"
                    />
                </Section>
                <Section title="EmptyState">
                    <EmptyState
                        icon="file-text"
                        title="Belum ada dokumen"
                        description="Dokumen yang Anda buat akan tampil di sini."
                        action={<Button size="xs">Buat dokumen</Button>}
                    />
                </Section>
                <Section
                    title="Ikon"
                    description="Peta nama → ikon Tabler; nama tak dikenal jatuh ke lingkaran."
                >
                    <div id="ikon" className="flex flex-wrap gap-2">
                        {[...iconNames, 'tidak-dikenal'].map((n) => (
                            <Paper
                                key={n}
                                p={6}
                                title={n}
                                className="text-stone-700"
                            >
                                <Icon name={n} />
                            </Paper>
                        ))}
                    </div>
                </Section>
            </SimpleGrid>
        </>
    );
}
