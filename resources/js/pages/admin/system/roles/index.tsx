import { Head, Link } from "@inertiajs/react";
import { Badge, Button, Group } from "@mantine/core";
import { ActionButton, DataTable, PageHeader } from "@/admin/components";
import type { Column } from "@/admin/components";
import type { Paginated } from "@/admin/lib/types";

type Row = {
    id: number;
    name: string;
    system: boolean;
    users_count: number;
    permissions_count: number;
    url: string | null;
    delete_url: string | null;
};

const columns: Column<Row>[] = [
    {
        key: "name",
        label: "Peran",
        sortable: true,
        render: (r) => (
            <Group gap={6} wrap="nowrap">
                <span className="font-semibold">{r.name}</span>
                {r.system && (
                    <Badge variant="light" color="gray" radius="sm" size="xs">
                        Bawaan
                    </Badge>
                )}
            </Group>
        ),
    },
    { key: "users_count", label: "Pengguna", align: "right" },
    { key: "permissions_count", label: "Hak akses", align: "right" },
];

export default function RolesIndex({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { create: string };
}) {
    return (
        <>
            <Head title="Peran & hak akses" />
            <PageHeader
                title="Peran & hak akses"
                description="Peran menentukan layar dan aksi yang boleh dipakai. Peran bawaan tidak bisa dihapus atau diganti namanya."
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah peran
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari peran…"
                emptyText="Belum ada peran."
                rowActions={(r) => (
                    <Group gap={4} wrap="nowrap" justify="flex-end">
                        {r.url && (
                            <ActionButton
                                label="Ubah"
                                url={r.url}
                                method="get"
                                iconOnly
                                icon="pencil"
                            />
                        )}
                        {r.delete_url && (
                            <ActionButton
                                label="Hapus"
                                url={r.delete_url}
                                method="delete"
                                iconOnly
                                icon="trash"
                                confirm={`Hapus peran ${r.name}?`}
                            />
                        )}
                    </Group>
                )}
            />
        </>
    );
}
