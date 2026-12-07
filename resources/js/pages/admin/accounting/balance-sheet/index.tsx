import { Head, useForm } from '@inertiajs/react';
import { SimpleGrid, Table, Text } from '@mantine/core';
import { ActionButton, Money, PageHeader, Section } from '@/admin/components';
import { RangeBar, ReportTable } from '../shared';
import { ReportHeader } from '@/admin/components';

type Row = { code: string; name: string; amount: number };

type Props = {
    range: { to: string };
    assets: Row[];
    liabilities: Row[];
    equity: Row[];
    earnings: number;
    totals: {
        assets: number;
        liabilities: number;
        equities: number;
        liabilities_equities: number;
    };
    difference: number;
    urls: { index: string; csv: string };
};

function Rows({ rows }: { rows: Row[] }) {
    return (
        <>
            {rows.map((r) => (
                <Table.Tr key={r.code}>
                    <Table.Td pl="lg">
                        {r.code} · {r.name}
                    </Table.Td>
                    <Table.Td ta="right">
                        <Money value={r.amount} />
                    </Table.Td>
                </Table.Tr>
            ))}
        </>
    );
}

export default function BalanceSheet({
    range,
    assets,
    liabilities,
    equity,
    earnings,
    totals,
    difference,
    urls,
}: Props) {
    const form = useForm({ to: range.to });

    return (
        <>
            <Head title="Neraca" />
            <PageHeader
                printable
                title="Neraca"
                description="Aset, kewajiban, dan ekuitas per tanggal."
                actions={
                    <ActionButton
                        label="Unduh CSV"
                        url={urls.csv}
                        method="get"
                        newTab
                        icon="download"
                    />
                }
            />
            <RangeBar form={form} url={urls.index} asOf />
            <SimpleGrid cols={{ base: 1, md: 2 }} spacing="md">
                <ReportHeader title="Neraca" to={range.to} />
                <Section flush>
                    <ReportTable>
                        <Table.Tbody>
                            <Table.Tr>
                                <Table.Td colSpan={2} fw={700}>
                                    Aset
                                </Table.Td>
                            </Table.Tr>
                            <Rows rows={assets} />
                            <Table.Tr fw={700}>
                                <Table.Td>Total aset</Table.Td>
                                <Table.Td ta="right">
                                    <Money value={totals.assets} />
                                </Table.Td>
                            </Table.Tr>
                        </Table.Tbody>
                    </ReportTable>
                </Section>
                <Section flush>
                    <ReportTable>
                        <Table.Tbody>
                            <Table.Tr>
                                <Table.Td colSpan={2} fw={700}>
                                    Kewajiban
                                </Table.Td>
                            </Table.Tr>
                            <Rows rows={liabilities} />
                            <Table.Tr>
                                <Table.Td>Total kewajiban</Table.Td>
                                <Table.Td ta="right">
                                    <Money value={totals.liabilities} />
                                </Table.Td>
                            </Table.Tr>
                            <Table.Tr>
                                <Table.Td colSpan={2} fw={700} pt="md">
                                    Ekuitas
                                </Table.Td>
                            </Table.Tr>
                            <Rows rows={equity} />
                            <Table.Tr>
                                <Table.Td pl="lg">
                                    Laba berjalan{' '}
                                    <Text span c="dimmed">
                                        (belum ditutup)
                                    </Text>
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money value={earnings} />
                                </Table.Td>
                            </Table.Tr>
                            <Table.Tr>
                                <Table.Td>Total ekuitas</Table.Td>
                                <Table.Td ta="right">
                                    <Money value={totals.equities} />
                                </Table.Td>
                            </Table.Tr>
                            <Table.Tr fw={700}>
                                <Table.Td>Total kewajiban + ekuitas</Table.Td>
                                <Table.Td ta="right">
                                    <Money
                                        value={totals.liabilities_equities}
                                    />
                                </Table.Td>
                            </Table.Tr>
                        </Table.Tbody>
                    </ReportTable>
                </Section>
            </SimpleGrid>
            {Math.abs(difference) > 0.005 && (
                <Text c="red.7" size="sm">
                    Neraca tidak seimbang: selisih <Money value={difference} />.
                    Biasanya saldo awal belum dimasukkan.
                </Text>
            )}
        </>
    );
}
