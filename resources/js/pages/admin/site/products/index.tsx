import { Head, Link } from "@inertiajs/react";
import { Badge, Button, Text } from "@mantine/core";
import { DataTable, PageHeader } from "@/admin/components";
import type { Column } from "@/admin/components";
import type { Paginated } from "@/admin/lib/types";
import { RowActions, RowSwitch, Thumb } from "@/pages/admin/site/_shared/parts";

type Row = {
    id: number;
    url: string;
    delete_url: string;
    move_url?: string;
    toggle_urls: Record<string, string>;
    thumb: string | null;
    name: string;
    model: string | null;
    type: string;
    category: string | null;
    brand: string | null;
    is_featured: boolean;
    is_published: boolean;
};

export default function Index({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        type: Record<string, string>;
        category: Record<string, string>;
        brand: Record<string, string>;
    };
    urls: { create: string };
}) {
    const columns: Column<Row>[] = [
        {
            key: "name",
            label: "Nama",
            sortable: true,
            render: (r) => (
                <div>
                    <Text fw={600} size="sm">
                        {r.name}
                    </Text>
                    {r.model && (
                        <Text size="xs" c="dimmed">
                            {r.model}
                        </Text>
                    )}
                </div>
            ),
        },
        {
            key: "thumb",
            label: "Foto",
            hideOnMobile: true,
            render: (r) => <Thumb src={r.thumb} />,
        },
        {
            key: "type",
            label: "Jenis",
            render: (r) => (
                <Badge
                    variant="light"
                    color={r.type === "software" ? "cyan" : "gray"}
                >
                    {filterOptions.type[r.type] ?? r.type}
                </Badge>
            ),
        },
        { key: "category", label: "Kategori", hideOnMobile: true },
        { key: "brand", label: "Brand", hideOnMobile: true },
        {
            key: "is_featured",
            label: "Unggulan",
            render: (r) => (
                <RowSwitch
                    checked={r.is_featured}
                    url={r.toggle_urls.is_featured}
                    label="Unggulan di beranda"
                />
            ),
        },
        {
            key: "is_published",
            label: "Tampil",
            render: (r) => (
                <RowSwitch
                    checked={r.is_published}
                    url={r.toggle_urls.is_published}
                    label="Tampilkan di situs"
                />
            ),
        },
    ];

    return (
        <>
            <Head title="Produk" />
            <PageHeader
                title="Produk"
                description="Katalog alat kesehatan dan software. Urutan di sini = urutan di situs."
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
                    {
                        name: "product_category_id",
                        label: "Kategori",
                        type: "select",
                        options: filterOptions.category,
                    },
                    {
                        name: "brand_id",
                        label: "Brand",
                        type: "select",
                        options: filterOptions.brand,
                    },
                ]}
                rowActions={(r) => <RowActions row={r} noun="produk" />}
                searchPlaceholder="Cari nama, tipe, atau nomor izin edar…"
                emptyText="Belum ada produk."
            />
        </>
    );
}
