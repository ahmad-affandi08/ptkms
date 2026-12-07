import { Head } from '@inertiajs/react';
import { Alert, Badge, Group, List, Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { TRIP_STATUS } from '../_parts/status';

type Day = {
    date: string;
    city: string;
    customer: string | null;
    device: string | null;
    purpose: string | null;
    other_label: string | null;
    total: number;
} & Record<string, string | number | null>;

type Trip = {
    id: number;
    number: string | null;
    status: string;
    employee: string;
    job_title: string | null;
    department: string | null;
    origin_city: string;
    requested_on: string;
    depart_on: string;
    return_on: string;
    span_days: number;
    divisions: string[];
    types: string[];
    so_number: string | null;
    so_url: string | null;
    customer: string | null;
    transport: string[];
    ticket_destination: string | null;
    go_date: string | null;
    go_time: string | null;
    back_date: string | null;
    back_time: string | null;
    baggage_kg: number | null;
    hotel_nights: number;
    hotel_rate: number;
    hotel_by_office: boolean;
    hotel_note: string | null;
    meal_days: number;
    meal_rate: number;
    days_total: number;
    hotel_total: number;
    meal_total: number;
    total_advance: number;
    cost_totals: Record<string, number>;
    pay_method: string;
    bank_name: string | null;
    account_name: string | null;
    account_no: string | null;
    notes: string | null;
    days: Day[];
    approvers: {
        name: string | null;
        at: string | null;
        note: string | null;
        state: 'done' | 'waiting' | 'stopped' | 'idle';
    }[];
    rejected: {
        by: string | null;
        at: string | null;
        note: string | null;
    } | null;
    submitted_at: string | null;
    voucher: { no: string; status: string; url: string | null } | null;
    settlement: {
        status: string | null;
        label: string;
        actual_total: number;
        actual_days_total: number;
        actual_hotel: number;
        actual_meal: number;
        balance: number;
        note: string | null;
        review_note: string | null;
        submitted_at: string | null;
        reviewed_at: string | null;
        reviewer: string | null;
        receipts: { id: number; name: string; size: number; url: string }[];
        voucher: { no: string; status: string; url: string | null } | null;
    } | null;
};

type Urls = {
    index: string;
    edit: string;
    pdf: string;
    submit: string;
    approve: string;
    reject: string;
    cancel: string;
    voucher: string;
    settlement: string;
    settlement_approve: string;
    settlement_reject: string;
    settlement_voucher: string;
};

const COSTS: Record<string, string> = {
    cost_transit: 'Bus / travel / kereta',
    cost_local: 'Ojek / taksi',
    cost_rental: 'Sewa kendaraan',
    cost_fuel: 'BBM',
    cost_toll: 'Parkir / tol',
    cost_other: 'Lain-lain',
};

const STEP_LABEL = {
    done: 'Disetujui',
    waiting: 'Menunggu',
    stopped: 'Dihentikan',
    idle: 'Belum giliran',
} as const;
const STEP_COLOR = {
    done: 'green',
    waiting: 'orange',
    stopped: 'gray',
    idle: 'gray',
} as const;

export default function BusinessTripShow({
    trip: t,
    can,
    urls,
}: {
    trip: Trip;
    status_labels: Record<string, string>;
    can: {
        edit: boolean;
        decide: boolean;
        cancel: boolean;
        voucher: boolean;
        submit: boolean;
        settle: boolean;
        review_settlement: boolean;
        settlement_voucher: boolean;
    };
    urls: Urls;
}) {
    return (
        <>
            <Head title={`Perjalanan Dinas ${t.employee}`} />
            <PageHeader
                title={`Perjalanan dinas · ${t.employee}`}
                description={t.number ?? 'Draf belum diajukan'}
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Perjalanan Dinas', url: urls.index },
                    { label: t.number ?? 'Draf' },
                ]}
                actions={
                    <Group gap="xs">
                        <ActionButton
                            label="Cetak PDF"
                            url={urls.pdf}
                            method="get"
                            newTab
                            icon="printer"
                        />
                        {can.edit && (
                            <ActionButton
                                label="Ubah"
                                url={urls.edit}
                                method="get"
                                icon="edit"
                            />
                        )}
                        {can.submit && (
                            <ActionButton
                                label="Ajukan ke atasan"
                                url={urls.submit}
                                icon="send"
                                variant="filled"
                                confirm={{
                                    message:
                                        'Kirim pengajuan ini ke atasan? Setelah dikirim tidak bisa diubah kecuali ditolak.',
                                    confirmLabel: 'Ajukan',
                                }}
                            />
                        )}
                        {can.decide && (
                            <>
                                <ActionButton
                                    label="Setujui"
                                    url={urls.approve}
                                    icon="check"
                                    color="green"
                                    variant="filled"
                                    fields={[
                                        {
                                            name: 'note',
                                            label: 'Catatan (opsional)',
                                            type: 'textarea',
                                        },
                                    ]}
                                />
                                <ActionButton
                                    label="Tolak"
                                    url={urls.reject}
                                    icon="x"
                                    color="red"
                                    fields={[
                                        {
                                            name: 'note',
                                            label: 'Alasan penolakan',
                                            type: 'textarea',
                                            required: true,
                                        },
                                    ]}
                                />
                            </>
                        )}
                        {can.voucher && (
                            <ActionButton
                                label="Buat voucher uang muka"
                                url={urls.voucher}
                                icon="cash"
                                variant="filled"
                                confirm={{
                                    title: 'Buat voucher uang muka',
                                    message: `Dibuat voucher pembayaran draf sebesar ${t.total_advance.toLocaleString('id-ID')} ke akun Beban Perjalanan dan Transportasi. Voucher lalu diajukan, diperiksa, dan ditandatangani seperti biasa.`,
                                    confirmLabel: 'Buat voucher',
                                }}
                            />
                        )}
                        {can.settle && (
                            <ActionButton
                                label="Isi pertanggungjawaban"
                                url={urls.settlement}
                                method="get"
                                icon="receipt"
                                variant="filled"
                            />
                        )}
                        {can.review_settlement && (
                            <>
                                <ActionButton
                                    label="Setujui pertanggungjawaban"
                                    url={urls.settlement_approve}
                                    icon="check"
                                    color="green"
                                    variant="filled"
                                    fields={[
                                        {
                                            name: 'note',
                                            label: 'Catatan (opsional)',
                                            type: 'textarea',
                                        },
                                    ]}
                                />
                                <ActionButton
                                    label="Kembalikan"
                                    url={urls.settlement_reject}
                                    icon="arrow-back-up"
                                    color="orange"
                                    fields={[
                                        {
                                            name: 'note',
                                            label: 'Alasan pengembalian',
                                            type: 'textarea',
                                            required: true,
                                        },
                                    ]}
                                />
                            </>
                        )}
                        {can.settlement_voucher && (
                            <ActionButton
                                label="Buat voucher kekurangan"
                                url={urls.settlement_voucher}
                                icon="cash"
                                variant="filled"
                                confirm={{
                                    title: 'Buat voucher kekurangan',
                                    message: `Dibuat voucher pembayaran draf sebesar ${Math.abs(t.settlement?.balance ?? 0).toLocaleString('id-ID')} untuk kekurangan uang muka. Voucher lalu diajukan, diperiksa, dan ditandatangani seperti biasa.`,
                                    confirmLabel: 'Buat voucher',
                                }}
                            />
                        )}
                        {can.cancel && (
                            <ActionButton
                                label="Batalkan"
                                url={urls.cancel}
                                icon="arrow-back-up"
                                color="gray"
                                confirm={{
                                    message:
                                        'Batalkan pengajuan perjalanan dinas ini?',
                                    confirmLabel: 'Batalkan pengajuan',
                                }}
                            />
                        )}
                    </Group>
                }
            />

            {t.rejected && (
                <Alert color="red" mb="md" title="Ditolak">
                    {t.rejected.by ? `${t.rejected.by}: ` : ''}
                    {t.rejected.note}
                </Alert>
            )}

            <Section title="Pengajuan">
                <KeyValue
                    columns={3}
                    items={[
                        { label: 'Pemohon', value: t.employee },
                        {
                            label: 'Jabatan',
                            value: [t.job_title, t.department]
                                .filter(Boolean)
                                .join(' · '),
                        },
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={t.status}
                                    map={TRIP_STATUS}
                                />
                            ),
                        },
                        { label: 'Kota asal', value: t.origin_city },
                        {
                            label: 'Berangkat',
                            value: <DateText value={t.depart_on} long />,
                        },
                        {
                            label: 'Pulang',
                            value: (
                                <>
                                    <DateText value={t.return_on} long /> (
                                    {t.span_days} hari)
                                </>
                            ),
                        },
                        { label: 'Divisi', value: t.divisions.join(', ') },
                        {
                            label: 'Jenis perjalanan',
                            value: t.types.join(', '),
                        },
                        {
                            label: 'Nomor SO',
                            value: t.so_number ? (
                                t.so_url ? (
                                    <a href={t.so_url} className="underline">
                                        {t.so_number}
                                    </a>
                                ) : (
                                    t.so_number
                                )
                            ) : null,
                        },
                        { label: 'Customer (dari SO)', value: t.customer },
                        {
                            label: 'Diajukan',
                            value: t.submitted_at ? (
                                <DateText value={t.submitted_at} time />
                            ) : null,
                        },
                        {
                            label: 'Dibuat',
                            value: <DateText value={t.requested_on} />,
                        },
                    ]}
                />
            </Section>

            <Section title="Rincian per hari" flush>
                <Table.ScrollContainer minWidth={900}>
                    <Table fz="sm" horizontalSpacing="sm">
                        <Table.Thead bg="gray.0">
                            <Table.Tr>
                                <Table.Th>Tanggal</Table.Th>
                                <Table.Th>Kota</Table.Th>
                                <Table.Th>Customer / rumah sakit</Table.Th>
                                <Table.Th>Alat · tujuan</Table.Th>
                                {Object.values(COSTS).map((label) => (
                                    <Table.Th
                                        key={label}
                                        ta="right"
                                        className="whitespace-nowrap"
                                    >
                                        {label}
                                    </Table.Th>
                                ))}
                                <Table.Th ta="right">Jumlah</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {t.days.map((d) => (
                                <Table.Tr key={d.date}>
                                    <Table.Td>
                                        <DateText value={d.date} />
                                    </Table.Td>
                                    <Table.Td>{d.city}</Table.Td>
                                    <Table.Td>{d.customer}</Table.Td>
                                    <Table.Td>
                                        <div>{d.device}</div>
                                        <Text size="xs" c="dimmed">
                                            {d.purpose}
                                        </Text>
                                    </Table.Td>
                                    {Object.keys(COSTS).map((k) => (
                                        <Table.Td key={k} ta="right">
                                            {Number(d[k]) > 0 ? (
                                                <Money value={Number(d[k])} />
                                            ) : (
                                                <span className="text-stone-400">
                                                    -
                                                </span>
                                            )}
                                            {k === 'cost_other' &&
                                                d.other_label &&
                                                Number(d[k]) > 0 && (
                                                    <Text size="xs" c="dimmed">
                                                        {d.other_label}
                                                    </Text>
                                                )}
                                        </Table.Td>
                                    ))}
                                    <Table.Td ta="right" fw={600}>
                                        <Money value={d.total} />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                        <Table.Tfoot>
                            <Table.Tr fw={700}>
                                <Table.Td colSpan={4}>Sub total</Table.Td>
                                {Object.keys(COSTS).map((k) => (
                                    <Table.Td key={k} ta="right">
                                        <Money value={t.cost_totals[k] ?? 0} />
                                    </Table.Td>
                                ))}
                                <Table.Td ta="right">
                                    <Money value={t.days_total} />
                                </Table.Td>
                            </Table.Tr>
                        </Table.Tfoot>
                    </Table>
                </Table.ScrollContainer>
            </Section>

            <Section title="Transportasi, hotel, dan uang makan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Transportasi',
                            value: t.transport.join(', '),
                        },
                        {
                            label: 'Bandara / stasiun tujuan',
                            value: t.ticket_destination,
                        },
                        {
                            label: 'Bagasi',
                            value:
                                t.baggage_kg !== null
                                    ? `${t.baggage_kg} kg`
                                    : null,
                        },
                        {
                            label: 'Pergi',
                            value: t.go_date ? (
                                <>
                                    <DateText value={t.go_date} /> {t.go_time}
                                </>
                            ) : null,
                        },
                        {
                            label: 'Pulang',
                            value: t.back_date ? (
                                <>
                                    <DateText value={t.back_date} />{' '}
                                    {t.back_time}
                                </>
                            ) : null,
                        },
                        {
                            label: 'Hotel dipesankan kantor',
                            value: t.hotel_by_office ? 'Ya' : 'Tidak',
                        },
                        {
                            label: 'Hotel',
                            value: (
                                <>
                                    {t.hotel_nights} malam ×{' '}
                                    <Money value={t.hotel_rate} /> ={' '}
                                    <Money value={t.hotel_total} />
                                </>
                            ),
                        },
                        {
                            label: 'Uang makan',
                            value: (
                                <>
                                    {t.meal_days} hari ×{' '}
                                    <Money value={t.meal_rate} /> ={' '}
                                    <Money value={t.meal_total} />
                                </>
                            ),
                        },
                        { label: 'Catatan hotel', value: t.hotel_note },
                    ]}
                />
            </Section>

            <Section title="Uang muka">
                <Group justify="space-between" align="flex-end" wrap="wrap">
                    <div>
                        <Text size="xs" c="dimmed" tt="uppercase" fw={600}>
                            Total uang muka
                        </Text>
                        <Text fw={800} size="xl">
                            <Money value={t.total_advance} />
                        </Text>
                        <Text size="xs" c="dimmed">
                            Biaya harian{' '}
                            {Number(t.days_total).toLocaleString('id-ID')} +
                            hotel{' '}
                            {Number(t.hotel_total).toLocaleString('id-ID')} +
                            uang makan{' '}
                            {Number(t.meal_total).toLocaleString('id-ID')}
                        </Text>
                    </div>
                    <KeyValue
                        columns={2}
                        items={[
                            { label: 'Pembayaran', value: t.pay_method },
                            {
                                label: 'Rekening',
                                value:
                                    t.pay_method === 'Transfer bank'
                                        ? [
                                              t.bank_name,
                                              t.account_name,
                                              t.account_no,
                                          ]
                                              .filter(Boolean)
                                              .join(' · ')
                                        : null,
                            },
                        ]}
                    />
                </Group>
                {t.notes && (
                    <Text size="sm" mt="sm">
                        {t.notes}
                    </Text>
                )}
                {t.voucher && (
                    <Text size="sm" mt="sm">
                        Voucher pencairan:{' '}
                        {t.voucher.url ? (
                            <a href={t.voucher.url} className="underline">
                                {t.voucher.no}
                            </a>
                        ) : (
                            t.voucher.no
                        )}{' '}
                        <Badge
                            variant="filled"
                            color={
                                t.voucher.status === 'signed' ? 'green' : 'gray'
                            }
                        >
                            {t.voucher.status === 'signed'
                                ? 'Selesai'
                                : 'Dalam proses'}
                        </Badge>
                    </Text>
                )}
            </Section>

            {t.settlement && (
                <Section title="Pertanggungjawaban">
                    <Group
                        justify="space-between"
                        align="flex-start"
                        wrap="wrap"
                    >
                        <div>
                            <Badge
                                variant="filled"
                                color={
                                    t.settlement.status === 'approved'
                                        ? 'green'
                                        : t.settlement.status === 'submitted'
                                          ? 'orange'
                                          : 'gray'
                                }
                            >
                                {t.settlement.label}
                            </Badge>
                            {t.settlement.status && (
                                <Text size="sm" mt="xs">
                                    Biaya sebenarnya{' '}
                                    <Money value={t.settlement.actual_total} />{' '}
                                    (harian{' '}
                                    <Money
                                        value={t.settlement.actual_days_total}
                                    />
                                    , hotel{' '}
                                    <Money value={t.settlement.actual_hotel} />,
                                    uang makan{' '}
                                    <Money value={t.settlement.actual_meal} />)
                                </Text>
                            )}
                            {t.settlement.status && (
                                <Text
                                    fw={700}
                                    mt={4}
                                    c={
                                        t.settlement.balance < 0
                                            ? 'red'
                                            : undefined
                                    }
                                >
                                    {t.settlement.balance > 0
                                        ? 'Sisa uang muka, disetor kembali: '
                                        : t.settlement.balance < 0
                                          ? 'Kurang bayar, dibayar perusahaan: '
                                          : 'Pas dengan uang muka'}
                                    {t.settlement.balance !== 0 && (
                                        <Money
                                            value={Math.abs(
                                                t.settlement.balance,
                                            )}
                                        />
                                    )}
                                </Text>
                            )}
                        </div>
                        {t.settlement.reviewer && (
                            <Text size="sm" c="dimmed">
                                Diperiksa {t.settlement.reviewer}
                                {t.settlement.reviewed_at && (
                                    <>
                                        {' '}
                                        <DateText
                                            value={t.settlement.reviewed_at}
                                            time
                                        />
                                    </>
                                )}
                            </Text>
                        )}
                    </Group>
                    {t.settlement.note && (
                        <Text size="sm" mt="sm">
                            {t.settlement.note}
                        </Text>
                    )}
                    {t.settlement.review_note && (
                        <Alert color="orange" mt="sm">
                            Catatan Keuangan: {t.settlement.review_note}
                        </Alert>
                    )}
                    {t.settlement.receipts.length > 0 && (
                        <div className="mt-3">
                            <Text
                                size="xs"
                                c="dimmed"
                                tt="uppercase"
                                fw={600}
                                mb={4}
                            >
                                Bukti
                            </Text>
                            <List size="sm" listStyleType="none">
                                {t.settlement.receipts.map((r) => (
                                    <List.Item key={r.id}>
                                        <a
                                            href={r.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="underline"
                                        >
                                            {r.name}
                                        </a>
                                    </List.Item>
                                ))}
                            </List>
                        </div>
                    )}
                    {t.settlement.voucher && (
                        <Text size="sm" mt="sm">
                            Voucher kekurangan:{' '}
                            {t.settlement.voucher.url ? (
                                <a
                                    href={t.settlement.voucher.url}
                                    className="underline"
                                >
                                    {t.settlement.voucher.no}
                                </a>
                            ) : (
                                t.settlement.voucher.no
                            )}
                        </Text>
                    )}
                    {t.settlement.status === 'approved' &&
                        t.settlement.balance > 0 && (
                            <Text size="xs" c="dimmed" mt="sm">
                                Kelebihan uang muka disetor kembali ke kas;
                                Keuangan mencatatnya lewat Jurnal.
                            </Text>
                        )}
                </Section>
            )}

            <Section title="Persetujuan">
                {t.approvers.length === 0 || !t.approvers[0].name ? (
                    <Text size="sm" c="dimmed">
                        Atasan belum dipilih.
                    </Text>
                ) : (
                    <List spacing="xs" size="sm" listStyleType="none">
                        {t.approvers.map((a, i) => (
                            <List.Item key={i}>
                                <Group gap="xs">
                                    <Text fw={600}>
                                        {i + 1}. {a.name}
                                    </Text>
                                    <Badge
                                        variant="filled"
                                        color={STEP_COLOR[a.state]}
                                    >
                                        {STEP_LABEL[a.state]}
                                    </Badge>
                                    {a.at && <DateText value={a.at} time />}
                                </Group>
                                {a.note && (
                                    <Text size="xs" c="dimmed">
                                        {a.note}
                                    </Text>
                                )}
                            </List.Item>
                        ))}
                    </List>
                )}
            </Section>
        </>
    );
}
