import { Head, useForm } from '@inertiajs/react';
import { Badge, Button, Group, SimpleGrid } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    DateField,
    DateText,
    PageHeader,
    SelectField,
    TextField,
    TextareaField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { MasterModal } from '../_parts/MasterModal';

type Row = {
    id: number;
    date: string;
    name: string;
    type: string;
    type_label: string;
    update_url: string;
    destroy_url: string;
    deduct_url: string | null;
};

const TYPE_COLOR: Record<string, string> = {
    national: 'red',
    collective: 'orange',
    company: 'blue',
};

type Mode = Row | 'new' | 'paste' | 'fixed';

function HolidayModal({
    row,
    storeUrl,
    types,
    onClose,
}: {
    row: Row | null;
    storeUrl: string;
    types: Record<string, string>;
    onClose: () => void;
}) {
    const form = useForm({
        date: row?.date ?? '',
        name: row?.name ?? '',
        type: row?.type ?? 'national',
    });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <MasterModal
            title={row ? 'Ubah hari libur' : 'Tambah hari libur'}
            processing={form.processing}
            onClose={onClose}
            size="md"
            onSubmit={() =>
                row
                    ? form.put(row.update_url, done)
                    : form.post(storeUrl, done)
            }
        >
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                <DateField form={form} name="date" label="Tanggal" required />
                <TextField
                    form={form}
                    name="name"
                    label="Nama hari libur"
                    required
                    maxLength={100}
                />
                <SelectField
                    form={form}
                    name="type"
                    label="Jenis"
                    required
                    options={types}
                    allowDeselect={false}
                />
            </SimpleGrid>
        </MasterModal>
    );
}

function PasteModal({ url, onClose }: { url: string; onClose: () => void }) {
    const form = useForm({ list: '' });

    return (
        <MasterModal
            title="Tempel daftar"
            submitLabel="Tambahkan"
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.post(url, { preserveScroll: true, onSuccess: onClose })
            }
        >
            <TextareaField
                form={form}
                name="list"
                label="Daftar"
                required
                minRows={10}
                autosize
                description="Tempel daftar dari SKB 3 Menteri, satu hari per baris: 2027-03-10; Hari Raya Idul Fitri 1448 H; nasional. Jenis: nasional, bersama, atau perusahaan. Tanggal yang sudah ada dilewati."
                placeholder={
                    '2027-01-01; Tahun Baru Masehi; nasional\n2027-03-09; Cuti Bersama Idul Fitri; bersama'
                }
            />
        </MasterModal>
    );
}

function FixedModal({
    url,
    years,
    onClose,
}: {
    url: string;
    years: Record<string, string>;
    onClose: () => void;
}) {
    const form = useForm({ year: String(new Date().getFullYear()) });

    return (
        <MasterModal
            title="Isi libur tetap"
            submitLabel="Tambahkan"
            processing={form.processing}
            onClose={onClose}
            size="md"
            onSubmit={() =>
                form.post(url, { preserveScroll: true, onSuccess: onClose })
            }
        >
            <SelectField
                form={form}
                name="year"
                label="Tahun"
                required
                options={years}
                allowDeselect={false}
                description="Menambah libur nasional yang tanggalnya tetap setiap tahun. Libur keagamaan dan cuti bersama berubah tiap tahun: isi manual sesuai SKB 3 Menteri."
            />
        </MasterModal>
    );
}

export default function Holidays({
    table,
    filterOptions,
    options,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { type: Record<string, string> };
    options: { years: Record<string, string> };
    urls: { store: string; paste: string; fixed: string };
}) {
    const [mode, setMode] = useState<Mode | null>(null);
    const columns: Column<Row>[] = [
        {
            key: 'date',
            label: 'Tanggal',
            sortable: true,
            render: (r) => <DateText value={r.date} long />,
        },
        { key: 'name', label: 'Hari libur', sortable: true },
        {
            key: 'type',
            label: 'Jenis',
            render: (r) => (
                <Badge color={TYPE_COLOR[r.type] ?? 'gray'} variant="light">
                    {r.type_label}
                </Badge>
            ),
        },
    ];

    return (
        <>
            <Head title="Hari Libur" />
            <PageHeader
                title="Hari Libur"
                description="Libur nasional, cuti bersama, dan libur perusahaan; tidak dihitung hari kerja."
                breadcrumbs={[
                    { label: 'Pengaturan SDM' },
                    { label: 'Hari Libur' },
                ]}
                actions={
                    <Group gap="xs">
                        <Button
                            variant="default"
                            onClick={() => setMode('paste')}
                        >
                            Tempel daftar
                        </Button>
                        <Button
                            variant="default"
                            onClick={() => setMode('fixed')}
                        >
                            Isi libur tetap
                        </Button>
                        <Button onClick={() => setMode('new')}>Tambah</Button>
                    </Group>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'type',
                        label: 'Jenis',
                        type: 'select',
                        options: filterOptions.type,
                    },
                    { name: 'date', label: 'Tanggal', type: 'date-range' },
                ]}
                searchPlaceholder="Cari hari libur…"
                emptyText="Belum ada hari libur."
                rowActions={(r) => (
                    <>
                        {r.deduct_url && (
                            <ActionButton
                                label="Potong cuti"
                                url={r.deduct_url}
                                icon="arrows-exchange"
                                size="xs"
                                confirm={{
                                    title: 'Potong cuti',
                                    message:
                                        'Memotong 1 hari cuti tahunan dari setiap karyawan aktif yang punya saldo, sebagaimana kebijakan cuti bersama perusahaan. Karyawan tanpa saldo dilewati. Aman diulang.',
                                    confirmLabel: 'Potong cuti',
                                }}
                            />
                        )}
                        <Button
                            size="xs"
                            variant="default"
                            onClick={() => setMode(r)}
                        >
                            Ubah
                        </Button>
                        <ActionButton
                            label="Hapus"
                            url={r.destroy_url}
                            method="delete"
                            iconOnly
                            icon="trash"
                            confirm={`Hapus ${r.name}?`}
                        />
                    </>
                )}
            />
            {mode === 'paste' && (
                <PasteModal url={urls.paste} onClose={() => setMode(null)} />
            )}
            {mode === 'fixed' && (
                <FixedModal
                    url={urls.fixed}
                    years={options.years}
                    onClose={() => setMode(null)}
                />
            )}
            {mode && typeof mode !== 'string' && (
                <HolidayModal
                    key={mode.id}
                    row={mode}
                    storeUrl={urls.store}
                    types={filterOptions.type}
                    onClose={() => setMode(null)}
                />
            )}
            {mode === 'new' && (
                <HolidayModal
                    key="new"
                    row={null}
                    storeUrl={urls.store}
                    types={filterOptions.type}
                    onClose={() => setMode(null)}
                />
            )}
        </>
    );
}
