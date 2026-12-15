import { Head, Link } from '@inertiajs/react';
import { Badge, Button, Group, Modal, Stack, Table, Text } from '@mantine/core';
import { useState } from 'react';
import { PageHeader } from '@/admin/components';

type Review = {
    id: number;
    employee: string;
    department: string | null;
    reviewer: string | null;
    status: 'pending' | 'submitted' | 'acknowledged';
    average: number | null;
    scores: Record<string, number>;
    strengths: string | null;
    improvements: string | null;
    reply: string | null;
};

const STATUS: Record<Review['status'], { label: string; color: string }> = {
    pending: { label: 'Belum dinilai', color: 'orange' },
    submitted: { label: 'Sudah dinilai', color: 'blue' },
    acknowledged: { label: 'Sudah dibaca', color: 'green' },
};

export default function CycleShow({
    cycle,
    criteria,
    reviews,
    urls,
}: {
    cycle: { id: number; name: string; status: string; period: string };
    criteria: Record<string, string>;
    reviews: Review[];
    urls: { index: string };
}) {
    const [open, setOpen] = useState<Review | null>(null);
    const done = reviews.filter((r) => r.status !== 'pending').length;

    return (
        <>
            <Head title={cycle.name} />
            <PageHeader
                title={cycle.name}
                description={`${cycle.period} · ${done} dari ${reviews.length} sudah dinilai${cycle.status === 'closed' ? ' · siklus ditutup' : ''}`}
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Penilaian Kinerja', url: urls.index },
                    { label: cycle.name },
                ]}
                actions={
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Kembali
                    </Button>
                }
            />
            <Table withTableBorder>
                <Table.Thead>
                    <Table.Tr>
                        <Table.Th>Karyawan</Table.Th>
                        <Table.Th>Penilai</Table.Th>
                        <Table.Th>Status</Table.Th>
                        <Table.Th>Rata-rata</Table.Th>
                        <Table.Th />
                    </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                    {reviews.map((r) => (
                        <Table.Tr key={r.id}>
                            <Table.Td>
                                <Text size="sm">{r.employee}</Text>
                                <Text size="xs" c="dimmed">
                                    {r.department}
                                </Text>
                            </Table.Td>
                            <Table.Td>
                                <Text size="sm">
                                    {r.reviewer ?? 'Belum ada atasan'}
                                </Text>
                            </Table.Td>
                            <Table.Td>
                                <Badge color={STATUS[r.status].color}>
                                    {STATUS[r.status].label}
                                </Badge>
                            </Table.Td>
                            <Table.Td>
                                {r.average !== null
                                    ? r.average.toFixed(2)
                                    : '–'}
                            </Table.Td>
                            <Table.Td>
                                {r.status !== 'pending' && (
                                    <Button
                                        size="compact-sm"
                                        variant="default"
                                        onClick={() => setOpen(r)}
                                    >
                                        Rincian
                                    </Button>
                                )}
                            </Table.Td>
                        </Table.Tr>
                    ))}
                </Table.Tbody>
            </Table>
            <Modal
                opened={open !== null}
                onClose={() => setOpen(null)}
                title={open ? `${open.employee} · ${cycle.name}` : ''}
                size="lg"
            >
                {open && (
                    <Stack gap="sm">
                        {Object.entries(criteria).map(([key, label]) => (
                            <Group key={key} justify="space-between">
                                <Text size="sm">{label}</Text>
                                <Text size="sm" fw={600}>
                                    {open.scores[key] ?? '–'}
                                </Text>
                            </Group>
                        ))}
                        {open.strengths && (
                            <div>
                                <Text size="xs" c="dimmed">
                                    Kekuatan
                                </Text>
                                <Text
                                    size="sm"
                                    style={{ whiteSpace: 'pre-wrap' }}
                                >
                                    {open.strengths}
                                </Text>
                            </div>
                        )}
                        {open.improvements && (
                            <div>
                                <Text size="xs" c="dimmed">
                                    Yang perlu ditingkatkan
                                </Text>
                                <Text
                                    size="sm"
                                    style={{ whiteSpace: 'pre-wrap' }}
                                >
                                    {open.improvements}
                                </Text>
                            </div>
                        )}
                        {open.reply && (
                            <div>
                                <Text size="xs" c="dimmed">
                                    Tanggapan karyawan
                                </Text>
                                <Text
                                    size="sm"
                                    style={{ whiteSpace: 'pre-wrap' }}
                                >
                                    {open.reply}
                                </Text>
                            </div>
                        )}
                    </Stack>
                )}
            </Modal>
        </>
    );
}
