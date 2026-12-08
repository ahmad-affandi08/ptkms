import { Head, Link, useForm } from '@inertiajs/react';
import {
    ActionIcon,
    Alert,
    Button,
    Group,
    NumberInput,
    ScrollArea,
    Select,
    Table,
    Text,
} from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    Icon,
    Money,
    PageHeader,
    Section,
    TextField,
} from '@/admin/components';

type Row = {
    account_id: string;
    label: string;
    type: string;
    months: number[];
};

type Option = { value: string; label: string; type: string };

const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
];

const sum = (months: number[]) =>
    Math.round(months.reduce((a, b) => a + (Number(b) || 0), 0) * 100) / 100;

/** Bagi total tahunan rata ke 12 bulan; sisa pembulatan masuk bulan terakhir supaya jumlahnya tepat. */
const spread = (total: number): number[] => {
    const each = Math.floor((total / 12) * 100) / 100;
    const months = Array<number>(12).fill(each);
    months[11] = Math.round((total - each * 11) * 100) / 100;

    return months;
};

export default function BudgetShow({
    budget,
    rows: initial,
    accounts,
    types,
    can_manage,
    urls,
}: {
    budget: { id: number; year: number; name: string; notes: string };
    rows: Row[];
    accounts: Option[];
    types: Record<string, string>;
    can_manage: boolean;
    urls: {
        index: string;
        update: string;
        destroy: string;
        report: string;
    };
}) {
    const form = useForm({
        name: budget.name,
        notes: budget.notes,
        rows: initial.map((r) => ({
            account_id: r.account_id,
            months: r.months,
        })),
    });
    const [meta, setMeta] = useState<Record<string, Option>>(
        Object.fromEntries(
            [
                ...initial.map((r) => ({
                    value: r.account_id,
                    label: r.label,
                    type: r.type,
                })),
                ...accounts,
            ].map((o) => [o.value, o]),
        ),
    );
    const used = new Set(form.data.rows.map((r) => r.account_id));
    const free = accounts.filter((a) => !used.has(a.value));
    const setMonth = (index: number, month: number, value: number) =>
        form.setData(
            'rows',
            form.data.rows.map((r, i) =>
                i === index
                    ? {
                          ...r,
                          months: r.months.map((m, j) =>
                              j === month ? value : m,
                          ),
                      }
                    : r,
            ),
        );
    const total = (kinds: string[]) =>
        sum(
            form.data.rows
                .filter((r) => kinds.includes(meta[r.account_id]?.type ?? ''))
                .map((r) => sum(r.months)),
        );

    return (
        <>
            <Head title={budget.name} />
            <PageHeader
                title={budget.name}
                description={`Anggaran tahun ${budget.year}`}
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Anggaran', url: urls.index },
                ]}
                actions={
                    <>
                        <ActionButton
                            label="Realisasi"
                            url={urls.report}
                            method="get"
                            icon="chart-bar"
                        />
                        {can_manage && (
                            <ActionButton
                                label="Hapus"
                                url={urls.destroy}
                                method="delete"
                                icon="trash"
                                confirm="Hapus anggaran ini beserta semua angkanya?"
                            />
                        )}
                    </>
                }
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(urls.update, { preserveScroll: true });
                }}
            >
                {can_manage && (
                    <Section title="Nama">
                        <TextField
                            form={form}
                            name="name"
                            label="Nama anggaran"
                            required
                            maxLength={120}
                        />
                    </Section>
                )}
                <Section
                    title="Anggaran per akun"
                    description="Isi angka per bulan, atau isi total tahunan lalu bagi rata. Hanya akun pendapatan, harga pokok, dan beban."
                    flush
                >
                    <ScrollArea>
                        <Table
                            verticalSpacing="xs"
                            horizontalSpacing="sm"
                            striped
                            miw={1500}
                        >
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th miw={240}>Akun</Table.Th>
                                    {MONTHS.map((m) => (
                                        <Table.Th key={m} ta="right" miw={96}>
                                            {m}
                                        </Table.Th>
                                    ))}
                                    <Table.Th ta="right" miw={130}>
                                        Total tahun
                                    </Table.Th>
                                    {can_manage && <Table.Th w={40} />}
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {form.data.rows.length === 0 && (
                                    <Table.Tr>
                                        <Table.Td colSpan={15}>
                                            <Text size="sm" c="dimmed">
                                                Belum ada akun. Tambahkan akun
                                                di bawah.
                                            </Text>
                                        </Table.Td>
                                    </Table.Tr>
                                )}
                                {form.data.rows.map((r, index) => (
                                    <Table.Tr key={r.account_id}>
                                        <Table.Td>
                                            {meta[r.account_id]?.label}
                                            <Text size="xs" c="dimmed">
                                                {types[
                                                    meta[r.account_id]?.type ??
                                                        ''
                                                ] ?? ''}
                                            </Text>
                                        </Table.Td>
                                        {r.months.map((value, month) => (
                                            <Table.Td key={month}>
                                                <NumberInput
                                                    aria-label={`${meta[r.account_id]?.label} ${MONTHS[month]}`}
                                                    size="xs"
                                                    min={0}
                                                    hideControls
                                                    thousandSeparator="."
                                                    decimalSeparator=","
                                                    decimalScale={2}
                                                    readOnly={!can_manage}
                                                    value={value}
                                                    onChange={(v) =>
                                                        setMonth(
                                                            index,
                                                            month,
                                                            Number(v) || 0,
                                                        )
                                                    }
                                                />
                                            </Table.Td>
                                        ))}
                                        <Table.Td ta="right" className="tnum">
                                            {can_manage ? (
                                                <NumberInput
                                                    aria-label={`Total tahun ${meta[r.account_id]?.label}`}
                                                    size="xs"
                                                    min={0}
                                                    hideControls
                                                    thousandSeparator="."
                                                    decimalSeparator=","
                                                    decimalScale={2}
                                                    value={sum(r.months)}
                                                    onChange={(v) =>
                                                        form.setData(
                                                            'rows',
                                                            form.data.rows.map(
                                                                (x, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...x,
                                                                              months: spread(
                                                                                  Number(
                                                                                      v,
                                                                                  ) ||
                                                                                      0,
                                                                              ),
                                                                          }
                                                                        : x,
                                                            ),
                                                        )
                                                    }
                                                />
                                            ) : (
                                                <Money value={sum(r.months)} />
                                            )}
                                        </Table.Td>
                                        {can_manage && (
                                            <Table.Td>
                                                <ActionIcon
                                                    variant="subtle"
                                                    color="red"
                                                    aria-label={`Hapus ${meta[r.account_id]?.label}`}
                                                    onClick={() =>
                                                        form.setData(
                                                            'rows',
                                                            form.data.rows.filter(
                                                                (_, i) =>
                                                                    i !== index,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Icon name="trash" />
                                                </ActionIcon>
                                            </Table.Td>
                                        )}
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </ScrollArea>
                    <div className="p-3">
                        <Text size="sm">
                            Pendapatan <Money value={total(['revenue'])} /> ·
                            Biaya <Money value={total(['cogs', 'expense'])} /> ·
                            Laba direncanakan{' '}
                            <Money
                                value={
                                    total(['revenue']) -
                                    total(['cogs', 'expense'])
                                }
                            />
                        </Text>
                    </div>
                </Section>
                {Object.keys(form.errors).length > 0 && (
                    <Alert color="red" mb="md">
                        {Object.values(form.errors).join(' ')}
                    </Alert>
                )}
                {can_manage && (
                    <Section title="Tambah akun">
                        <Select
                            aria-label="Tambah akun ke anggaran"
                            placeholder="Pilih akun…"
                            searchable
                            data={free.map((a) => ({
                                value: a.value,
                                label: a.label,
                            }))}
                            value={null}
                            onChange={(v) => {
                                const option = free.find((a) => a.value === v);
                                if (!option) {
                                    return;
                                }
                                setMeta({ ...meta, [option.value]: option });
                                form.setData('rows', [
                                    ...form.data.rows,
                                    {
                                        account_id: option.value,
                                        months: Array<number>(12).fill(0),
                                    },
                                ]);
                            }}
                        />
                    </Section>
                )}
                <Group justify="flex-end" mb="lg">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Kembali
                    </Button>
                    {can_manage && (
                        <Button type="submit" loading={form.processing}>
                            Simpan anggaran
                        </Button>
                    )}
                </Group>
            </form>
        </>
    );
}
