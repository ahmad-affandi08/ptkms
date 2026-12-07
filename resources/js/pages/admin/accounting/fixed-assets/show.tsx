import { Head, Link } from '@inertiajs/react';
import { Button, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import type { SelectOption, StatusMap } from '@/admin/lib/types';

type Asset = {
    id: number;
    code: string;
    name: string;
    category: string;
    status: string;
    serial_number: string | null;
    location: string | null;
    notes: string | null;
    acquired_on: string;
    depreciation_start: string;
    cost: number;
    residual_value: number;
    useful_life_months: number;
    monthly: number;
    accumulated_opening: number;
    accumulated: number;
    book_value: number;
    remaining: number;
    disposed_on: string | null;
    disposal_proceeds: number | null;
    disposal_journal_url: string | null;
    acquisition_journal_url: string | null;
};

type History = {
    id: number;
    period: string;
    amount: number;
    journal: string;
    journal_url: string;
};

const STATUS: StatusMap = {
    active: { label: 'Aktif', color: 'green' },
    disposed: { label: 'Dilepas', color: 'gray' },
};

export default function FixedAssetShow({
    asset,
    history,
    can_manage,
    bank_accounts,
    deletable,
    urls,
}: {
    asset: Asset;
    history: History[];
    can_manage: boolean;
    bank_accounts: SelectOption[];
    deletable: boolean;
    urls: {
        index: string;
        edit: string;
        dispose: string;
        destroy: string;
    };
}) {
    const active = asset.status === 'active';

    return (
        <>
            <Head title={asset.name} />
            <PageHeader
                title={asset.name}
                description={`${asset.code} · ${asset.category}`}
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Aset Tetap', url: urls.index },
                ]}
                actions={
                    can_manage &&
                    active && (
                        <>
                            <Button
                                component={Link}
                                href={urls.edit}
                                variant="default"
                            >
                                Ubah
                            </Button>
                            <ActionButton
                                label="Lepas / jual"
                                url={urls.dispose}
                                icon="cash"
                                modalTitle="Lepas atau jual aset"
                                fields={[
                                    {
                                        name: 'disposed_on',
                                        label: 'Tanggal pelepasan',
                                        type: 'date',
                                        required: true,
                                        defaultValue: new Date()
                                            .toISOString()
                                            .slice(0, 10),
                                    },
                                    {
                                        name: 'proceeds',
                                        label: 'Hasil penjualan (Rp)',
                                        type: 'number',
                                        required: true,
                                        defaultValue: 0,
                                        description:
                                            '0 bila dibuang atau dihapus. Selisih dengan nilai buku dicatat sebagai laba atau rugi pelepasan.',
                                    },
                                    {
                                        name: 'account_id',
                                        label: 'Diterima di akun kas/bank',
                                        type: 'select',
                                        options: bank_accounts,
                                        description:
                                            'Wajib bila hasil penjualan lebih dari 0.',
                                    },
                                ]}
                            />
                            {deletable && (
                                <ActionButton
                                    label="Hapus"
                                    url={urls.destroy}
                                    method="delete"
                                    icon="trash"
                                    confirm="Hapus aset ini? Aset yang belum disusutkan boleh dihapus."
                                />
                            )}
                        </>
                    )
                }
            />
            <Section title="Nilai">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={asset.status}
                                    map={STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Harga perolehan',
                            value: <Money value={asset.cost} />,
                        },
                        {
                            label: 'Nilai sisa',
                            value: <Money value={asset.residual_value} />,
                        },
                        {
                            label: 'Akumulasi penyusutan',
                            value: <Money value={asset.accumulated} />,
                        },
                        {
                            label: 'Nilai buku',
                            value: <Money value={asset.book_value} />,
                        },
                        {
                            label: 'Sisa disusutkan',
                            value: <Money value={asset.remaining} />,
                        },
                        {
                            label: 'Penyusutan per bulan',
                            value: <Money value={asset.monthly} />,
                        },
                        {
                            label: 'Umur ekonomis',
                            value: `${asset.useful_life_months} bulan`,
                        },
                        {
                            label: 'Akumulasi awal (sebelum sistem)',
                            value: <Money value={asset.accumulated_opening} />,
                        },
                        {
                            label: 'Diperoleh',
                            value: <DateText value={asset.acquired_on} />,
                        },
                        {
                            label: 'Mulai disusutkan',
                            value: (
                                <DateText value={asset.depreciation_start} />
                            ),
                        },
                        {
                            label: 'Nomor seri / plat',
                            value: asset.serial_number,
                        },
                        { label: 'Lokasi', value: asset.location },
                        { label: 'Catatan', value: asset.notes, wide: true },
                        {
                            label: 'Jurnal perolehan',
                            value: asset.acquisition_journal_url && (
                                <Link href={asset.acquisition_journal_url}>
                                    Lihat jurnal
                                </Link>
                            ),
                        },
                        ...(asset.disposed_on
                            ? [
                                  {
                                      label: 'Dilepas',
                                      value: (
                                          <DateText value={asset.disposed_on} />
                                      ),
                                  },
                                  {
                                      label: 'Hasil pelepasan',
                                      value: (
                                          <Money
                                              value={
                                                  asset.disposal_proceeds ?? 0
                                              }
                                          />
                                      ),
                                  },
                                  {
                                      label: 'Jurnal pelepasan',
                                      value: asset.disposal_journal_url && (
                                          <Link
                                              href={asset.disposal_journal_url}
                                          >
                                              Lihat jurnal
                                          </Link>
                                      ),
                                  },
                              ]
                            : []),
                    ]}
                />
            </Section>
            <Section title="Riwayat penyusutan" flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Bulan</Table.Th>
                            <Table.Th ta="right">Penyusutan</Table.Th>
                            <Table.Th>Jurnal</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {history.length === 0 && (
                            <Table.Tr>
                                <Table.Td colSpan={3}>
                                    <Text size="sm" c="dimmed">
                                        Belum ada penyusutan yang dijurnalkan.
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        )}
                        {history.map((h) => (
                            <Table.Tr key={h.id}>
                                <Table.Td>{h.period.slice(0, 7)}</Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={h.amount} />
                                </Table.Td>
                                <Table.Td>
                                    <Link href={h.journal_url}>
                                        {h.journal}
                                    </Link>
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
        </>
    );
}
