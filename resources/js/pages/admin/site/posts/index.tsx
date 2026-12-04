import { Head, Link } from "@inertiajs/react";
import { Badge, Button } from "@mantine/core";
import { DataTable, DateText, PageHeader } from "@/admin/components";
import type { Column } from "@/admin/components";
import type { Paginated } from "@/admin/lib/types";
import { RowActions, Thumb } from "@/pages/admin/site/_shared/parts";

type Row = {
    id: number;
    url: string;
    delete_url: string;
    thumb: string | null;
    title: string;
    published_at: string | null;
    scheduled: boolean;
};

export default function Index({
    table,
    urls,
}: {
    table: Paginated<Row>;
    urls: { create: string };
}) {
    const columns: Column<Row>[] = [
        { key: "title", label: "Judul" },
        {
            key: "thumb",
            label: "Foto",
            hideOnMobile: true,
            render: (r) => <Thumb src={r.thumb} />,
        },
        {
            key: "published_at",
            label: "Terbit",
            sortable: true,
            render: (r) =>
                r.published_at ? (
                    <>
                        <DateText value={r.published_at} time />{" "}
                        {r.scheduled && (
                            <Badge color="blue" variant="light" size="sm">
                                Terjadwal
                            </Badge>
                        )}
                    </>
                ) : (
                    <Badge color="gray" variant="light" size="sm">
                        Draf
                    </Badge>
                ),
        },
    ];

    return (
        <>
            <Head title="Artikel" />
            <PageHeader
                title="Artikel"
                description="Berita dan tulisan di situs. Kosongkan tanggal terbit untuk draf."
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                rowActions={(r) => <RowActions row={r} noun="artikel" />}
                searchPlaceholder="Cari judul…"
                emptyText="Belum ada artikel."
            />
        </>
    );
}
