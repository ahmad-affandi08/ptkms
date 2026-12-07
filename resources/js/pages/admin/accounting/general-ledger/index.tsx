import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Anchor, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    EmptyState,
    Money,
    PageHeader,
    Section,
    SelectField,
} from '@/admin/components';
import type { SelectOption } from '@/admin/lib/types';
import { RangeBar, ReportTable } from '../shared';
import { ReportHeader } from '@/admin/components';

type LedgerRow = {
    id: number;
    date: string;
    number: string;
    url: string;
    description: string;
    memo: string | null;
    debit: number;
    credit: number;
    balance: number;
};

type Props = {
    range: { from: string; to: string };
    notice?: string | null;
    accounts: SelectOption[];
    account: { id: string; label: string; normal: string } | null;
    ledger: { opening: number; closing: number; rows: LedgerRow[] } | null;
    urls: { index: string; csv: string };
};

const dash = (n: number) => (Math.abs(n) < 0.005 ? '-' : <Money value={n} />);

export default function GeneralLedger({
    range,
    notice,
    accounts,
    account,
    ledger,
    urls,
}: Props) {
    const form = useForm({
        account: account?.id ?? '',
        from: range.from,
        to: range.to,
    });

    return (
        <>
            <Head title="Buku Besar" />
            <PageHeader
                printable
                title="Buku Besar"
                description="Mutasi dan saldo berjalan satu akun pada rentang tanggal."
                actions={
                    ledger && (
                        <ActionButton
                            label="Unduh CSV"
                            url={urls.csv}
                            method="get"
                            newTab
                            icon="download"
                        />
                    )
                }
            />
            <RangeBar form={form} url={urls.index}>
                <SelectField
                    form={form}
                    name="account"
                    label="Akun"
                    options={accounts}
                    placeholder="Pilih akun…"
                    w={{ base: '100%', sm: 320 }}
                />
            </RangeBar>
            {notice && (
                <Alert color="orange" mb="md" className="print:hidden">
                    {notice}
                </Alert>
            )}
            <ReportHeader title="Buku Besar" from={range.from} to={range.to} />
            <Section flush>
                {!ledger || !account ? (
                    <EmptyState
                        icon="books"
                        title="Pilih akun"
                        description="Pilih akun untuk melihat buku besarnya."
                    />
                ) : (
                    <ReportTable>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Tanggal</Table.Th>
                                <Table.Th>Jurnal</Table.Th>
                                <Table.Th>Keterangan</Table.Th>
                                <Table.Th ta="right">Debit</Table.Th>
                                <Table.Th ta="right">Kredit</Table.Th>
                                <Table.Th ta="right">Saldo</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            <Table.Tr c="dimmed">
                                <Table.Td colSpan={5}>Saldo awal</Table.Td>
                                <Table.Td ta="right">
                                    <Money value={ledger.opening} />
                                </Table.Td>
                            </Table.Tr>
                            {ledger.rows.map((r) => (
                                <Table.Tr key={r.id}>
                                    <Table.Td>
                                        <DateText value={r.date} />
                                    </Table.Td>
                                    <Table.Td>
                                        <Anchor
                                            component={Link}
                                            href={r.url}
                                            size="sm"
                                        >
                                            {r.number}
                                        </Anchor>
                                    </Table.Td>
                                    <Table.Td>
                                        {r.description}
                                        {r.memo && (
                                            <Text span c="dimmed">
                                                {' · '}
                                                {r.memo}
                                            </Text>
                                        )}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {dash(r.debit)}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        {dash(r.credit)}
                                    </Table.Td>
                                    <Table.Td ta="right">
                                        <Money value={r.balance} />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        <Table.Tfoot>
                            <Table.Tr fw={700}>
                                <Table.Td colSpan={5}>
                                    Saldo akhir ({account.normal} normal)
                                </Table.Td>
                                <Table.Td ta="right">
                                    <Money value={ledger.closing} />
                                </Table.Td>
                            </Table.Tr>
                        </Table.Tfoot>
                    </ReportTable>
                )}
            </Section>
        </>
    );
}
