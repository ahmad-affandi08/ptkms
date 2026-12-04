import { Head, Link } from "@inertiajs/react";
import { Avatar, Button } from "@mantine/core";
import {
    ActionButton,
    DataTable,
    PageHeader,
    StatusBadge,
} from "@/admin/components";
import type { Column } from "@/admin/components";
import type { Paginated, StatusMap } from "@/admin/lib/types";

type Row = {
    id: number;
    name: string;
    type: string;
    sort: number | null;
    is_published: boolean;
    logo: string | null;
    url: string;
    toggle_url: string;
    delete_url: string;
};

const TYPE: StatusMap = {
    brand: { label: "Brand / Prinsipal", color: "blue" },
    client: { label: "Klien", color: "teal" },
};

export default function Index({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { type: Record<string, string> };
    urls: { create: string };
}) {
    const columns: Column<Row>[] = [
        {
            key: "name",
            label: "Nama",
            sortable: true,
            render: (r) => (
                <div className="flex items-center gap-2">
                    <Avatar src={r.logo} radius="sm" size={32} alt="">
                        {r.name.slice(0, 1)}
                    </Avatar>
                    <span className="font-semibold">{r.name}</span>
                </div>
            ),
        },
        {
            key: "type",
            label: "Jenis",
            sortable: true,
            render: (r) => <StatusBadge value={r.type} map={TYPE} />,
        },
        { key: "sort", label: "Urutan", sortable: true, hideOnMobile: true },
        {
            key: "is_published",
            label: "Tampil",
            render: (r) => (
                <StatusBadge
                    value={r.is_published ? "yes" : "no"}
                    map={{
                        yes: { label: "Tampil", color: "green" },
                        no: { label: "Disembunyikan", color: "gray" },
                    }}
                />
            ),
        },
    ];

    return (
        <>
            <Head title="Brand & Klien" />
            <PageHeader
                title="Brand & Klien"
                description="Logo brand dan klien yang tampil di situs publik."
                breadcrumbs={[
                    { label: "Perusahaan" },
                    { label: "Brand & Klien" },
                ]}
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah
                    </Button>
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
                        options: filterOptions.type,
                    },
                ]}
                searchPlaceholder="Cari nama…"
                emptyText="Belum ada brand atau klien."
                rowActions={(r) => (
                    <div className="flex justify-end gap-1">
                        <ActionButton
                            label={r.is_published ? "Sembunyikan" : "Tampilkan"}
                            iconOnly
                            icon="eye"
                            url={r.toggle_url}
                        />
                        <ActionButton
                            label="Hapus"
                            iconOnly
                            icon="trash"
                            method="delete"
                            url={r.delete_url}
                            confirm={`Hapus ${r.name}?`}
                        />
                    </div>
                )}
            />
        </>
    );
}
