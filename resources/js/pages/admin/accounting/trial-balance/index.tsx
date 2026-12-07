import { Head, useForm } from '@inertiajs/react';
import { Table, Text } from '@mantine/core';
import {
    ActionButton,
    EmptyState,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';
import { RangeBar, ReportTable } from '../shared';
import { ReportHeader } from '@/admin/components';

type Row = {
    id: number;
    code: string;
    name: string;
    opening: number;
    debit: number;
    credit: number;
    closing_debit: number;
    closing_credit: number;
};

type Props = {
    range: { from: string; to: string };
    rows: Row[];
    totals: {
        debit: number;
        credit: number;
        closing_debit: number;
        closing_credit: number;
    };
    balanced: boolean;
    urls: { index: string; csv: string };
};

const dash = (n: number) => (Math.abs(n) < 0.005 ? '-' : <Money value={n} />);

export default function TrialBalance({
    range,
    rows,
    totals,
    balanced,
    urls,
}: Props) {
    const form = useForm({ from: range.from, to: range.to });

    return (
        <>
            <Head title="Neraca Saldo" />
            <PageHeader
                printable
                title="Neraca Saldo"
                description="Saldo awal, mutasi, dan saldo akhir tiap akun pada periode."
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
            <ReportHeader
                title="Neraca Saldo"
                from={range.from}
                to={range.to}
            />
            <Section flush>
                {rows.length === 0 ? (
                    <EmptyState
                        icon="scale"
                        title="Belum ada jurnal pada periode ini."
                    />
                ) : (
                    <ReportTable>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Akun</Table.Th>
                                <Table.Th ta="right">Saldo awal</Table.Th>
                                <Table.Th ta="right">Debit</Table.Th>
                                <Table.Th ta="right">Kredit</Table.Th>
                                <Table.Th ta="right">
                                    Saldo akhir (debit)
                                </Table.Th>
                                <Table.Th ta="right">
                                    Saldo akhir (kredit)
                                </Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {rows.map((r) => (
                                <Table.Tr key={r.id}>
                                    <Table.Td>
                                        {r.code} · {r.name}
                                    </Table.Td>
                                    <Table.Td ta="right" c="dimmed">
                                        {Math.abs(r.opening) < 0.005 ? (
                                            '-'
                                        ) : (
                                            <>
                                                <Money
                                                    value={Math.abs(r.opening)}
                                                />
                                                {r.opening < 0 ? ' K' : ' D'}
                                            </>
                                        )}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {dash(r.debit)}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {dash(r.credit)}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {dash(r.closing_debit)}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {dash(r.closing_credit)}
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        <Table.Tfoot>
                            <Table.Tr fw={700}>
                                <Table.Td>Total</Table.Td>
                                <Table.Td />
                                <Table.Td ta="right">
                                    <Money value={totals.debit} />
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money value={totals.credit} />
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money value={totals.closing_debit} />
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money value={totals.closing_credit} />
                                </Table.Td>
                            </Table.Tr>
                        </Table.Tfoot>
                    </ReportTable>
                )}
            </Section>
            {rows.length > 0 && !balanced && (
                <Text c="red.7" size="sm">
                    Neraca saldo tidak seimbang. Hubungi administrator.
                </Text>
            )}
        </>
    );
}
