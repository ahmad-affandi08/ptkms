import {
    ActionIcon,
    Button,
    Group,
    Input,
    Paper,
    Table,
    Text,
    Tooltip,
} from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import {
    IconArrowDown,
    IconArrowUp,
    IconPlus,
    IconTrash,
} from '@tabler/icons-react';
import type { ReactNode } from 'react';
import { getIn } from './field-utils';
import type { FormLike } from './field-utils';

export type LineContext<T> = {
    row: T;
    index: number;
    form: FormLike;
    /** Nama bertitik untuk field di baris ini: `path('qty')` → `lines.0.qty`. Berikan ke `name` komponen Field. */
    path: (key: string) => string;
    /** Ubah beberapa kolom baris ini sekaligus. */
    patch: (values: Partial<T>) => void;
};

export type LineColumn<T> = {
    key: string;
    label: string;
    /** Lebar kolom (px atau CSS), mis. 120 atau '30%'. */
    width?: number | string;
    align?: 'left' | 'right' | 'center';
    render: (ctx: LineContext<T>) => ReactNode;
};

/**
 * Repeater baris (penawaran, pesanan, tagihan, jurnal…). Data ada di `form.data[name]` (larik objek).
 * Tabel di layar lebar, kartu bertumpuk di ponsel. Total hidup: hitung dari `form.data[name]` saat render,
 * atau pakai `onChange`/`footer`.
 */
export function LinesField<T extends object>({
    form,
    name = 'lines',
    label,
    description,
    columns,
    newLine,
    min = 0,
    max,
    sortable = true,
    addLabel = 'Tambah baris',
    onChange,
    footer,
}: {
    form: FormLike;
    name?: string;
    label?: ReactNode;
    description?: ReactNode;
    columns: LineColumn<T>[];
    /** Pembuat baris baru (nilai awal kolom). */
    newLine: () => T;
    /** Jumlah baris minimum; tombol hapus mati di bawahnya. */
    min?: number;
    max?: number;
    sortable?: boolean;
    addLabel?: string;
    /** Dipanggil setiap larik berubah (tambah, hapus, urut, atau ubah lewat `patch`). */
    onChange?: (lines: T[]) => void;
    /** Isi di bawah tabel, mis. ringkasan total; menerima larik terkini. */
    footer?: (lines: T[]) => ReactNode;
}) {
    const mobile = useMediaQuery('(max-width: 48em)');
    const lines = (getIn(form.data, name) as T[] | undefined) ?? [];
    const error = form.errors[name];

    const commit = (next: T[]) => {
        form.setData(name, next);
        onChange?.(next);
    };

    const ctx = (row: T, index: number): LineContext<T> => ({
        row,
        index,
        form,
        path: (key) => `${name}.${index}.${key}`,
        patch: (values) =>
            commit(
                lines.map((l, i) => (i === index ? { ...l, ...values } : l)),
            ),
    });

    const move = (from: number, to: number) => {
        const next = [...lines];
        [next[from], next[to]] = [next[to], next[from]];
        commit(next);
    };

    const controls = (i: number) => (
        <Group gap={2} wrap="nowrap" justify="flex-end">
            {sortable && (
                <>
                    <ActionIcon
                        size="sm"
                        aria-label="Naikkan"
                        disabled={i === 0}
                        onClick={() => move(i, i - 1)}
                    >
                        <IconArrowUp size={14} />
                    </ActionIcon>
                    <ActionIcon
                        size="sm"
                        aria-label="Turunkan"
                        disabled={i === lines.length - 1}
                        onClick={() => move(i, i + 1)}
                    >
                        <IconArrowDown size={14} />
                    </ActionIcon>
                </>
            )}
            <Tooltip label="Hapus baris">
                <ActionIcon
                    size="sm"
                    color="red"
                    aria-label="Hapus baris"
                    disabled={lines.length <= min}
                    onClick={() => commit(lines.filter((_, k) => k !== i))}
                >
                    <IconTrash size={14} />
                </ActionIcon>
            </Tooltip>
        </Group>
    );

    return (
        <Input.Wrapper label={label} description={description} error={error}>
            <div className="mt-1">
                {lines.length === 0 ? (
                    <Paper p="md" ta="center" style={{ borderStyle: 'dashed' }}>
                        <Text size="sm" c="dimmed">
                            Belum ada baris.
                        </Text>
                    </Paper>
                ) : mobile ? (
                    <div className="grid gap-2">
                        {lines.map((row, i) => {
                            const c = ctx(row, i);

                            return (
                                <Paper key={i} p="sm" radius="md">
                                    <Group justify="space-between" mb={6}>
                                        <Text size="xs" fw={700} c="dimmed">
                                            #{i + 1}
                                        </Text>
                                        {controls(i)}
                                    </Group>
                                    <div className="grid gap-2">
                                        {columns.map((col) => (
                                            <div key={col.key}>
                                                <Text
                                                    size="xs"
                                                    c="dimmed"
                                                    mb={2}
                                                >
                                                    {col.label}
                                                </Text>
                                                {col.render(c)}
                                            </div>
                                        ))}
                                    </div>
                                </Paper>
                            );
                        })}
                    </div>
                ) : (
                    <Paper className="overflow-x-auto">
                        <Table
                            verticalSpacing={5}
                            horizontalSpacing={6}
                            highlightOnHover={false}
                        >
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th w={32}>#</Table.Th>
                                    {columns.map((col) => (
                                        <Table.Th
                                            key={col.key}
                                            w={col.width}
                                            ta={col.align}
                                        >
                                            {col.label}
                                        </Table.Th>
                                    ))}
                                    <Table.Th w={sortable ? 96 : 40} />
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {lines.map((row, i) => {
                                    const c = ctx(row, i);

                                    return (
                                        <Table.Tr
                                            key={i}
                                            style={{ verticalAlign: 'top' }}
                                        >
                                            <Table.Td c="dimmed" pt={12}>
                                                {i + 1}
                                            </Table.Td>
                                            {columns.map((col) => (
                                                <Table.Td
                                                    key={col.key}
                                                    ta={col.align}
                                                >
                                                    {col.render(c)}
                                                </Table.Td>
                                            ))}
                                            <Table.Td pt={8}>
                                                {controls(i)}
                                            </Table.Td>
                                        </Table.Tr>
                                    );
                                })}
                            </Table.Tbody>
                        </Table>
                    </Paper>
                )}
                <Group
                    justify="space-between"
                    align="flex-start"
                    mt="xs"
                    wrap="wrap"
                >
                    <Button
                        variant="light"
                        size="xs"
                        leftSection={<IconPlus size={14} />}
                        disabled={max !== undefined && lines.length >= max}
                        onClick={() => commit([...lines, newLine()])}
                    >
                        {addLabel}
                    </Button>
                    {footer && <div className="ml-auto">{footer(lines)}</div>}
                </Group>
            </div>
        </Input.Wrapper>
    );
}
