import { Head, useForm } from '@inertiajs/react';
import { Table, Text } from '@mantine/core';
import { ActionButton, Money, PageHeader, Section } from '@/admin/components';
import { RangeBar, ReportTable } from '../shared';
import { ReportHeader } from '@/admin/components';

type Group = {
    key: string;
    label: string;
    rows: { code: string; name: string; amount: number }[];
    total: number;
};

type Props = {
    range: { from: string; to: string };
    groups: Group[];
    gross: number;
    net: number;
    empty: boolean;
    urls: { index: string; csv: string };
};

export default function IncomeStatement({
    range,
    groups,
    gross,
    net,
    empty,
    urls,
}: Props) {
    const form = useForm({ from: range.from, to: range.to });

    return (
        <>
            <Head title="Laba Rugi" />
            <PageHeader
                printable
                title="Laba Rugi"
                description="Pendapatan, harga pokok, dan beban pada periode."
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
            <RangeBar form={form} url={urls.index} />
            <ReportHeader title="Laba Rugi" from={range.from} to={range.to} />
            <Section flush>
                <ReportTable>
                    <Table.Tbody>
                        {groups.map((g) => (
                            <GroupRows
                                key={g.key}
                                group={g}
                                gross={g.key === 'cogs' ? gross : null}
                            />
                        ))}
                        <Table.Tr fw={700} fz="md">
                            <Table.Td>Laba (rugi) bersih</Table.Td>
                            <Table.Td ta="right">
                                <Money value={net} colorize />
                            </Table.Td>
                        </Table.Tr>
                    </Table.Tbody>
                </ReportTable>
            </Section>
            {empty && (
                <Text c="dimmed" size="sm">
                    Belum ada jurnal pendapatan atau beban pada periode ini.
                </Text>
            )}
        </>
    );
}

function GroupRows({ group, gross }: { group: Group; gross: number | null }) {
    return (
        <>
            <Table.Tr>
                <Table.Td colSpan={2} fw={700} pt="md">
                    {group.label}
                </Table.Td>
            </Table.Tr>
            {group.rows.map((r) => (
                <Table.Tr key={r.code}>
                    <Table.Td pl="xl">
                        {r.code} · {r.name}
                    </Table.Td>
                    <Table.Td ta="right">
                        <Money value={r.amount} />
                    </Table.Td>
                </Table.Tr>
            ))}
            <Table.Tr>
                <Table.Td>Jumlah {group.label.toLowerCase()}</Table.Td>
                <Table.Td ta="right">
                    <Money value={group.total} />
                </Table.Td>
            </Table.Tr>
            {gross !== null && (
                <Table.Tr fw={700}>
                    <Table.Td>Laba kotor</Table.Td>
                    <Table.Td ta="right">
                        <Money value={gross} colorize />
                    </Table.Td>
                </Table.Tr>
            )}
        </>
    );
}
