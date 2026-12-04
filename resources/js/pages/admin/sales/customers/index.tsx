import { Head } from '@inertiajs/react';
import { Button } from '@mantine/core';
import { Link } from '@inertiajs/react';
import {
    ActionButton,
    DataTable,
    Money,
    PageHeader,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { CUSTOMER_STATUS, TitleCell } from '../shared';

type Row = {
    id: number;
    code: string;
    name: string;
    subtitle: string;
    owner: string | null;
    status: string;
    outstanding: number | null;
    url: string;
    edit_url: string | null;
};

type Props = {
    table: Paginated<Row>;
    filterOptions: {
        status: Record<string, string>;
        type: Record<string, string>;
        owner_id: Record<string, string> | null;
    };
    showDebt: boolean;
    urls: { create: string | null };
};

export default function CustomersIndex({
    table,
    filterOptions,
    showDebt,
    urls,
}: Props) {
    const columns: Column<Row>[] = [
        {
            key: 'name',
            label: 'Pelanggan',
            sortable: true,
            render: (r) => (
                <TitleCell href={r.url} title={r.name} sub={r.subtitle} />
            ),
        },
        { key: 'code', label: 'Kode', sortable: true, hideOnMobile: true },
        { key: 'owner', label: 'Sales' },
        {
            key: 'status',
            label: 'Status',
            sortable: true,
            render: (r) => (
                <StatusBadge value={r.status} map={CUSTOMER_STATUS} />
            ),
        },
        ...(showDebt
            ? [
                  {
                      key: 'outstanding',
                      label: 'Piutang',
                      align: 'right' as const,
                      render: (r: Row) =>
                          r.outstanding && r.outstanding > 0 ? (
                              <Money value={r.outstanding} />
                          ) : (
                              '—'
                          ),
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title="Pelanggan" />
            <PageHeader
                title="Pelanggan"
                description="Rumah sakit, klinik, dan instansi yang dilayani."
                actions={
                    urls.create && (
                        <Button component={Link} href={urls.create}>
                            Tambah pelanggan
                        </Button>
                    )
                }
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'status',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.status,
                    },
                    {
                        name: 'type',
                        label: 'Jenis',
                        type: 'select',
                        options: filterOptions.type,
                    },
                    ...(filterOptions.owner_id
                        ? [
                              {
                                  name: 'owner_id',
                                  label: 'Sales',
                                  type: 'select' as const,
                                  options: filterOptions.owner_id,
                              },
                          ]
                        : []),
                ]}
                rowActions={(r) =>
                    r.edit_url && (
                        <ActionButton
                            label="Ubah"
                            url={r.edit_url}
                            method="get"
                            icon="pencil"
                            iconOnly
                        />
                    )
                }
                searchPlaceholder="Cari kode, nama, atau kota…"
                emptyText="Belum ada pelanggan."
            />
        </>
    );
}
