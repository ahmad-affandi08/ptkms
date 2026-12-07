import { Head, Link, useForm } from '@inertiajs/react';
import { Badge, Button, Group, SimpleGrid, Table, Text } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    RowButton,
    DateField,
    DateText,
    KeyValue,
    PageHeader,
    PersonAvatar,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';
import { MasterModal } from '../_parts/MasterModal';

type Opt = Record<string, string>;
type Contract = {
    id: number;
    type: string;
    type_label: string;
    number: string | null;
    notes: string | null;
    start_date: string;
    end_date: string | null;
    update_url: string;
    destroy_url: string;
};
type Doc = {
    id: number;
    name: string;
    size: number;
    url: string;
    destroy_url: string | null;
};

type Employee = {
    photo_url: string | null;
    photo_full_url: string | null;
    id: number;
    employee_no: string;
    full_name: string;
    gender: string | null;
    religion: string | null;
    birth_place: string | null;
    birth_date: string | null;
    marital_label: string | null;
    dependents: number;
    phone: string | null;
    personal_email: string | null;
    address: string | null;
    emergency_name: string | null;
    emergency_relation: string | null;
    emergency_phone: string | null;
    job_title: string | null;
    department: string | null;
    manager: string | null;
    schedule: string | null;
    location: string | null;
    account: string | null;
    employment_label: string;
    attendance_label: string;
    join_date: string | null;
    contract_end_date: string | null;
    status: string;
    status_label: string;
    end_date: string | null;
    end_reason: string | null;
    notes: string | null;
};

type Sensitive = {
    nik: string | null;
    npwp: string | null;
    bpjs_kesehatan_no: string | null;
    bpjs_ketenagakerjaan_no: string | null;
    bank_name: string | null;
    bank_account_no: string | null;
    bank_account_name: string | null;
};

function ContractModal({
    contract,
    storeUrl,
    employment,
    onClose,
}: {
    contract: Contract | null;
    storeUrl: string;
    employment: Opt;
    onClose: () => void;
}) {
    const form = useForm({
        type: contract?.type ?? 'pkwt',
        number: contract?.number ?? '',
        start_date: contract?.start_date ?? '',
        end_date: contract?.end_date ?? '',
        notes: contract?.notes ?? '',
    });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <MasterModal
            title={contract ? 'Ubah kontrak' : 'Tambah kontrak'}
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                contract
                    ? form.put(contract.update_url, done)
                    : form.post(storeUrl, done)
            }
        >
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                <SelectField
                    form={form}
                    name="type"
                    label="Jenis"
                    required
                    options={employment}
                    allowDeselect={false}
                />
                <TextField form={form} name="number" label="Nomor perjanjian" />
                <DateField
                    form={form}
                    name="start_date"
                    label="Mulai"
                    required
                />
                <DateField
                    form={form}
                    name="end_date"
                    label="Berakhir"
                    required={['pkwt', 'magang', 'probation'].includes(
                        form.data.type,
                    )}
                    description="Kosong untuk PKWTT. Percobaan paling lama 3 bulan; PKWT paling lama 5 tahun termasuk perpanjangan (PP 35/2021)."
                />
            </SimpleGrid>
            <TextField form={form} name="notes" label="Catatan" />
        </MasterModal>
    );
}

