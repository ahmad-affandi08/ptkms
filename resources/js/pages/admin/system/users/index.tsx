import { Head, Link } from "@inertiajs/react";
import { Badge, Button, Group } from "@mantine/core";
import {
    ActionButton,
    DataTable,
    PageHeader,
    StatusBadge,
} from "@/admin/components";
import type { Column } from "@/admin/components";
import type { OptionsInput, Paginated, StatusMap } from "@/admin/lib/types";

type Row = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    roles: string[];
    url: string | null;
    toggle_url: string | null;
    delete_url: string | null;
};

const ACTIVE: StatusMap = {
    "1": { label: "Aktif", color: "green" },
    "0": { label: "Nonaktif", color: "gray" },
};

const columns: Column<Row>[] = [
    { key: "name", label: "Nama", sortable: true },
    { key: "email", label: "Email", sortable: true },
    {
        key: "roles",
        label: "Peran",
        render: (r) => (
            <Group gap={4}>
                {r.roles.map((role) => (
                    <Badge key={role} variant="light" color="gray" radius="sm">
                        {role}
                    </Badge>
                ))}
            </Group>
        ),
    },
    {
        key: "is_active",
        label: "Aktif",
        sortable: true,
        render: (r) => (
            <StatusBadge value={r.is_active ? "1" : "0"} map={ACTIVE} />
        ),
    },
];

export default function UsersIndex({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { active: OptionsInput; role: OptionsInput };
    urls: { create: string };
}) {
    return (
        <>
            <Head title="Pengguna" />
            <PageHeader
                title="Pengguna"
                description="Akun yang bisa masuk ke dasbor, beserta perannya."
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah pengguna
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari nama atau email…"
                emptyText="Belum ada pengguna."
                filters={[
                    {
                        name: "active",
                        label: "Status",
                        type: "select",
                        options: filterOptions.active,
                    },
                    {
                        name: "role",
                        label: "Peran",
                        type: "select",
                        options: filterOptions.role,
                    },
                ]}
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
                        {r.toggle_url && (
                            <ActionButton
                                label={r.is_active ? "Nonaktifkan" : "Aktifkan"}
                                url={r.toggle_url}
                                iconOnly
                                icon={r.is_active ? "lock" : "lock-open"}
                                confirm={
                                    r.is_active
                                        ? `Nonaktifkan akun ${r.name}? Akun ini tidak bisa masuk lagi sampai diaktifkan.`
                                        : `Aktifkan kembali akun ${r.name}?`
                                }
                            />
                        )}
                        {r.delete_url && (
                            <ActionButton
                                label="Hapus"
                                url={r.delete_url}
                                method="delete"
                                iconOnly
                                icon="trash"
                                confirm={`Hapus akun ${r.name}? Tindakan ini tidak bisa dibatalkan.`}
                            />
                        )}
                    </Group>
                )}
            />
        </>
    );
}
