import { Head, Link, router } from '@inertiajs/react';
import {
    Alert,
    Anchor,
    Badge,
    List,
    Paper,
    SimpleGrid,
    Stepper,
    Table,
    Text,
    Tooltip,
} from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import {
    ActionButton,
    DateText,
    EmptyState,
    Icon,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { formatDate } from '@/admin/lib/format';
import { RUN_STATUS } from './shared';

type Run = {
    id: number;
    title: string;
    period: string;
    status: string;
    pay_date: string | null;
    thr_reference: string | null;
    employee_count: number;
    total_gross: number;
    total_employer_bpjs: number;
    total_pph21: number;
    total_net: number;
    creator: string | null;
    approver: string | null;
    payer: string | null;
    calculated_at: string | null;
    approved_at: string | null;
    paid_at: string | null;
    has_slips: boolean;
    stale: string | null;
};

type Slip = {
    id: number;
    employee: string;
    employee_no: string | null;
    department: string | null;
    gross_cash: number;
    bpjs_employee: number;
    pph21: number;
    deductions_other: number;
    net_pay: number;
    blocker: string | null;
    warnings: string[];
    url: string;
};

type Adjustment = {
    id: number;
    employee: string;
    kind: 'earning' | 'deduction';
    type: string;
    label: string;
    amount: number;
    taxable: boolean | null;
    delete_url: string | null;
};

type Option = { value: string; label: string };

type Props = {
    run: Run;
    slips: Slip[];
    totals: {
        gross_cash: number;
        bpjs_employee: number;
        pph21: number;
        deductions_other: number;
        net_pay: number;
    };
    blocker_labels: Record<string, string>;
    adjustments: Adjustment[];
    adjustmentOptions: {
        employees: Option[];
        earning_types: Record<string, string>;
        deduction_types: Record<string, string>;
    };
    can: {
        calculate: boolean;
        thr: boolean;
        adjust: boolean;
        delete: boolean;
        approve: boolean;
        approve_note: string | null;
        pay: boolean;
        bank_csv: boolean;
        recap_csv: boolean;
    };
    defaults: { thr_reference: string; pay_date: string; pay_min: string };
    urls: {
        index: string;
        calculate: string;
        thr: string;
        approve: string;
        pay: string;
        destroy: string;
        adjustments: string;
        recap_csv: string;
        bank_csv: string;
    };
};

const STEP_INDEX: Record<string, number> = {
    draft: 0,
    calculated: 2,
    approved: 3,
    paid: 4,
};

const MAX_LISTED = 8;

export default function PayrollRunShow({
    run,
    slips,
    totals,
    blocker_labels,
    adjustments,
    adjustmentOptions,
    can,
    defaults,
    urls,
}: Props) {
    const narrow = useMediaQuery('(max-width: 48em)');
    const blocked = slips.filter((s) => s.blocker);
    const warned = slips.filter((s) => !s.blocker && s.warnings.length > 0);
    const recalculate = run.has_slips;

    return (
        <>
            <Head title={run.title} />
            <PageHeader
                title={run.title}
                description={`Periode ${run.period}`}
                breadcrumbs={[
                    { label: 'Penggajian' },
                    { label: 'Periode Gaji', url: urls.index },
                ]}
                actions={
                    <>
                        {can.calculate && (
                            <ActionButton
                                label={
                                    recalculate ? 'Hitung ulang' : 'Hitung gaji'
                                }
                                url={urls.calculate}
                                icon={recalculate ? 'refresh' : 'player-play'}
                                variant={
                                    run.status === 'calculated'
                                        ? 'default'
                                        : 'filled'
                                }
                            />
                        )}
                        {can.thr && (
                            <ActionButton
                                label="Isi THR"
                                url={urls.thr}
                                icon="gift"
                                modalTitle="Isi THR karyawan"
                                confirm={{
                                    message:
                                        'THR dihitung dari masa kerja sampai tanggal hari raya dan menggantikan THR yang sudah diisi di periode ini.',
                                    confirmLabel: 'Isi THR',
                                }}
                                fields={[
                                    {
                                        name: 'reference',
                                        label: 'Tanggal hari raya',
                                        type: 'date',
                                        required: true,
                                        defaultValue: defaults.thr_reference,
                                    },
                                ]}
                            />
                        )}
                        {can.approve && (
                            <ActionButton
                                label="Setujui"
                                url={urls.approve}
                                icon="check"
                                color="green"
                                variant="filled"
                                confirm={{
                                    title: 'Setujui periode gaji',
                                    message:
                                        'Jurnal penggajian dicatat, periode terkunci (tidak bisa dihitung ulang), dan slip terlihat oleh karyawan.',
                                    confirmLabel: 'Setujui',
                                }}
                            />
                        )}
                        {can.pay && (
                            <ActionButton
                                label="Tandai dibayar"
                                url={urls.pay}
                                icon="cash"
                                color="green"
                                variant="filled"
                                modalTitle="Tandai periode dibayar"
                                confirm={{
                                    message:
                                        'Jurnal pembayaran gaji bersih dicatat pada tanggal bayar. Pastikan transfer sudah dilakukan.',
                                    confirmLabel: 'Tandai dibayar',
                                }}
                                fields={[
                                    {
                                        name: 'pay_date',
                                        label: 'Tanggal bayar',
                                        type: 'date',
                                        required: true,
                                        defaultValue: defaults.pay_date,
                                        description: `Tidak boleh sebelum ${formatDate(defaults.pay_min)}.`,
                                    },
                                ]}
                            />
                        )}
                        {can.recap_csv && (
                            <ActionButton
                                label="Unduh rekap CSV"
                                url={urls.recap_csv}
                                method="get"
                                newTab
                                icon="download"
                            />
                        )}
                        {can.bank_csv && (
                            <ActionButton
                                label="Berkas transfer bank"
                                url={urls.bank_csv}
                                method="get"
                                newTab
                                icon="download"
                            />
                        )}
                        {can.delete && (
                            <ActionButton
                                label="Hapus"
                                url={urls.destroy}
                                method="delete"
                                icon="trash"
                                confirm={{
                                    title: 'Hapus periode gaji',
                                    message:
                                        'Periode beserta slip dan penyesuaiannya dihapus. Tindakan ini tidak bisa dibatalkan.',
                                    confirmLabel: 'Hapus',
                                }}
                            />
                        )}
                    </>
                }
            />

            <Section title="Alur periode">
                <Stepper
                    active={STEP_INDEX[run.status] ?? 0}
                    size="sm"
                    orientation={narrow ? 'vertical' : 'horizontal'}
                    allowNextStepsSelect={false}
                >
                    <Stepper.Step
                        label="Draf"
                        description={
                            run.creator ? `Dibuat ${run.creator}` : undefined
                        }
                    />
                    <Stepper.Step
                        label="Dihitung"
                        description={
                            run.calculated_at ? (
                                <DateText value={run.calculated_at} time />
                            ) : (
                                'Belum dihitung'
                            )
                        }
                    />
                    <Stepper.Step
                        label="Disetujui"
                        description={
                            run.approved_at
                                ? `${run.approver ?? ''} · ${formatDate(run.approved_at)}`
                                : 'Menunggu persetujuan'
                        }
                    />
                    <Stepper.Step
                        label="Dibayar"
                        description={
                            run.paid_at ? (
                                <DateText value={run.pay_date} />
                            ) : (
                                'Belum dibayar'
                            )
                        }
                    />
                </Stepper>
                {can.approve_note && (
                    <Alert
                        mt="md"
                        color="orange"
                        icon={<Icon name="alert-triangle" size={18} />}
                    >
                        {can.approve_note}
                    </Alert>
                )}
                {run.status === 'approved' || run.status === 'paid' ? (
                    <Text size="xs" c="dimmed" mt="md">
                        Periode yang sudah disetujui terkunci dan tidak bisa
                        dibatalkan. Salah catat dikoreksi lewat jurnal pembalik
                        di Akuntansi dan periode koreksi (penyesuaian di bulan
                        berikutnya).
                    </Text>
                ) : null}
            </Section>

            {run.stale && (
                <Alert
                    color="blue"
                    mb="md"
                    icon={<Icon name="refresh" size={18} />}
                    title="Slip belum terbarui"
                >
                    {run.stale}
                </Alert>
            )}
            {blocked.length > 0 && (
                <Alert
                    color="red"
                    mb="md"
                    icon={<Icon name="alert-triangle" size={18} />}
                    title={`${blocked.length} slip harus diperbaiki sebelum periode bisa disetujui`}
                >
                    <List size="sm" spacing={2}>
                        {blocked.slice(0, MAX_LISTED).map((s) => (
                            <List.Item key={s.id}>
                                <Anchor component={Link} href={s.url} size="sm">
                                    {s.employee}
                                </Anchor>
                                {': '}
                                {blocker_labels[s.blocker ?? ''] ?? s.blocker}
                            </List.Item>
                        ))}
                    </List>
                    {blocked.length > MAX_LISTED && (
                        <Text size="sm" mt={4}>
                            dan {blocked.length - MAX_LISTED} karyawan lain.
                        </Text>
                    )}
                </Alert>
            )}
            {warned.length > 0 && (
                <Alert
                    color="orange"
                    mb="md"
                    icon={<Icon name="alert-triangle" size={18} />}
                    title={`Perhatian pada ${warned.length} slip`}
                >
                    <List size="sm" spacing={2}>
                        {warned.slice(0, MAX_LISTED).map((s) => (
                            <List.Item key={s.id}>
                                <Anchor component={Link} href={s.url} size="sm">
                                    {s.employee}
                                </Anchor>
                                {': '}
                                {s.warnings.join(' ')}
                            </List.Item>
                        ))}
                    </List>
                    {warned.length > MAX_LISTED && (
                        <Text size="sm" mt={4}>
                            dan {warned.length - MAX_LISTED} karyawan lain.
                        </Text>
                    )}
                </Alert>
            )}

            <SimpleGrid cols={{ base: 2, sm: 3, md: 5 }} mb="md">
                <Stat label="Karyawan" value={String(run.employee_count)} />
                <Stat
                    label="Penghasilan tunai"
                    value={<Money value={run.total_gross} />}
                />
                <Stat
                    label="BPJS perusahaan"
                    value={<Money value={run.total_employer_bpjs} />}
                />
                <Stat
                    label="PPh 21"
                    value={<Money value={run.total_pph21} colorize />}
                />
                <Stat
                    label="Gaji bersih"
                    value={<Money value={run.total_net} />}
                    strong
                />
            </SimpleGrid>

            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={run.status}
                                    map={RUN_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Tanggal bayar',
                            value: <DateText value={run.pay_date} long />,
                        },
                        {
                            label: 'Acuan THR',
                            value: run.thr_reference ? (
                                <DateText value={run.thr_reference} long />
                            ) : null,
                        },
                        { label: 'Dibuat oleh', value: run.creator },
                        { label: 'Disetujui oleh', value: run.approver },
                        { label: 'Dibayar oleh', value: run.payer },
                    ]}
                />
            </Section>

            <Section
                title="Slip gaji"
                description="Klik baris untuk membuka slip karyawan."
                flush
            >
                {slips.length === 0 ? (
                    <EmptyState
                        size="sm"
                        title="Belum ada slip"
                        description="Tekan Hitung gaji untuk membuat slip semua karyawan yang gajinya sudah diisi."
                    />
                ) : (
                    <Table.ScrollContainer minWidth={620}>
                        <Table
                            verticalSpacing="xs"
                            horizontalSpacing="md"
                            highlightOnHover
                        >
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>Karyawan</Table.Th>
                                    <Table.Th visibleFrom="md">
                                        Departemen
                                    </Table.Th>
                                    <Table.Th ta="right">
                                        Penghasilan tunai
                                    </Table.Th>
                                    <Table.Th ta="right" visibleFrom="sm">
                                        BPJS pegawai
                                    </Table.Th>
                                    <Table.Th ta="right">PPh 21</Table.Th>
                                    <Table.Th ta="right" visibleFrom="sm">
                                        Potongan lain
                                    </Table.Th>
                                    <Table.Th ta="right">Gaji bersih</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {slips.map((s) => (
                                    <Table.Tr
                                        key={s.id}
                                        className="cursor-pointer"
                                        onClick={() => router.visit(s.url)}
                                    >
                                        <Table.Td>
                                            <Anchor
                                                component={Link}
                                                href={s.url}
                                                size="sm"
                                                fw={500}
                                                onClick={(e) =>
                                                    e.stopPropagation()
                                                }
                                            >
                                                {s.employee}
                                            </Anchor>
                                            {s.blocker ? (
                                                <Badge
                                                    ml="xs"
                                                    size="xs"
                                                    color="red"
                                                >
                                                    Perlu diperbaiki
                                                </Badge>
                                            ) : s.warnings.length > 0 ? (
                                                <Tooltip
                                                    label={s.warnings.join(' ')}
                                                    multiline
                                                    w={280}
                                                    events={{
                                                        hover: true,
                                                        focus: true,
                                                        touch: true,
                                                    }}
                                                >
                                                    <Badge
                                                        ml="xs"
                                                        size="xs"
                                                        color="orange"
                                                        tabIndex={0}
                                                    >
                                                        Peringatan
                                                    </Badge>
                                                </Tooltip>
                                            ) : null}
                                            {s.employee_no && (
                                                <Text size="xs" c="dimmed">
                                                    {s.employee_no}
                                                </Text>
                                            )}
                                        </Table.Td>
                                        <Table.Td visibleFrom="md">
                                            {s.department ?? '-'}
                                        </Table.Td>
                                        <Table.Td ta="right">
                                            <Money value={s.gross_cash} />
                                        </Table.Td>
                                        <Table.Td ta="right" visibleFrom="sm">
                                            <Money value={s.bpjs_employee} />
                                        </Table.Td>
                                        <Table.Td ta="right">
                                            <Money value={s.pph21} colorize />
                                        </Table.Td>
                                        <Table.Td ta="right" visibleFrom="sm">
                                            <Money value={s.deductions_other} />
                                        </Table.Td>
                                        <Table.Td ta="right" fw={600}>
                                            <Money value={s.net_pay} colorize />
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                            <Table.Tfoot>
                                <Table.Tr>
                                    <Table.Th>Total</Table.Th>
                                    <Table.Th visibleFrom="md" />
                                    <Table.Th ta="right">
                                        <Money value={totals.gross_cash} />
                                    </Table.Th>
                                    <Table.Th ta="right" visibleFrom="sm">
                                        <Money value={totals.bpjs_employee} />
                                    </Table.Th>
                                    <Table.Th ta="right">
                                        <Money value={totals.pph21} />
                                    </Table.Th>
                                    <Table.Th ta="right" visibleFrom="sm">
                                        <Money
                                            value={totals.deductions_other}
                                        />
                                    </Table.Th>
                                    <Table.Th ta="right">
                                        <Money value={totals.net_pay} />
                                    </Table.Th>
                                </Table.Tr>
                            </Table.Tfoot>
                        </Table>
                    </Table.ScrollContainer>
                )}
            </Section>

            <Section
                title="Penyesuaian"
                description="Bonus, THR, kasbon, dan potongan sekali untuk karyawan di periode ini."
                flush
                actions={
                    can.adjust && (
                        <>
                            <ActionButton
                                label="Tambah penghasilan"
                                url={urls.adjustments}
                                icon="plus"
                                size="xs"
                                data={{ kind: 'earning' }}
                                fields={[
                                    employeeField(adjustmentOptions.employees),
                                    {
                                        name: 'type',
                                        label: 'Tipe',
                                        type: 'select',
                                        options:
                                            adjustmentOptions.earning_types,
                                        required: true,
                                        defaultValue: 'bonus',
                                    },
                                    labelField,
                                    amountField,
                                    {
                                        name: 'taxable',
                                        label: 'Kena PPh 21',
                                        type: 'switch',
                                        defaultValue: true,
                                    },
                                ]}
                            />
                            <ActionButton
                                label="Tambah potongan"
                                url={urls.adjustments}
                                icon="plus"
                                size="xs"
                                data={{ kind: 'deduction' }}
                                fields={[
                                    employeeField(adjustmentOptions.employees),
                                    {
                                        name: 'type',
                                        label: 'Tipe',
                                        type: 'select',
                                        options:
                                            adjustmentOptions.deduction_types,
                                        required: true,
                                        defaultValue: 'kasbon',
                                    },
                                    labelField,
                                    amountField,
                                ]}
                            />
                        </>
                    )
                }
            >
                {adjustments.length === 0 ? (
                    <EmptyState
                        size="sm"
                        title="Belum ada penyesuaian"
                        description="Tambahkan bonus atau potongan per karyawan. Setelah itu hitung ulang periode."
                    />
                ) : (
                    <Table.ScrollContainer minWidth={560}>
                        <Table
                            verticalSpacing="xs"
                            horizontalSpacing="md"
                            striped
                        >
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>Karyawan</Table.Th>
                                    <Table.Th>Tipe</Table.Th>
                                    <Table.Th>Keterangan</Table.Th>
                                    <Table.Th ta="right">Jumlah</Table.Th>
                                    <Table.Th w={48} />
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {adjustments.map((a) => (
                                    <Table.Tr key={a.id}>
                                        <Table.Td>{a.employee}</Table.Td>
                                        <Table.Td>
                                            <Badge
                                                size="sm"
                                                color={
                                                    a.kind === 'earning'
                                                        ? 'green'
                                                        : 'red'
                                                }
                                            >
                                                {a.type}
                                            </Badge>
                                            {a.taxable === false && (
                                                <Text size="xs" c="dimmed">
                                                    tidak kena pajak
                                                </Text>
                                            )}
                                        </Table.Td>
                                        <Table.Td>{a.label}</Table.Td>
                                        <Table.Td ta="right">
                                            {a.kind === 'deduction' && '-'}
                                            <Money value={a.amount} />
                                        </Table.Td>
                                        <Table.Td>
                                            {a.delete_url && (
                                                <ActionButton
                                                    label="Hapus penyesuaian"
                                                    url={a.delete_url}
                                                    method="delete"
                                                    iconOnly
                                                    icon="trash"
                                                    confirm="Hapus penyesuaian ini?"
                                                />
                                            )}
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </Table.ScrollContainer>
                )}
            </Section>
        </>
    );
}

const labelField = {
    name: 'label',
    label: 'Keterangan',
    required: true,
    placeholder: 'mis. Bonus target Desember',
};

const amountField = {
    name: 'amount',
    label: 'Jumlah (Rp)',
    type: 'number' as const,
    required: true,
};

function employeeField(options: Option[]) {
    return {
        name: 'employee_id',
        label: 'Karyawan',
        type: 'select' as const,
        options,
        required: true,
    };
}

function Stat({
    label,
    value,
    strong,
}: {
    label: string;
    value: React.ReactNode;
    strong?: boolean;
}) {
    return (
        <Paper radius="md" p="md">
            <Text size="xs" c="dimmed" tt="uppercase" fw={600} lts="0.04em">
                {label}
            </Text>
            <Text
                mt={4}
                fw={strong ? 700 : 600}
                fz={strong ? 'xl' : 'lg'}
                ff="var(--mantine-font-family-headings)"
            >
                {value}
            </Text>
        </Paper>
    );
}
