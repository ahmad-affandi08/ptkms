import { Head, router } from '@inertiajs/react';
import { Alert, Paper, Select, SimpleGrid, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    PageHeader,
    Section,
} from '@/admin/components';

type Entry = {
    id: number;
    effective_date: string;
    kind_label: string;
    note: string | null;
    days: number;
    expires_on: string | null;
};

export default function LeaveBalances({
    isHr,
    employees,
    selected,
    employee,
    balance,
    available,
    entries,
    urls,
}: {
    isHr: boolean;
    employees: Record<string, string> | null;
    selected: string;
    employee: { id: number; name: string; join_date: string | null } | null;
    balance: number | null;
    available: number | null;
    entries: Entry[];
    urls: { index: string; adjust: string | null };
}) {
    return (
        <>
            <Head title="Saldo Cuti" />
            <PageHeader
                title="Saldo Cuti Tahunan"
                breadcrumbs={[{ label: 'SDM' }, { label: 'Saldo Cuti' }]}
                actions={
                    urls.adjust &&
                    employee && (
                        <ActionButton
                            label="Sesuaikan saldo"
                            url={urls.adjust}
                            icon="adjustments-horizontal"
                            modalTitle={`Sesuaikan saldo ${employee.name}`}
                            confirm="Menambah (angka positif) atau mengurangi (negatif) saldo, mis. cuti bersama yang memotong cuti atau saldo awal karyawan lama. Tercatat di log audit."
                            data={{ employee_id: employee.id }}
                            fields={[
                                {
                                    name: 'days',
                                    label: 'Hari (+/-)',
                                    type: 'number',
                                    required: true,
                                },
                                {
                                    name: 'effective_date',
                                    label: 'Berlaku sejak',
                                    type: 'date',
                                    required: true,
                                    defaultValue: new Date()
                                        .toISOString()
                                        .slice(0, 10),
                                },
                                {
                                    name: 'expires_on',
                                    label: 'Hangus pada (opsional, hanya untuk penambahan)',
                                    type: 'date',
                                },
                                {
                                    name: 'note',
                                    label: 'Alasan',
                                    required: true,
                                },
                            ]}
                        />
                    )
                }
            />
            {isHr && employees && (
                <Select
                    aria-label="Karyawan"
                    placeholder="Pilih karyawan"
                    searchable
                    data={Object.entries(employees).map(([value, label]) => ({
                        value,
                        label,
                    }))}
                    value={selected || null}
                    onChange={(v) =>
                        router.get(urls.index, v ? { employee: v } : {}, {
                            preserveState: true,
                            replace: true,
                        })
                    }
                    mb="md"
                    w={{ base: '100%', sm: 320 }}
                />
            )}
            {!employee ? (
                <Alert color="gray">
                    {isHr
                        ? 'Pilih karyawan untuk melihat saldonya.'
                        : 'Akun Anda belum terhubung ke data karyawan.'}
                </Alert>
            ) : (
                <>
                    <SimpleGrid cols={{ base: 1, sm: 3 }} mb="md">
                        <Paper p="md">
                            <Text size="xs" c="dimmed">
                                Saldo saat ini
                            </Text>
                            <Text fz={28} fw={700}>
                                {balance} hari
                            </Text>
                        </Paper>
                        <Paper p="md">
                            <Text size="xs" c="dimmed">
                                Tersedia (dikurangi pengajuan menunggu)
                            </Text>
                            <Text fz={28} fw={700}>
                                {available} hari
                            </Text>
                        </Paper>
                        <Paper p="md">
                            <Text size="xs" c="dimmed">
                                Tanggal masuk
                            </Text>
                            <Text fz="lg" fw={600}>
                                {employee.join_date ? (
                                    <DateText value={employee.join_date} />
                                ) : (
                                    'Belum diisi SDM'
                                )}
                            </Text>
                        </Paper>
                    </SimpleGrid>
                    {!employee.join_date && (
                        <Alert color="red" mb="md">
                            Hak cuti tahunan muncul setelah 12 bulan bekerja;
                            tanggal masuk belum diisi, jadi belum bisa dihitung.
                        </Alert>
                    )}
                    <Section title="Riwayat saldo" flush>
                        <Table.ScrollContainer minWidth={560}>
                            <Table fz="sm">
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th>Berlaku</Table.Th>
                                        <Table.Th>Jenis</Table.Th>
                                        <Table.Th>Keterangan</Table.Th>
                                        <Table.Th ta="right">Hari</Table.Th>
                                        <Table.Th>Hangus</Table.Th>
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {entries.length === 0 ? (
                                        <Table.Tr>
                                            <Table.Td colSpan={5}>
                                                <Text size="sm" c="dimmed">
                                                    Belum ada hak cuti.
                                                </Text>
                                            </Table.Td>
                                        </Table.Tr>
                                    ) : (
                                        entries.map((e) => (
                                            <Table.Tr key={e.id}>
                                                <Table.Td>
                                                    <DateText
                                                        value={e.effective_date}
                                                    />
                                                </Table.Td>
                                                <Table.Td>
                                                    {e.kind_label}
                                                </Table.Td>
                                                <Table.Td>{e.note}</Table.Td>
                                                <Table.Td
                                                    ta="right"
                                                    fw={600}
                                                    c={
                                                        e.days < 0
                                                            ? 'red.7'
                                                            : 'green.8'
                                                    }
                                                    className="tnum"
                                                >
                                                    {e.days > 0 ? '+' : ''}
                                                    {e.days}
                                                </Table.Td>
                                                <Table.Td>
                                                    {e.expires_on ? (
                                                        <DateText
                                                            value={e.expires_on}
                                                        />
                                                    ) : (
                                                        '-'
                                                    )}
                                                </Table.Td>
                                            </Table.Tr>
                                        ))
                                    )}
                                </Table.Tbody>
                            </Table>
                        </Table.ScrollContainer>
                    </Section>
                </>
            )}
        </>
    );
}
