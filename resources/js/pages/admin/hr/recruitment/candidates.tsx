import { Head, Link, useForm } from '@inertiajs/react';
import { Badge, Button, Group, Stack, Table, Text } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DateField,
    MoneyField,
    PageHeader,
    SelectField,
    TextField,
    TextareaField,
} from '@/admin/components';
import { MasterModal } from '../_parts/MasterModal';

type Candidate = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    source: string | null;
    expected_salary: number | null;
    notes: string | null;
    stage: string;
    rejection_reason: string | null;
    employee_url: string | null;
    next: string | null;
    advance_url: string | null;
    reject_url: string | null;
    hire_url: string | null;
};

const COLOR: Record<string, string> = {
    applied: 'gray',
    screening: 'blue',
    interview: 'violet',
    offer: 'orange',
    hired: 'green',
    rejected: 'red',
};

function AddModal({ url, onClose }: { url: string; onClose: () => void }) {
    const form = useForm({
        name: '',
        phone: '',
        email: '',
        source: '',
        expected_salary: '',
        notes: '',
    });

    return (
        <MasterModal
            title="Tambah kandidat"
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.post(url, { preserveScroll: true, onSuccess: onClose })
            }
        >
            <TextField
                form={form}
                name="name"
                label="Nama"
                required
                maxLength={150}
            />
            <Group grow align="flex-start">
                <TextField
                    form={form}
                    name="phone"
                    label="Telepon"
                    maxLength={32}
                />
                <TextField
                    form={form}
                    name="email"
                    label="Email"
                    maxLength={150}
                />
            </Group>
            <Group grow align="flex-start">
                <TextField
                    form={form}
                    name="source"
                    label="Sumber"
                    placeholder="LinkedIn, referensi, dll."
                    maxLength={80}
                />
                <MoneyField
                    form={form}
                    name="expected_salary"
                    label="Gaji yang diharapkan"
                />
            </Group>
            <TextareaField
                form={form}
                name="notes"
                label="Catatan"
                minRows={3}
                autosize
            />
        </MasterModal>
    );
}

function HireModal({
    row,
    employment,
    onClose,
}: {
    row: Candidate;
    employment: Record<string, string>;
    onClose: () => void;
}) {
    const form = useForm({ join_date: '', employment_status: 'probation' });

    return (
        <MasterModal
            title={`Terima ${row.name}`}
            submitLabel="Terima dan buat karyawan"
            size="md"
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.post(row.hire_url ?? '', { onSuccess: onClose })
            }
        >
            <DateField
                form={form}
                name="join_date"
                label="Tanggal bergabung"
                required
            />
            <SelectField
                form={form}
                name="employment_status"
                label="Status kepegawaian"
                required
                allowDeselect={false}
                options={Object.entries(employment).map(([value, label]) => ({
                    value,
                    label,
                }))}
            />
            <Text size="sm" c="dimmed">
                Data karyawan dibuat dari data kandidat dan lowongan. Lengkapi
                sisanya (NIK, rekening, akun login) di halaman karyawan; daftar
                onboarding siap di menu Onboarding.
            </Text>
        </MasterModal>
    );
}

export default function Candidates({
    opening,
    stages,
    employment,
    candidates,
    urls,
}: {
    opening: { id: number; title: string; status: string };
    stages: Record<string, string>;
    employment: Record<string, string>;
    candidates: Candidate[];
    urls: { store: string; back: string };
}) {
    const [adding, setAdding] = useState(false);
    const [hiring, setHiring] = useState<Candidate | null>(null);

    return (
        <>
            <Head title={`Kandidat ${opening.title}`} />
            <PageHeader
                title={opening.title}
                description={
                    opening.status === 'open'
                        ? 'Lowongan dibuka'
                        : 'Lowongan ditutup'
                }
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Rekrutmen' },
                    { label: opening.title },
                ]}
                actions={
                    <Group gap="xs">
                        <Button
                            component={Link}
                            href={urls.back}
                            variant="default"
                        >
                            Kembali
                        </Button>
                        {opening.status === 'open' && (
                            <Button onClick={() => setAdding(true)}>
                                Tambah kandidat
                            </Button>
                        )}
                    </Group>
                }
            />
            <Table withTableBorder>
                <Table.Thead>
                    <Table.Tr>
                        <Table.Th>Kandidat</Table.Th>
                        <Table.Th>Tahap</Table.Th>
                        <Table.Th />
                    </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                    {candidates.length === 0 && (
                        <Table.Tr>
                            <Table.Td colSpan={3}>
                                <Text size="sm" c="dimmed" ta="center">
                                    Belum ada kandidat.
                                </Text>
                            </Table.Td>
                        </Table.Tr>
                    )}
                    {candidates.map((c) => (
                        <Table.Tr key={c.id}>
                            <Table.Td>
                                <Stack gap={0}>
                                    <Text size="sm" fw={500}>
                                        {c.name}
                                    </Text>
                                    <Text size="xs" c="dimmed">
                                        {[c.phone, c.email, c.source]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </Text>
                                    {c.expected_salary !== null && (
                                        <Text size="xs" c="dimmed">
                                            Harapan gaji Rp{' '}
                                            {c.expected_salary.toLocaleString(
                                                'id-ID',
                                            )}
                                        </Text>
                                    )}
                                    {c.notes && (
                                        <Text size="xs">{c.notes}</Text>
                                    )}
                                    {c.rejection_reason && (
                                        <Text size="xs" c="red">
                                            Ditolak: {c.rejection_reason}
                                        </Text>
                                    )}
                                </Stack>
                            </Table.Td>
                            <Table.Td>
                                <Badge color={COLOR[c.stage]}>
                                    {stages[c.stage]}
                                </Badge>
                            </Table.Td>
                            <Table.Td>
                                <Group gap="xs" justify="flex-end">
                                    {c.advance_url && (
                                        <ActionButton
                                            label={`Ke ${c.next}`}
                                            url={c.advance_url}
                                            size="xs"
                                            variant="light"
                                        />
                                    )}
                                    {c.hire_url && (
                                        <Button
                                            size="compact-sm"
                                            onClick={() => setHiring(c)}
                                        >
                                            Terima
                                        </Button>
                                    )}
                                    {c.reject_url && (
                                        <ActionButton
                                            label="Tolak"
                                            url={c.reject_url}
                                            size="xs"
                                            color="red"
                                            variant="light"
                                            fields={[
                                                {
                                                    name: 'reason',
                                                    label: 'Alasan penolakan',
                                                    type: 'textarea',
                                                    required: true,
                                                },
                                            ]}
                                        />
                                    )}
                                    {c.employee_url && (
                                        <Button
                                            component={Link}
                                            href={c.employee_url}
                                            size="compact-sm"
                                            variant="default"
                                        >
                                            Lihat karyawan
                                        </Button>
                                    )}
                                </Group>
                            </Table.Td>
                        </Table.Tr>
                    ))}
                </Table.Tbody>
            </Table>
            {adding && (
                <AddModal url={urls.store} onClose={() => setAdding(false)} />
            )}
            {hiring && (
                <HireModal
                    row={hiring}
                    employment={employment}
                    onClose={() => setHiring(null)}
                />
            )}
        </>
    );
}
