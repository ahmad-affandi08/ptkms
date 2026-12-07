import { Head, useForm } from '@inertiajs/react';
import {
    Badge,
    Button,
    Group,
    Modal,
    SimpleGrid,
    Stack,
    Text,
} from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    RowButton,
    PageHeader,
    SwitchField,
    TextField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';

type Row = {
    id: number;
    code: string;
    name: string;
    in_wage: boolean;
    taxable: boolean;
    is_active: boolean;
    employees_count: number;
    update_url: string | null;
    destroy_url: string | null;
};

const yesNo = (v: boolean, yes = 'Ya', no = 'Tidak') => (
    <Badge color={v ? 'green' : 'gray'}>{v ? yes : no}</Badge>
);

function ComponentModal({
    row,
    storeUrl,
    onClose,
}: {
    row: Row | null;
    storeUrl: string;
    onClose: () => void;
}) {
    const form = useForm({
        code: row?.code ?? '',
        name: row?.name ?? '',
        in_wage: row?.in_wage ?? true,
        taxable: row?.taxable ?? true,
        is_active: row?.is_active ?? true,
    });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <Modal
            opened
            onClose={onClose}
            title={row ? 'Ubah komponen gaji' : 'Tambah komponen gaji'}
            size="lg"
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (row?.update_url) form.put(row.update_url, done);
                    else form.post(storeUrl, done);
                }}
            >
                <Stack gap="md">
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <TextField
                            form={form}
                            name="code"
                            label="Kode"
                            required
                            maxLength={24}
                            description="Huruf besar tanpa spasi, mis. TRANSPORT."
                            onValueChange={(v) =>
                                form.setData(
                                    'code',
                                    String(v).toUpperCase().replace(/\s+/g, ''),
                                )
                            }
                        />
                        <TextField
                            form={form}
                            name="name"
                            label="Nama"
                            required
                            maxLength={100}
                        />
                    </SimpleGrid>
                    <SwitchField
                        form={form}
                        name="in_wage"
                        label="Upah tetap"
                        description="Ikut dasar iuran BPJS, lembur, THR, dan potongan alfa. Matikan untuk tunjangan tidak tetap (mis. uang makan harian)."
                    />
                    <SwitchField
                        form={form}
                        name="taxable"
                        label="Kena pajak"
                        description="Masuk penghasilan bruto untuk PPh 21."
                    />
                    <SwitchField
                        form={form}
                        name="is_active"
                        label="Aktif"
                        description="Komponen nonaktif tidak bisa dipilih untuk karyawan lagi."
                    />
                </Stack>
                <Group justify="flex-end" mt="lg" gap="xs">
                    <Button
                        variant="default"
                        onClick={onClose}
                        disabled={form.processing}
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </Modal>
    );
}

const columns: Column<Row>[] = [
    {
        key: 'code',
        label: 'Kode',
        sortable: true,
        render: (r) => (
            <Text size="sm" fw={600} ff="monospace">
                {r.code}
            </Text>
        ),
    },
    { key: 'name', label: 'Nama', sortable: true },
    { key: 'in_wage', label: 'Upah tetap', render: (r) => yesNo(r.in_wage) },
    { key: 'taxable', label: 'Kena pajak', render: (r) => yesNo(r.taxable) },
    {
        key: 'is_active',
        label: 'Status',
        render: (r) => yesNo(r.is_active, 'Aktif', 'Nonaktif'),
    },
    {
        key: 'employees_count',
        label: 'Dipakai',
        align: 'right',
        render: (r) => `${r.employees_count} karyawan`,
    },
];

export default function PayrollComponents({
    table,
    filterOptions,
    can,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { is_active: Record<string, string> };
    can: { manage: boolean };
    urls: { store: string | null };
}) {
    const [editing, setEditing] = useState<Row | 'new' | null>(null);

    return (
        <>
            <Head title="Komponen Gaji" />
            <PageHeader
                title="Komponen Gaji"
                description="Jenis tunjangan tetap yang bisa diberikan ke karyawan (jabatan, transport, makan, dan sebagainya)."
                breadcrumbs={[
                    { label: 'Penggajian' },
                    { label: 'Komponen Gaji' },
                ]}
                actions={
                    can.manage && (
                        <Button onClick={() => setEditing('new')}>
                            Tambah
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'is_active',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.is_active,
                    },
                ]}
                searchPlaceholder="Cari kode atau nama…"
                emptyText="Belum ada komponen gaji."
                rowUrl={() => null}
                rowActions={(r) =>
                    can.manage && (
                        <>
                            <RowButton
                                label="Ubah"
                                onClick={() => setEditing(r)}
                            />
                            {r.destroy_url && (
                                <ActionButton
                                    label="Hapus"
                                    url={r.destroy_url}
                                    method="delete"
                                    iconOnly
                                    icon="trash"
                                    confirm={`Hapus komponen ${r.name}?`}
                                />
                            )}
                        </>
                    )
                }
            />
            {editing && urls.store && (
                <ComponentModal
                    key={editing === 'new' ? 'new' : editing.id}
                    row={editing === 'new' ? null : editing}
                    storeUrl={urls.store}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
