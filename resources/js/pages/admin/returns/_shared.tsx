import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    Group,
    NumberInput,
    Table,
    Text,
} from '@mantine/core';
import {
    DataTable,
    DateField,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';

type Copy = Record<string, string>;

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
};

type Pick = { qty: number | ''; restock: boolean };

const estimate = (l: CreateLine, qty: number) =>
    qty * l.unit_price * (1 - l.discount_pct / 100) * (1 + l.tax_rate / 100);

/** Form retur (penjualan atau pembelian): pilih jumlah per baris dokumen asal, tanggal, alasan, dan gudang bila barang keluar atau kembali. */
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
                { qty: '', restock: l.restock_required } as Pick,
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
                            Object.entries(d.lines).filter(
                                ([, v]) => Number(v.qty) > 0,
                            ),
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
                            {lines.map((l) => (
                                <Table.Tr key={l.id}>
                                    <Table.Td>
                                        {l.description}
                                        {l.note && (
                                            <Text size="xs" c="dimmed">
                                                {l.note}
                                            </Text>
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
                                            max={l.returnable}
                                            decimalScale={2}
                                            disabled={l.returnable <= 0}
                                            value={form.data.lines[l.id].qty}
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
                                            checked={
                                                form.data.lines[l.id].restock
                                            }
                                            onChange={(e) =>
                                                setLine(l.id, {
                                                    restock:
                                                        e.currentTarget.checked,
                                                })
                                            }
                                        />
                                    </Table.Td>
                                </Table.Tr>
                            ))}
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
                            <Money value={total} />
                        </strong>
                        . {copy.balance} saat ini{' '}
                        <Money value={document.outstanding} />; retur yang
                        melebihi sisa dicatat sebagai saldo kredit. Retur tidak
                        bisa dibatalkan setelah dicatat.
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
};

export function ReturnShow({
    return: r,
    lines,
    copy,
    urls,
}: {
    return: {
        number: string;
        date: string;
        reason: string;
        party: string;
        document: string;
        document_url: string;
        subtotal: number;
        discount_total: number;
        tax_total: number;
        total: number;
        applied: number;
        balance: number;
        journal_url: string | null;
    };
    lines: ShowLine[];
    copy: Copy;
    urls: { index: string };
}) {
    return (
        <>
            <Head title={r.number} />
            <PageHeader
                title={r.number}
                description={copy.title}
                breadcrumbs={[
                    { label: copy.title, url: urls.index },
                    { label: r.number },
                ]}
            />
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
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
                            value: <Money value={r.subtotal} />,
                        },
                        { label: 'PPN', value: <Money value={r.tax_total} /> },
                        {
                            label: 'Total retur',
                            value: <Money value={r.total} />,
                        },
                        {
                            label: copy.applied,
                            value: <Money value={r.applied} />,
                        },
                        {
                            label: copy.balance,
                            value: <Money value={r.balance} />,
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
                                <Table.Td>{l.description}</Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    {l.qty} {l.unit}
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={l.unit_price} />
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={l.line_total} />
                                </Table.Td>
                                <Table.Td>
                                    {l.restock ? 'Ya' : 'Tidak'}
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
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
    applied: number;
    balance: number;
    url: string;
};

export function ReturnIndex({
    table,
    title,
    partyLabel,
    balanceLabel,
}: {
    table: Paginated<IndexRow>;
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
            render: (r) => <Money value={r.total} />,
        },
        {
            key: 'balance',
            label: balanceLabel,
            align: 'right',
            hideOnMobile: true,
            render: (r) => <Money value={r.balance} />,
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
                emptyText="Belum ada retur."
                searchPlaceholder="Cari nomor, pihak, atau dokumen asal…"
            />
        </>
    );
}
