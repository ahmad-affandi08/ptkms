import { Head, Link, router } from '@inertiajs/react';
import { Table, Text } from '@mantine/core';
import { ActionButton, Money, PageHeader, Section } from '@/admin/components';

type Plan = {
    id: number;
    code: string;
    name: string;
    amount: number;
    url: string;
};
type Run = {
    journal_id: number;
    period: string;
    assets: number;
    total: number;
    journal: string;
    journal_url: string;
    undo_url: string | null;
};

export default function Depreciation({
    month,
    plan,
    total,
    runs,
    can_manage,
    urls,
}: {
    month: string;
    plan: Plan[];
    total: number;
    runs: Run[];
    can_manage: boolean;
    urls: { index: string; run: string; self: string };
}) {
    return (
        <>
            <Head title="Penyusutan aset tetap" />
            <PageHeader
                title="Penyusutan bulanan"
                description="Pratinjau aset yang disusutkan pada bulan terpilih, lalu jurnalkan sekaligus: beban penyusutan didebit, akumulasi penyusutan dikredit."
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Aset Tetap', url: urls.index },
                    { label: 'Penyusutan' },
                ]}
                actions={
                    can_manage && (
                        <ActionButton
                            label={`Jurnalkan ${month}`}
                            url={urls.run}
                            icon="check"
                            color="blue"
                            variant="filled"
                            disabled={plan.length === 0}
                            data={{ month }}
                            confirm={`Jurnalkan penyusutan ${month} sebesar total di bawah?`}
                        />
                    )
                }
            />
            <div className="mb-3 flex items-end gap-3">
                <label className="text-sm">
                    <span className="mb-1 block font-semibold">Bulan</span>
                    <input
                        type="month"
                        value={month}
                        onChange={(e) =>
                            e.target.value &&
                            router.get(
                                urls.self,
                                { month: e.target.value },
                                { preserveState: true },
                            )
                        }
                        className="rounded border border-stone-300 px-2 py-1.5"
                    />
                </label>
            </div>
            <Section title={`Akan disusutkan pada ${month}`} flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Aset</Table.Th>
                            <Table.Th ta="right">Penyusutan</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {plan.length === 0 && (
                            <Table.Tr>
                                <Table.Td colSpan={2}>
                                    <Text size="sm" c="dimmed">
                                        Tidak ada aset yang perlu disusutkan
                                        pada bulan ini.
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        )}
                        {plan.map((p) => (
                            <Table.Tr key={p.id}>
                                <Table.Td>
                                    <Link href={p.url}>
                                        {p.code} · {p.name}
                                    </Link>
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={p.amount} />
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                    {plan.length > 0 && (
                        <Table.Tfoot>
                            <Table.Tr fw={700}>
                                <Table.Td>Total</Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={total} />
                                </Table.Td>
                            </Table.Tr>
                        </Table.Tfoot>
                    )}
                </Table>
            </Section>
            <Section title="Proses yang sudah dijalankan" flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Bulan</Table.Th>
                            <Table.Th>Jurnal</Table.Th>
                            <Table.Th ta="right">Aset</Table.Th>
                            <Table.Th ta="right">Total</Table.Th>
                            <Table.Th />
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {runs.length === 0 && (
                            <Table.Tr>
                                <Table.Td colSpan={5}>
                                    <Text size="sm" c="dimmed">
                                        Belum ada penyusutan yang dijurnalkan.
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        )}
                        {runs.map((r) => (
                            <Table.Tr key={r.journal_id}>
                                <Table.Td>{r.period}</Table.Td>
                                <Table.Td>
                                    <Link href={r.journal_url}>
                                        {r.journal}
                                    </Link>
                                </Table.Td>
                                <Table.Td ta="right">{r.assets}</Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={r.total} />
                                </Table.Td>
                                <Table.Td ta="right">
                                    {r.undo_url && (
                                        <ActionButton
                                            label="Batalkan"
                                            url={r.undo_url}
                                            iconOnly
                                            icon="arrow-back-up"
                                            confirm="Batalkan penyusutan ini? Jurnalnya dibalik dan akumulasi tiap aset dikurangi."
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