export default function EmployeeShow({
    employee: e,
    sensitive,
    contracts,
    contractNote,
    documents,
    can,
    options,
    urls,
    defaults,
}: {
    employee: Employee;
    sensitive: Sensitive | null;
    contracts: Contract[];
    contractNote: string | null;
    documents: Doc[];
    can: { manage: boolean; account: boolean; offboard: boolean };
    options: { employment: Opt; offboard: Opt };
    urls: {
        index: string;
        edit: string | null;
        account: string;
        offboard: string;
        contracts: string;
    };
    defaults: { account_email: string; today: string };
}) {
    const [contract, setContract] = useState<Contract | 'new' | null>(null);
    const gender =
        e.gender === 'L' ? 'Laki-laki' : e.gender === 'P' ? 'Perempuan' : null;

    return (
        <>
            <Head title={e.full_name} />
            <PageHeader
                title={e.full_name}
                description={[e.employee_no, e.job_title]
                    .filter(Boolean)
                    .join(' · ')}
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Karyawan', url: urls.index },
                    { label: e.full_name },
                ]}
                actions={
                    <>
                        {urls.edit && (
                            <Button
                                component={Link}
                                href={urls.edit}
                                variant="default"
                            >
                                Ubah
                            </Button>
                        )}
                        {can.account && (
                            <ActionButton
                                label="Buat akun"
                                url={urls.account}
                                icon="key"
                                modalTitle="Buat akun login"
                                confirm="Karyawan menerima email berisi tautan untuk membuat kata sandi, lalu bisa absen dan mengajukan cuti. Hak akses lain diberikan Admin Sistem."
                                fields={[
                                    {
                                        name: 'email',
                                        label: 'Email kerja',
                                        required: true,
                                        defaultValue: defaults.account_email,
                                    },
                                ]}
                            />
                        )}
                        {can.offboard && (
                            <ActionButton
                                label="Berhenti"
                                url={urls.offboard}
                                color="red"
                                icon="logout"
                                modalTitle="Karyawan berhenti"
                                confirm="Akun login karyawan ini akan dinonaktifkan segera. Riwayat absensi dan cuti tetap tersimpan."
                                fields={[
                                    {
                                        name: 'status',
                                        label: 'Jenis',
                                        type: 'select',
                                        options: options.offboard,
                                        required: true,
                                    },
                                    {
                                        name: 'end_date',
                                        label: 'Tanggal berhenti',
                                        type: 'date',
                                        required: true,
                                        defaultValue: defaults.today,
                                    },
                                    { name: 'end_reason', label: 'Alasan' },
                                ]}
                            />
                        )}
                    </>
                }
            />

            <Section
                title="Data pribadi"
                actions={
                    <Badge color={e.status === 'active' ? 'green' : 'gray'}>
                        {e.status_label}
                    </Badge>
                }
            >
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
                    <a
                        href={e.photo_full_url ?? undefined}
                        target="_blank"
                        rel="noreferrer"
                        aria-label={
                            e.photo_full_url
                                ? 'Lihat foto ukuran penuh'
                                : undefined
                        }
                        className={`shrink-0 ${e.photo_full_url ? '' : 'pointer-events-none'}`}
                    >
                        <PersonAvatar
                            name={e.full_name}
                            src={e.photo_url}
                            size={104}
                        />
                    </a>
                    <div className="min-w-0 flex-1">
                        <KeyValue
                            columns={3}
                            items={[
                                { label: 'Jenis kelamin', value: gender },
                                { label: 'Agama', value: e.religion },
                                {
                                    label: 'Tempat, tanggal lahir',
                                    value:
                                        e.birth_place || e.birth_date ? (
                                            <>
                                                {e.birth_place}
                                                {e.birth_place && e.birth_date
                                                    ? ', '
                                                    : ''}
                                                <DateText
                                                    value={e.birth_date}
                                                    long
                                                />
                                            </>
                                        ) : null,
                                },
                                {
                                    label: 'Status perkawinan',
                                    value: e.marital_label,
                                },
                                { label: 'Tanggungan', value: e.dependents },
                                { label: 'No. HP / WhatsApp', value: e.phone },
                                {
                                    label: 'Email pribadi',
                                    value: e.personal_email,
                                },
                                {
                                    label: 'Alamat domisili',
                                    value: e.address,
                                    wide: true,
                                },
                                {
                                    label: 'Kontak darurat',
                                    value: [
                                        e.emergency_name,
                                        e.emergency_relation &&
                                            `(${e.emergency_relation})`,
                                        e.emergency_phone,
                                    ]
                                        .filter(Boolean)
                                        .join(' '),
                                    wide: true,
                                },
                            ]}
                        />
                    </div>
                </div>
            </Section>

            <Section title="Kepegawaian">
                <KeyValue
                    columns={3}
                    items={[
                        { label: 'Departemen', value: e.department },
                        { label: 'Jabatan', value: e.job_title },
                        { label: 'Atasan langsung', value: e.manager },
                        {
                            label: 'Status kepegawaian',
                            value: e.employment_label,
                        },
                        {
                            label: 'Tanggal masuk',
                            value: <DateText value={e.join_date} long />,
                        },
                        {
                            label: 'Kontrak berakhir',
                            value: (
                                <DateText value={e.contract_end_date} long />
                            ),
                        },
                        { label: 'Jadwal kerja', value: e.schedule },
                        { label: 'Lokasi kerja', value: e.location },
                        { label: 'Tipe absen', value: e.attendance_label },
                        { label: 'Akun login', value: e.account },
                        ...(e.status !== 'active'
                            ? [
                                  {
                                      label: 'Tanggal berhenti',
                                      value: (
                                          <DateText value={e.end_date} long />
                                      ),
                                  },
                                  {
                                      label: 'Alasan berhenti',
                                      value: e.end_reason,
                                  },
                              ]
                            : []),
                    ]}
                />
            </Section>

            {sensitive && (
                <Section
                    title="Data sensitif"
                    description="Disimpan terenkripsi dan tidak dicatat di log audit."
                >
                    <KeyValue
                        columns={3}
                        items={[
                            { label: 'NIK (KTP)', value: sensitive.nik },
                            { label: 'NPWP', value: sensitive.npwp },
                            {
                                label: 'No. BPJS Kesehatan',
                                value: sensitive.bpjs_kesehatan_no,
                            },
                            {
                                label: 'No. BPJS Ketenagakerjaan',
                                value: sensitive.bpjs_ketenagakerjaan_no,
                            },
                            { label: 'Bank', value: sensitive.bank_name },
                            {
                                label: 'No. rekening',
                                value: sensitive.bank_account_no,
                            },
                            {
                                label: 'Nama pemilik rekening',
                                value: sensitive.bank_account_name,
                            },
                        ]}
                    />
                </Section>
            )}

            <Section
                title="Riwayat kontrak"
                description={contractNote ?? undefined}
                flush
                actions={
                    can.manage && (
                        <Button size="xs" onClick={() => setContract('new')}>
                            Tambah kontrak
                        </Button>
                    )
                }
            >
                {contracts.length === 0 ? (
                    <Text size="sm" c="dimmed" p="md">
                        Belum ada kontrak tercatat.
                    </Text>
                ) : (
                    <Table.ScrollContainer minWidth={560}>
                        <Table fz="sm">
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>Jenis</Table.Th>
                                    <Table.Th>Nomor</Table.Th>
                                    <Table.Th>Mulai</Table.Th>
                                    <Table.Th>Berakhir</Table.Th>
                                    <Table.Th>Catatan</Table.Th>
                                    {can.manage && <Table.Th />}
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {contracts.map((c) => (
                                    <Table.Tr key={c.id}>
                                        <Table.Td>
                                            <Badge color="gray">
                                                {c.type_label}
                                            </Badge>
                                        </Table.Td>
                                        <Table.Td>{c.number ?? '-'}</Table.Td>
                                        <Table.Td>
                                            <DateText value={c.start_date} />
                                        </Table.Td>
                                        <Table.Td>
                                            {c.end_date ? (
                                                <DateText value={c.end_date} />
                                            ) : (
                                                'Tanpa batas'
                                            )}
                                        </Table.Td>
                                        <Table.Td>{c.notes ?? '-'}</Table.Td>
                                        {can.manage && (
                                            <Table.Td>
                                                <Group
                                                    gap="xs"
                                                    justify="flex-end"
                                                    wrap="nowrap"
                                                >
                                                    <RowButton
                                                        label="Ubah"
                                                        onClick={() =>
                                                            setContract(c)
                                                        }
                                                    />
                                                    <ActionButton
                                                        label="Hapus"
                                                        url={c.destroy_url}
                                                        method="delete"
                                                        iconOnly
                                                        icon="trash"
                                                        confirm="Hapus kontrak ini?"
                                                    />
                                                </Group>
                                            </Table.Td>
                                        )}
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </Table.ScrollContainer>
                )}
            </Section>

            <Section title="Dokumen">
                {documents.length === 0 ? (
                    <Text size="sm" c="dimmed">
                        Belum ada berkas.
                    </Text>
                ) : (
                    <ul className="m-0 grid list-none gap-1.5 p-0 text-sm">
                        {documents.map((doc) => (
                            <li key={doc.id}>
                                <a
                                    href={doc.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline"
                                >
                                    {doc.name}
                                </a>{' '}
                                <span className="text-stone-500">
                                    ({Math.max(1, Math.round(doc.size / 1024))}{' '}
                                    KB)
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                {e.notes && (
                    <Text size="sm" mt="md">
                        <strong>Catatan internal:</strong> {e.notes}
                    </Text>
                )}
            </Section>

            {contract && (
                <ContractModal
                    key={contract === 'new' ? 'new' : contract.id}
                    contract={contract === 'new' ? null : contract}
                    storeUrl={urls.contracts}
                    employment={options.employment}
                    onClose={() => setContract(null)}
                />
            )}
        </>
    );
}
