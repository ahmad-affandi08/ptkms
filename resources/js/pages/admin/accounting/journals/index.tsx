import { Head, Link } from "@inertiajs/react";
import { Button, Text } from "@mantine/core";
import {
    DataTable,
    DateText,
    Money,
    PageHeader,
    useCan,
} from "@/admin/components";
import type { Column } from "@/admin/components";
import type { Paginated } from "@/admin/lib/types";

type Row = {
    id: number;
    number: string;
    date: string;
    description: string;
    source: string;
    manual: boolean;
    total: number;
    reversed: boolean;
    url: string;
};

export default function Journals({
    table,
    filterOptions,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { kind: Record<string, string> };
    urls: { create: string };
}) {
    const { can } = useCan();
    const columns: Column<Row>[] = [
        { key: "number", label: "Nomor", sortable: true },
        {
            key: "date",
            label: "Tanggal",
            sortable: true,
            render: (r) => <DateText value={r.date} />,
        },
        { key: "description", label: "Keterangan" },
        {
            key: "source",
            label: "Sumber",
            hideOnMobile: true,
            render: (r) => (
                <Text size="sm" c={r.manual ? "orange.8" : undefined}>
                    {r.source}
                </Text>
            ),
        },
        {
            key: "total",
            label: "Total",
            align: "right",
            render: (r) => <Money value={r.total} />,
        },
        {
            key: "reversed",
            label: "",
            render: (r) =>
                r.reversed ? (
                    <Text size="sm" c="red.7">
                        Dibalik
                    </Text>
                ) : null,
        },
    ];

    return (
        <>
            <Head title="Jurnal" />
            <PageHeader
                title="Jurnal"
                description="Jurnal otomatis dari dokumen dan jurnal manual. Jurnal tidak diubah atau dihapus; salah catat dikoreksi dengan jurnal pembalik."
                actions={
                    can("akuntansi.jurnal") && (
                        <Button component={Link} href={urls.create}>
                            Jurnal manual
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: "kind",
                        label: "Jenis",
                        type: "select",
                        options: filterOptions.kind,
                    },
                    { name: "date", label: "Tanggal", type: "date-range" },
                ]}
                searchPlaceholder="Cari nomor atau keterangan…"
                emptyText="Belum ada jurnal."
            />
        </>
    );
}
