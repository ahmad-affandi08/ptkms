import { Head, Link } from '@inertiajs/react';
import { Badge, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';

type Row = {
    code: string;
    name: string;
    symbol: string;
    is_active: boolean;
    is_base: boolean;
    rate: number | null;
    rate_date: string | null;
    url: string | null;
    update_url: string;
};

export default function Currencies({
    currencies,
    can_manage,
    urls,
}: {
    currencies: Row[];
    can_manage: boolean;
    urls: { store: string; revaluation: string };
}) {
    return (
        <>
            <Head title="Mata Uang & Kurs" />
            <PageHeader
                title="Mata Uang & Kurs"
                description="Rupiah adalah mata uang dasar. Dokumen valuta asing dicatat dalam mata uangnya dan dijurnalkan dalam rupiah pada kurs tanggal dokumen."
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Mata Uang & Kurs' },
                ]}
                actions={
                    <>
                        <ActionButton
                            label="Revaluasi kurs"
                            url={urls.revaluation}
                            method="get"
                            icon="refresh"
                        />
                        {can_manage && (
                            <ActionButton
                                label="Tambah mata uang"
                                url={urls.store}
                                icon="plus"
                                color="blue"
                                variant="filled"
                                fields={[
                                    {
                                        name: 'code',
                                        label: 'Kode (ISO, 3 huruf)',
                                        required: true,
                                        placeholder: 'SGD',
                                    },
                                    {
                                        name: 'name',
                                        label: 'Nama',
                                        required: true,
                                        placeholder: 'Dolar Singapura',
                                    },
                                    {
                                        name: 'symbol',
                                        label: 'Simbol',
                                        required: true,
                                        placeholder: 'S$',
                                    },
                                ]}
                            />
                        )}
                    </>
                }
            />
            <Section flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Mata uang</Table.Th>
                            <Table.Th>Simbol</Table.Th>
                            <Table.Th ta="right">Kurs terbaru (Rp)</Table.Th>
                            <Table.Th>Per tanggal</Table.Th>
                            <Table.Th>Status</Table.Th>
                            <Table.Th />
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {currencies.map((c) => (
                            <Table.Tr key={c.code}>
                                <Table.Td>
                                    {c.url ? (
                                        <Link href={c.url}>
                                            {c.code} · {c.name}
                                        </Link>
                                    ) : (
                                        <>
                                            {c.code} · {c.name}
                                        </>
                                    )}
                                </Table.Td>
                                <Table.Td>{c.symbol}</Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    {c.is_base ? (
                                        <Text size="sm" c="dimmed">
                                            mata uang dasar
                                        </Text>
                                    ) : c.rate ? (
                                        <Money value={c.rate} decimals />
                                    ) : (
                                        <Text size="sm" c="orange">
                                            belum ada kurs
                                        </Text>
                                    )}
                                </Table.Td>
                                <Table.Td>
                                    {c.rate_date && (
                                        <DateText value={c.rate_date} />
                                    )}
                                </Table.Td>
                                <Table.Td>
                                    <Badge
                                        color={c.is_active ? 'green' : 'gray'}
                                        variant="light"
                                    >
                                        {c.is_active ? 'Aktif' : 'Nonaktif'}
                                    </Badge>
                                </Table.Td>
                                <Table.Td ta="right">
                                    {can_manage && (
                                        <ActionButton
                                            label="Ubah"
                                            url={c.update_url}
                                            method="put"
                                            icon="pencil"
                                            size="xs"
                                            variant="subtle"
                                            fields={[
                                                {
                                                    name: 'name',
                                                    label: 'Nama',
                                                    required: true,
                                                    defaultValue: c.name,
                                                },
                                                {
                                                    name: 'symbol',
                                                    label: 'Simbol',
                                                    required: true,
                                                    defaultValue: c.symbol,
                                                },
                                                ...(c.is_base
                                                    ? []
                                                    : [
                                                          {
                                                              name: 'is_active',
                                                              label: 'Aktif (bisa dipakai di dokumen baru)',
                                                              type: 'switch' as const,
                                                              defaultValue:
                                                                  c.is_active,
                                                          },
                                                      ]),
                                            ]}
                                        />
                                    )}
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
        </>
    );
}
