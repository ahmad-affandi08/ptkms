import { Head, Link } from '@inertiajs/react';
import { Button } from '@mantine/core';
import { ActionButton, DataTable, PageHeader } from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { PartnerMap } from '../parts/PartnerMap';
import type { MapData } from '../parts/PartnerMap';

type Row = {
    id: number;
    province_name: string;
    hospital_name: string;
    address: string;
    maintenance_count: number;
    recorded: number;
    customer: string | null;
    url: string;
    delete_url: string;
};

const columns: Column<Row>[] = [
    { key: 'province_name', label: 'Provinsi', sortable: true },
    {
        key: 'hospital_name',
        label: 'Rumah sakit',
        sortable: true,
        render: (r) => (
            <div>
                <div className="font-semibold">{r.hospital_name}</div>
                <div className="text-xs text-stone-500">{r.address}</div>
            </div>
        ),
    },
    {
        key: 'customer',
        label: 'Pelanggan',
        hideOnMobile: true,
        render: (r) => r.customer ?? '-',
    },
    {
        key: 'maintenance_count',
        label: 'Sebelum sistem',
        sortable: true,
        align: 'right',
        hideOnMobile: true,
    },
    {
        key: 'recorded',
        label: 'Tercatat di sistem',
        align: 'right',
        hideOnMobile: true,
    },
    {
        key: 'total',
        label: 'Total servis',
        align: 'right',
        render: (r) => r.maintenance_count + r.recorded,
    },
];

export default function Index({
    table,
    filterOptions,
    map,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: { province_code: Record<string, string> };
    map: MapData;
    urls: { create: string };
}) {
    return (
        <>
            <Head title="Mitra Rumah Sakit" />
            <PageHeader
                title="Mitra Rumah Sakit (Peta)"
                description="Rumah sakit mitra per provinsi. Total servis = riwayat sebelum sistem + laporan servis selesai milik pelanggan yang tertaut."
                breadcrumbs={[
                    { label: 'Servis' },
                    { label: 'Mitra Rumah Sakit' },
                ]}
                actions={
                    <Button component={Link} href={urls.create}>
                        Tambah
                    </Button>
                }
            />
            <PartnerMap map={map} />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'province_code',
                        label: 'Provinsi',
                        type: 'select',
                        options: filterOptions.province_code,
                    },
                ]}
                searchPlaceholder="Cari provinsi, rumah sakit, alamat…"
                emptyText="Belum ada rumah sakit mitra."
                rowActions={(r) => (
                    <ActionButton
                        label="Hapus"
                        iconOnly
                        icon="trash"
                        method="delete"
                        url={r.delete_url}
                        confirm={`Hapus ${r.hospital_name}?`}
                    />
                )}
            />
        </>
    );
}
