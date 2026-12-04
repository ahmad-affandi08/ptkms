import { Head, Link } from "@inertiajs/react";
import { Button, Text } from "@mantine/core";
import { DataTable, DateText, PageHeader } from "@/admin/components";
import type { Column } from "@/admin/components";
import type { Paginated } from "@/admin/lib/types";
import { RowActions, RowSwitch } from "@/pages/admin/site/_shared/parts";

type Row = {
    id: number;
    url: string;
    delete_url: string;
    move_url?: string;
    toggle_urls: Record<string, string>;
    title: string;
    number: string | null;
    valid_until: string | null;
    expired: boolean;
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
        { key: "title", label: "Dokumen" },
        { key: "number", label: "Nomor", hideOnMobile: true },
        {
            key: "valid_until",
            label: "Berlaku s.d.",
            render: (r) => (
                <Text
                    size="sm"
                    c={r.expired ? "red" : undefined}
                    component="span"
                >
                    <DateText value={r.valid_until} />
                </Text>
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
            <Head title="Legalitas & Sertifikat" />
            <PageHeader
                title="Legalitas & Sertifikat"
                description="Izin distribusi, sertifikat, dan dokumen resmi perusahaan. Urutan di sini = urutan di situs."
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah
                    </Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                rowActions={(r) => <RowActions row={r} noun="dokumen" />}
                searchPlaceholder="Cari dokumen, nomor, atau penerbit…"
                emptyText="Belum ada dokumen."
            />
        </>
    );
}
