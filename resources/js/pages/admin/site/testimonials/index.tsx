import { Head, Link } from "@inertiajs/react";
import { Button } from "@mantine/core";
import { DataTable, PageHeader } from "@/admin/components";
import type { Column } from "@/admin/components";
import type { Paginated } from "@/admin/lib/types";
import { RowActions, RowSwitch } from "@/pages/admin/site/_shared/parts";

type Row = {
    id: number;
    url: string;
    delete_url: string;
    move_url?: string;
    toggle_urls: Record<string, string>;
    name: string;
    institution: string | null;
    quote: string;
    is_published: boolean;
};

export default function Index({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { create: string };
}) {
    const columns: Column<Row>[] = [
        { key: "name", label: "Nama" },
        { key: "institution", label: "Instansi", hideOnMobile: true },
        {
            key: "quote",
            label: "Testimoni",
            hideOnMobile: true,
            render: (r) => (
                <span className="line-clamp-2 max-w-md">{r.quote}</span>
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
            <Head title="Testimoni" />
            <PageHeader
                title="Testimoni"
                description="Kesan pelanggan yang tampil di situs. Urutan di sini = urutan di situs."
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                rowActions={(r) => <RowActions row={r} noun="testimoni" />}
                searchPlaceholder="Cari nama, instansi, atau isi…"
                emptyText="Belum ada testimoni."
            />
        </>
    );
}
