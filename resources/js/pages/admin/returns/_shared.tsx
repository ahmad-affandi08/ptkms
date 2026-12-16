import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    Group,
    MultiSelect,
    NumberInput,
    Select,
    Table,
    Text,
} from '@mantine/core';
import {
    ActionButton,
    DataTable,
    DateField,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    SelectField,
    StatusBadge,
    TextField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import { formatCurrency } from '@/admin/lib/format';
import type { Paginated, SelectOption, StatusMap } from '@/admin/lib/types';

type Copy = Record<string, string>;

const STATUS: StatusMap = {
    posted: { label: 'Berlaku', color: 'green' },
    void: { label: 'Dibatalkan', color: 'gray' },
};

type CreateLine = {
    id: number;
    description: string;
    unit: string;
    qty: number;
    returnable: number;
    unit_price: number;
    discount_pct: number;
    tax_rate: number;
    restockable: boolean;
    restock_required: boolean;
    note: string | null;
    tracking: 'none' | 'serial' | 'batch';
    serial_options: {
        value: string;
        label: string;
        warehouse_id?: number | null;
    }[];
    batch_options: {
        value: string;
        label: string;
        max: number;
        warehouse_id?: number;
    }[];
};

type Pick = {
    qty: number | '';
    restock: boolean;
    serials: string[];
    batch_id: string;
};

const estimate = (l: CreateLine, qty: number) =>
    qty * l.unit_price * (1 - l.discount_pct / 100) * (1 + l.tax_rate / 100);

/** Form retur (penjualan atau pembelian): pilih jumlah per baris dokumen asal, tanggal, alasan, dan gudang bila barang keluar atau kembali. Barang bernomor seri atau berbatch memilih nomor seri atau batch-nya. */
export function ReturnCreate({
    document,
    lines,
    warehouses,
    copy,
    urls,
}: {
    document: {
        id: number;
        number: string;
        party: string;
        date: string;
        outstanding: number;
        currency: string;
    };
    lines: CreateLine[];
    warehouses: Record<string, string>;
    copy: Copy;
    urls: { index: string; store: string };
}) {
    const form = useForm({
        invoice_id: document.id,
        return_date: new Date().toISOString().slice(0, 10),
        reason: '',
        warehouse_id: '',
        lines: Object.fromEntries(
            lines.map((l) => [
                l.id,
                {
                    qty: '',
                    restock: l.restock_required,
                    serials: [],
                    batch_id: '',
                } as Pick,
            ]),
        ) as Record<number, Pick>,
    });
    const setLine = (id: number, patch: Partial<Pick>) =>
        form.setData('lines', {
            ...form.data.lines,
            [id]: { ...form.data.lines[id], ...patch },
        });
    const total = lines.reduce(
        (sum, l) => sum + estimate(l, Number(form.data.lines[l.id].qty) || 0),
        0,
    );
    const needsWarehouse = lines.some(
        (l) =>
            Number(form.data.lines[l.id].qty) > 0 &&
            form.data.lines[l.id].restock,
    );
    const wh = form.data.warehouse_id;
    const fits = (o: { warehouse_id?: number | null }) =>
        o.warehouse_id == null || wh === '' || String(o.warehouse_id) === wh;

    return (
        <>
            <Head title={copy.title} />
            <PageHeader
                title={`${copy.title} atas ${document.number}`}
                description={`${copy.party}: ${document.party}`}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({
                        ...d,
                        lines: Object.fromEntries(
                            Object.entries(d.lines)
                                .filter(([, v]) => Number(v.qty) > 0)
                                .map(([id, v]) => [
                                    id,
                                    {
                                        qty: v.qty,
                                        restock: v.restock,
                                        serials: v.restock ? v.serials : [],
                                        batch_id:
                                            v.restock && v.batch_id
                                                ? Number(v.batch_id)
                                                : null,
                                    },
                                ]),
                        ),
                    }));
                    form.post(urls.store);
                }}
            >
                <Section title="Barang yang diretur" flush>
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Barang</Table.Th>
                                <Table.Th ta="right">Di dokumen</Table.Th>
                                <Table.Th ta="right">Bisa diretur</Table.Th>
                                <Table.Th w={130}>Jumlah retur</Table.Th>
                                <Table.Th>{copy.restock}</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {lines.map((l) => {
                                const pick = form.data.lines[l.id];
                                const serialMode =
                                    l.tracking === 'serial' && pick.restock;
                                const batchMode =
                                    l.tracking === 'batch' && pick.restock;
                                const batch = l.batch_options.find(
                                    (o) => o.value === pick.batch_id,
                                );

                                return (
                                    <Table.Tr key={l.id}>
                                        <Table.Td>
                                            {l.description}
                                            {l.note && (
                                                <Text size="xs" c="dimmed">
                                                    {l.note}
                                                </Text>
                                            )}
                                            {serialMode && (
                                                <MultiSelect
                                                    mt="xs"
                                                    size="xs"
                                                    searchable
                                                    clearable
                                                    aria-label={`Nomor seri ${l.description}`}
                                                    placeholder="Pilih nomor seri"
                                                    data={l.serial_options.filter(
                                                        fits,
                                                    )}
                                                    value={pick.serials}
                                                    onChange={(v) =>
                                                        setLine(l.id, {
                                                            serials: v,
                                                            qty: v.length,
                                                        })
                                                    }
                                                />
                                            )}
                                            {batchMode && (
                                                <Select
                                                    mt="xs"
                                                    size="xs"
                                                    searchable
                                                    aria-label={`Batch ${l.description}`}
                                                    placeholder="Pilih batch"
                                                    data={l.batch_options.filter(
                                                        fits,
                                                    )}
                                                    value={
                                                        pick.batch_id || null
                                                    }
                                                    onChange={(v) =>
                                                        setLine(l.id, {
                                                            batch_id: v ?? '',
                                                        })
                                                    }
                                                />
                                            )}
                                        </Table.Td>
                                        <Table.Td ta="right" className="tnum">
                                            {l.qty} {l.unit}
                                        </Table.Td>
                                        <Table.Td ta="right" className="tnum">
                                            {l.returnable}
                                        </Table.Td>
                                        <Table.Td>
                                            <NumberInput
                                                aria-label={`Jumlah retur ${l.description}`}
                                                min={0}
                                                max={
                                                    batchMode && batch
                                                        ? Math.min(
                                                              l.returnable,
                                                              batch.max,
                                                          )
                                                        : l.returnable
                                                }
                                                decimalScale={2}
                                                disabled={
                                                    l.returnable <= 0 ||
                                                    serialMode
                                                }
                                                value={pick.qty}
                                                onChange={(v) =>
                                                    setLine(l.id, {
                                                        qty:
                                                            v === ''
                                                                ? ''
                                                                : Number(v),
                                                    })
                                                }
                                            />
                                        </Table.Td>
                                        <Table.Td>
                                            <Checkbox
                                                aria-label={`${copy.restock}: ${l.description}`}
                                                disabled={
                                                    !l.restockable ||
                                                    l.restock_required
                                                }
                                                checked={pick.restock}
                                                onChange={(e) =>
                                                    setLine(l.id, {
                                                        restock:
                                                            e.currentTarget
                                                                .checked,
                                                        ...(e.currentTarget
                                                            .checked
                                                            ? {}
                                                            : {
                                                                  serials: [],
                                                                  batch_id: '',
                                                              }),
                                                    })
                                                }
                                            />
                                        </Table.Td>
                                    </Table.Tr>
                                );
                            })}
                        </Table.Tbody>
                    </Table>
                </Section>
                <Section title="Rincian retur">
                    <div className="grid gap-4 md:grid-cols-2">
                        <DateField
                            form={form}
                            name="return_date"
                            label="Tanggal retur"
                            required
                        />
                        <TextField
                            form={form}
                            name="reason"
                            label="Alasan"
                            required
                            maxLength={255}
                        />
                        {needsWarehouse && (
                            <SelectField
                                form={form}
                                name="warehouse_id"
                                label={copy.warehouse}
                                options={warehouses}
                                required
                            />
                        )}
                    </div>
                    <Alert color="blue" mt="md">
                        Perkiraan nilai retur (termasuk PPN):{' '}
                        <strong>
                            <Money value={total} currency={document.currency} />
                        </strong>
                        . {copy.balance} saat ini{' '}
                        <Money
                            value={document.outstanding}
                            currency={document.currency}
                        />
                        ; retur yang melebihi sisa dicatat sebagai saldo kredit
                        yang bisa dipakai atau dikembalikan. Retur bisa
                        dibatalkan selama saldo kreditnya belum dipakai.
                    </Alert>
                </Section>
                <Group justify="flex-end" mb="lg">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Catat retur
                    </Button>
                </Group>
            </form>
        </>
    );
}

