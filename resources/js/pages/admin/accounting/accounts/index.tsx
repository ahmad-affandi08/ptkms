import { Head, useForm } from "@inertiajs/react";
import { Button, Group, Modal, Stack } from "@mantine/core";
import { useState } from "react";
import {
    ActionButton,
    DataTable,
    PageHeader,
    SelectField,
    SwitchField,
    TextareaField,
    TextField,
    useCan,
} from "@/admin/components";
import type { Column } from "@/admin/components";
import type { Paginated } from "@/admin/lib/types";

type Row = {
    id: number;
    code: string;
    name: string;
    type: string;
    is_bank: boolean;
    is_active: boolean;
    in_use: boolean;
    update_url: string;
    delete_url: string;
};

type Props = {
    table: Paginated<Row>;
    types: Record<string, string>;
    urls: { store: string; import: string };
};

function AccountModal({
    row,
    types,
    storeUrl,
    onClose,
}: {
    row: Row | null;
    types: Record<string, string>;
    storeUrl: string;
    onClose: () => void;
}) {
    const form = useForm({
        code: row?.code ?? "",
        name: row?.name ?? "",
        type: row?.type ?? "",
        is_bank: row?.is_bank ?? false,
        is_active: row?.is_active ?? true,
    });
    const submit = () => {
        const options = { preserveScroll: true, onSuccess: onClose };

        if (row) {
            form.put(row.update_url, options);
        } else {
            form.post(storeUrl, options);
        }
    };

    return (
        <Modal
            opened
            onClose={onClose}
            title={row ? "Ubah akun" : "Tambah akun"}
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                <Stack gap="md">
                    <TextField
                        form={form}
                        name="code"
                        label="Kode"
                        required
                        maxLength={16}
                    />
                    <TextField
                        form={form}
                        name="name"
                        label="Nama akun"
                        required
                        maxLength={160}
                    />
                    <SelectField
                        form={form}
                        name="type"
                        label="Jenis"
                        required
                        options={types}
                        disabled={!!row?.in_use}
                        description="Tidak bisa diubah setelah akun dipakai jurnal."
                    />
                    <SwitchField
                        form={form}
                        name="is_bank"
                        label="Akun kas/bank"
                        description="Bisa dipilih sebagai tempat uang masuk atau keluar."
                    />
                    <SwitchField form={form} name="is_active" label="Aktif" />
                    <Group justify="flex-end">
                        <Button variant="default" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" loading={form.processing}>
                            Simpan
                        </Button>
                    </Group>
                </Stack>
            </form>
        </Modal>
    );
}

function ImportModal({ url, onClose }: { url: string; onClose: () => void }) {
    const form = useForm({ list: "" });

    return (
        <Modal opened onClose={onClose} title="Tempel daftar akun" size="lg">
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(url, {
                        preserveScroll: true,
                        onSuccess: onClose,
                    });
                }}
            >
                <Stack gap="md">
                    <TextareaField
                        form={form}
                        name="list"
                        label="Daftar akun"
                        required
                        minRows={10}
                        description={
                            'Satu akun per baris: kode; nama; jenis; kas/bank (opsional, isi "kas"). Jenis: aset, kewajiban, ekuitas, pendapatan, hpp, atau beban. Contoh dari ekspor Accurate: 1-1100; Bank BCA; aset; kas. Kode yang sudah ada dilewati.'
                        }
                    />
                    <Group justify="flex-end">
                        <Button variant="default" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" loading={form.processing}>
                            Impor
                        </Button>
                    </Group>
                </Stack>
            </form>
        </Modal>
    );
}

export default function Accounts({ table, types, urls }: Props) {
    const { can } = useCan();
    const manage = can("akuntansi.pengaturan");
    const [editing, setEditing] = useState<Row | "new" | null>(null);
    const [importing, setImporting] = useState(false);

    const columns: Column<Row>[] = [
        { key: "code", label: "Kode", sortable: true },
        { key: "name", label: "Akun", sortable: true },
        {
            key: "type",
            label: "Jenis",
            sortable: true,
            render: (r) => types[r.type] ?? r.type,
        },
        {
            key: "is_bank",
            label: "Kas/bank",
            hideOnMobile: true,
            render: (r) => (r.is_bank ? "Ya" : "-"),
        },
        {
            key: "is_active",
            label: "Aktif",
            render: (r) => (r.is_active ? "Ya" : "Nonaktif"),
        },
    ];

    return (
        <>
            <Head title="Bagan Akun" />
            <PageHeader
                title="Bagan Akun"
                description="Daftar akun untuk jurnal dan laporan."
                actions={
                    manage && (
                        <>
                            <Button
                                variant="default"
                                onClick={() => setImporting(true)}
                            >
                                Tempel daftar
                            </Button>
                            <Button onClick={() => setEditing("new")}>
                                Tambah akun
                            </Button>
                        </>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: "type",
                        label: "Jenis",
                        type: "select",
                        options: types,
                    },
                ]}
                searchPlaceholder="Cari kode atau nama akun…"
                emptyText="Belum ada akun."
                rowActions={
                    manage
                        ? (r) => (
                              <Group gap={4} wrap="nowrap">
                                  <Button
                                      size="xs"
                                      variant="subtle"
                                      onClick={() => setEditing(r)}
                                  >
                                      Ubah
                                  </Button>
                                  {!r.in_use && (
                                      <ActionButton
                                          label="Hapus"
                                          url={r.delete_url}
                                          method="delete"
                                          iconOnly
                                          icon="trash"
                                          confirm={`Hapus akun ${r.code}?`}
                                      />
                                  )}
                              </Group>
                          )
                        : undefined
                }
            />
            {editing && (
                <AccountModal
                    key={editing === "new" ? "new" : editing.id}
                    row={editing === "new" ? null : editing}
                    types={types}
                    storeUrl={urls.store}
                    onClose={() => setEditing(null)}
                />
            )}
            {importing && (
                <ImportModal
                    url={urls.import}
                    onClose={() => setImporting(false)}
                />
            )}
        </>
    );
}
