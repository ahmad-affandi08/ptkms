import { Head, Link, router } from '@inertiajs/react';
import { Alert, Badge, Checkbox, SimpleGrid, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';
import { useState } from 'react';

type Line = {
    id: number;
    date: string;
    number: string;
    journal_url: string;
    memo: string | null;
    description: string;
    amount: number;
    cleared: boolean;
};

type Statement = {
    id: number;
    date: string;
    description: string | null;
    amount: number;
    matched: boolean;
};

export default function BankReconciliationShow({
    reconciliation: r,
    lines,
    truncated,
    statement,
    can_manage,
    urls,
}: {
    reconciliation: {
        id: number;
        account: string;
        status: string;
        statement_date: string;
        statement_balance: number;
        opening_balance: number;
        cleared_total: number;
        reconciled: number;
        difference: number;
        completed_at: string | null;
    };
    lines: Line[];
    truncated: boolean;
    statement: Statement[];
    can_manage: boolean;
    urls: {
        index: string;
        toggle: string;
        import: string;
        match: string;
        complete: string;
        destroy: string;
    };
}) {
    const [busy, setBusy] = useState(false);
    const balanced = Math.abs(r.difference) < 0.005;
    const toggle = (line: Line, cleared: boolean) =>
        router.post(
            urls.toggle,
            { journal_line_id: line.id, cleared },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    const unmatched = statement.filter((s) => !s.matched).length;

    return (
        <>
            <Head title="Rekonsiliasi Bank" />
            <PageHeader
                title={`Rekonsiliasi ${r.account}`}
                description={`Rekening koran per ${r.statement_date}`}
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Rekonsiliasi Bank', url: urls.index },
                ]}
                actions={
                    can_manage && (
                        <>
                            <ActionButton
                                label="Cocokkan otomatis"
                                url={urls.match}
                                icon="refresh"
                                disabled={unmatched === 0}
                            />
                            <ActionButton
                                label="Selesaikan"
                                url={urls.complete}
                                icon="check"
                                color="blue"
                                variant="filled"
                                disabled={!balanced}
                                confirm="Selesaikan rekonsiliasi ini? Baris yang ditandai dikunci dan tidak ikut rekonsiliasi lain."
                            />
                            <ActionButton
                                label="Hapus"
                                url={urls.destroy}
                                method="delete"
                                icon="trash"
                                confirm="Hapus rekonsiliasi yang berjalan ini? Tanda dan mutasi yang diimpor ikut terhapus."
                            />
                        </>
                    )
                }
            />
            <Section title="Ringkasan">
                <SimpleGrid cols={{ base: 2, md: 5 }}>
                    {[
                        ['Saldo awal', r.opening_balance],
                        ['Baris ditandai', r.cleared_total],
                        ['Saldo terekonsiliasi', r.reconciled],
                        ['Saldo rekening koran', r.statement_balance],
                        ['Selisih', r.difference],
                    ].map(([label, value]) => (
                        <div key={label as string}>
                            <Text size="xs" c="dimmed" tt="uppercase" fw={600}>
                                {label}
                            </Text>
                            <Text
                                fw={700}
                                className="tnum"
                                c={
                                    label === 'Selisih'
                                        ? balanced
                                            ? 'green'
                                            : 'red'
                                        : undefined
                                }
                            >
                                <Money value={value as number} />
                            </Text>
                        </div>
                    ))}
                </SimpleGrid>
                {r.status === 'completed' && (
                    <Alert color="green" mt="md">
                        Rekonsiliasi selesai pada {r.completed_at}.
                    </Alert>
                )}
            </Section>
            {can_manage && (
                <Section
                    title="Impor mutasi rekening koran"
                    description="CSV dengan kolom Tanggal, Keterangan, dan Jumlah (+ masuk, − keluar), atau Debit (uang keluar) dan Kredit (uang masuk). Mutasi yang sama nilainya dengan baris jurnal (selisih tanggal paling lama 7 hari) dicocokkan dan ditandai otomatis."
                >
                    <input
                        type="file"
                        accept=".csv,.txt,text/csv,text/plain"
                        disabled={busy}
                        aria-label="Berkas CSV mutasi"
                        onChange={(e) => {
                            const input = e.target;
                            const file = input.files?.[0];
                            if (!file) {
                                return;
                            }
                            router.post(
                                urls.import,
                                { file },
                                {
                                    forceFormData: true,
                                    preserveScroll: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => {
                                        setBusy(false);
                                        input.value = '';
                                    },
                                },
                            );
                        }}
                    />
                </Section>
            )}
            {statement.length > 0 && (
                <Section
                    title="Mutasi rekening koran"
                    description={
                        unmatched > 0
                            ? `${unmatched} mutasi belum cocok dengan buku. Catat transaksinya (mis. biaya bank, bunga) lewat jurnal atau voucher, lalu cocokkan ulang.`
                            : 'Semua mutasi sudah cocok dengan buku.'
                    }
                    flush
                >
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Tanggal</Table.Th>
                                <Table.Th>Keterangan</Table.Th>
                                <Table.Th ta="right">Jumlah</Table.Th>
                                <Table.Th>Status</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {statement.map((s) => (
                                <Table.Tr key={s.id}>
                                    <Table.Td>
                                        <DateText value={s.date} />
                                    </Table.Td>
                                    <Table.Td>{s.description}</Table.Td>
                                    <Table.Td ta="right" className="tnum">
                                        <Money value={s.amount} />
                                    </Table.Td>
                                    <Table.Td>
                                        <Badge
                                            color={
                                                s.matched ? 'green' : 'orange'
                                            }
                                            variant="filled"
                                        >
                                            {s.matched
                                                ? 'Cocok'
                                                : 'Belum cocok'}
                                        </Badge>
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Section>
            )}
            <Section
                title="Baris di buku"
                description="Tandai baris yang sudah muncul di rekening koran. Baris yang belum ditandai (mis. cek yang belum cair) tetap terbuka untuk rekonsiliasi berikutnya."
                flush
            >
                {truncated && (
                    <Alert color="orange" m="md">
                        Hanya 500 baris pertama yang ditampilkan. Selesaikan
                        rekonsiliasi per tanggal yang lebih awal dulu.
                    </Alert>
                )}
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th w={44} />
                            <Table.Th>Tanggal</Table.Th>
                            <Table.Th>Jurnal</Table.Th>
                            <Table.Th>Keterangan</Table.Th>
                            <Table.Th ta="right">Masuk</Table.Th>
                            <Table.Th ta="right">Keluar</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {lines.length === 0 && (
                            <Table.Tr>
                                <Table.Td colSpan={6}>
                                    <Text size="sm" c="dimmed">
                                        Tidak ada baris jurnal untuk akun ini
                                        sampai tanggal tersebut.
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        )}
                        {lines.map((l) => (
                            <Table.Tr key={l.id}>
                                <Table.Td>
                                    <Checkbox
                                        aria-label={`Tandai ${l.number}`}
                                        checked={l.cleared}
                                        disabled={!can_manage || busy}
                                        onChange={(e) =>
                                            toggle(l, e.currentTarget.checked)
                                        }
                                    />
                                </Table.Td>
                                <Table.Td>
                                    <DateText value={l.date} />
                                </Table.Td>
                                <Table.Td>
                                    <Link href={l.journal_url}>{l.number}</Link>
                                </Table.Td>
                                <Table.Td>{l.memo || l.description}</Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    {l.amount > 0 && <Money value={l.amount} />}
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    {l.amount < 0 && (
                                        <Money value={-l.amount} />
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