type ShowLine = {
    id: number;
    description: string;
    qty: number;
    unit: string;
    unit_price: number;
    line_total: number;
    restock: boolean;
    detail: string | null;
};

export function ReturnShow({
    return: r,
    lines,
    uses,
    abilities,
    accounts,
    copy,
    urls,
}: {
    return: {
        number: string;
        status: string;
        void_reason: string | null;
        date: string;
        reason: string;
        party: string;
        document: string;
        document_url: string;
        currency: string;
        exchange_rate: number;
        subtotal: number;
        discount_total: number;
        tax_total: number;
        total: number;
        applied: number;
        balance: number;
        balance_left: number;
        journal_url: string | null;
    };
    lines: ShowLine[];
    uses: { id: number; date: string; amount: number; label: string }[];
    abilities: { void: boolean; refund: boolean };
    accounts: SelectOption[];
    copy: Copy;
    urls: { index: string; pdf: string; void: string; refund: string };
}) {
    return (
        <>
            <Head title={r.number} />
            <PageHeader
                title={r.number}
                description={copy.title}
                breadcrumbs={[
                    { label: copy.group },
                    { label: copy.title, url: urls.index },
                    { label: r.number },
                ]}
                actions={
                    <>
                        <ActionButton
                            label="PDF"
                            url={urls.pdf}
                            method="get"
                            newTab
                            icon="printer"
                        />
                        {abilities.refund && (
                            <ActionButton
                                label={copy.refund}
                                url={urls.refund}
                                icon="cash"
                                modalTitle={copy.refund}
                                fields={[
                                    {
                                        name: 'amount',
                                        label: `Jumlah (${r.currency})`,
                                        type: 'number',
                                        required: true,
                                        defaultValue: r.balance_left,
                                        description: `Maksimal ${formatCurrency(r.balance_left, r.currency)}.`,
                                    },
                                    {
                                        name: 'account_id',
                                        label: copy.refund_account,
                                        type: 'select',
                                        options: accounts,
                                        required: true,
                                    },
                                    {
                                        name: 'used_on',
                                        label: 'Tanggal',
                                        type: 'date',
                                        required: true,
                                        defaultValue: new Date()
                                            .toISOString()
                                            .slice(0, 10),
                                    },
                                    ...(r.currency === 'IDR'
                                        ? []
                                        : [
                                              {
                                                  name: 'exchange_rate',
                                                  label: `Kurs (Rp per 1 ${r.currency})`,
                                                  type: 'number' as const,
                                                  description: `Kosongkan untuk kurs tanggal pengembalian (kurs retur Rp ${r.exchange_rate.toLocaleString('id-ID')}).`,
                                              },
                                          ]),
                                ]}
                            />
                        )}
                        {abilities.void && (
                            <ActionButton
                                label="Batalkan retur"
                                url={urls.void}
                                icon="x"
                                color="red"
                                modalTitle="Batalkan retur"
                                fields={[
                                    {
                                        name: 'reason',
                                        label: 'Alasan pembatalan',
                                        type: 'text',
                                        required: true,
                                    },
                                ]}
                            />
                        )}
                    </>
                }
            />
            {r.status === 'void' && (
                <Alert color="gray" mb="md">
                    Retur ini dibatalkan: {r.void_reason}
                </Alert>
            )}
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge value={r.status} map={STATUS} />
                            ),
                        },
                        {
                            label: 'Tanggal',
                            value: <DateText value={r.date} />,
                        },
                        { label: copy.party, value: r.party },
                        {
                            label: copy.document,
                            value: (
                                <Link href={r.document_url}>{r.document}</Link>
                            ),
                        },
                        { label: 'Alasan', value: r.reason, wide: true },
                        {
                            label: 'Subtotal',
                            value: (
                                <Money
                                    value={r.subtotal}
                                    currency={r.currency}
                                />
                            ),
                        },
                        {
                            label: 'PPN',
                            value: (
                                <Money
                                    value={r.tax_total}
                                    currency={r.currency}
                                />
                            ),
                        },
                        {
                            label: 'Total retur',
                            value: (
                                <Money value={r.total} currency={r.currency} />
                            ),
                        },
                        {
                            label: copy.applied,
                            value: (
                                <Money
                                    value={r.applied}
                                    currency={r.currency}
                                />
                            ),
                        },
                        {
                            label: copy.balance,
                            value: (
                                <Money
                                    value={r.balance}
                                    currency={r.currency}
                                />
                            ),
                        },
                        {
                            label: copy.balance_left,
                            value: (
                                <Money
                                    value={r.balance_left}
                                    currency={r.currency}
                                />
                            ),
                        },
                        {
                            label: 'Jurnal',
                            value: r.journal_url && (
                                <Link href={r.journal_url}>Lihat jurnal</Link>
                            ),
                        },
                    ]}
                />
            </Section>
            <Section title="Barang" flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Barang</Table.Th>
                            <Table.Th ta="right">Jumlah</Table.Th>
                            <Table.Th ta="right">Harga</Table.Th>
                            <Table.Th ta="right">Total</Table.Th>
                            <Table.Th>{copy.restock}</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {lines.map((l) => (
                            <Table.Tr key={l.id}>
                                <Table.Td>
                                    {l.description}
                                    {l.detail && (
                                        <Text size="xs" c="dimmed">
                                            {l.detail}
                                        </Text>
                                    )}
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    {l.qty} {l.unit}
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money
                                        value={l.unit_price}
                                        currency={r.currency}
                                    />
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money
                                        value={l.line_total}
                                        currency={r.currency}
                                    />
                                </Table.Td>
                                <Table.Td>
                                    {l.restock ? 'Ya' : 'Tidak'}
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
            {uses.length > 0 && (
                <Section title={copy.uses} flush>
                    <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Tanggal</Table.Th>
                                <Table.Th>Keterangan</Table.Th>
                                <Table.Th ta="right">Jumlah</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {uses.map((u) => (
                                <Table.Tr key={u.id}>
                                    <Table.Td>
                                        <DateText value={u.date} />
                                    </Table.Td>
                                    <Table.Td>{u.label}</Table.Td>
                                    <Table.Td ta="right" className="tnum">
                                        <Money
                                            value={u.amount}
                                            currency={r.currency}
                                        />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Section>
            )}
        </>
    );
}

type IndexRow = {
    id: number;
    number: string;
    date: string;
    party: string;
    document: string;
    total: number;
    currency: string;
    status: string;
    balance: number;
    url: string;
};

export function ReturnIndex({
    table,
    filterOptions,
    title,
    partyLabel,
    balanceLabel,
}: {
    table: Paginated<IndexRow>;
    filterOptions: { status: Record<string, string> };
    title: string;
    partyLabel: string;
    balanceLabel: string;
}) {
    const columns: Column<IndexRow>[] = [
        {
            key: 'number',
            label: 'Nomor',
            sortable: true,
            render: (r) => <Link href={r.url}>{r.number}</Link>,
        },
        {
            key: 'return_date',
            label: 'Tanggal',
            sortable: true,
            render: (r) => <DateText value={r.date} />,
        },
        { key: 'party', label: partyLabel },
        { key: 'document', label: 'Dokumen asal', hideOnMobile: true },
        {
            key: 'total',
            label: 'Total',
            align: 'right',
            sortable: true,
            render: (r) => <Money value={r.total} currency={r.currency} />,
        },
        {
            key: 'balance',
            label: balanceLabel,
            align: 'right',
            hideOnMobile: true,
            render: (r) => <Money value={r.balance} currency={r.currency} />,
        },
        {
            key: 'status',
            label: 'Status',
            hideOnMobile: true,
            render: (r) => <StatusBadge value={r.status} map={STATUS} />,
        },
    ];

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                description="Retur dicatat dari halaman faktur atau tagihan asalnya."
            />
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'status',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.status,
                    },
                ]}
                emptyText="Belum ada retur."
                searchPlaceholder="Cari nomor, pihak, atau dokumen asal…"
            />
        </>
    );
}
