import { Link, router, usePage } from '@inertiajs/react';
import {
    Anchor,
    Button,
    Group,
    Pagination,
    Paper,
    Select,
    Table,
    Text,
    TextInput,
    UnstyledButton,
} from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useDebouncedCallback, useMediaQuery } from '@mantine/hooks';
import {
    IconCalendar,
    IconChevronDown,
    IconChevronUp,
    IconSearch,
    IconSelector,
    IconX,
} from '@tabler/icons-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import type { OptionsInput, Paginated } from '../lib/types';
import { EmptyState } from './EmptyState';
import { getIn, toOptions } from './field-utils';

export type Column<T> = {
    /** Kunci data baris (boleh bertitik: `customer.name`) dan, bila `sortable`, nilai `?sort=`. */
    key: string;
    label: string;
    sortable?: boolean;
    align?: 'left' | 'right' | 'center';
    /** Sembunyikan kolom di tampilan kartu ponsel. */
    hideOnMobile?: boolean;
    width?: number | string;
    render?: (row: T) => ReactNode;
};

export type TableFilter = {
    /** Nama filter: dikirim sebagai `filters[name]`. `date-range` memakai `filters[name_from]` dan `filters[name_to]`. */
    name: string;
    label: string;
    type: 'select' | 'text' | 'date-range';
    options?: OptionsInput;
    placeholder?: string;
};

type Query = {
    search: string;
    sort: string | null;
    dir: 'asc' | 'desc' | null;
    filters: Record<string, string>;
    page: number;
};

const OWN_KEYS = /^(search|sort|dir|page|filters(\[.*\])?)$/;

function normalize(table: Paginated<unknown>): Query {
    const q = table.query;
    const f = q.filters;

    return {
        search: q.search ?? '',
        sort: q.sort ?? null,
        dir: q.dir ?? null,
        // PHP mengirim `[]` (bukan `{}`) untuk larik kosong.
        filters: f && !Array.isArray(f) ? (f as Record<string, string>) : {},
        page: q.page ?? table.meta.page ?? 1,
    };
}

export function DataTable<T extends object>({
    table,
    columns,
    filters = [],
    rowActions,
    rowUrl = (row) => (row as { url?: string }).url,
    emptyText = 'Belum ada data.',
    searchPlaceholder = 'Cari…',
    searchable = true,
    toolbar,
}: {
    table: Paginated<T>;
    columns: Column<T>[];
    filters?: TableFilter[];
    /** Isi kolom aksi di ujung baris (tombol `ActionButton iconOnly`, dst.). */
    rowActions?: (row: T) => ReactNode;
    /** URL tujuan klik baris; default `row.url`. Kolom pertama otomatis menjadi tautan bila ada. */
    rowUrl?: (row: T) => string | null | undefined;
    emptyText?: ReactNode;
    searchPlaceholder?: string;
    searchable?: boolean;
    /** Slot tambahan di sisi kanan bilah alat. */
    toolbar?: ReactNode;
}) {
    const { url } = usePage();
    const path = url.split('?')[0];
    const q = normalize(table);
    const { meta } = table;
    const mobile = useMediaQuery('(max-width: 48em)', false, {
        getInitialValueInEffect: false,
    });
    const [loading, setLoading] = useState(false);
    const [search, setSearch] = useState(q.search);
    const [texts, setTexts] = useState<Record<string, string>>(q.filters);
    const searchRef = useRef<HTMLInputElement>(null);

    // Sinkron balik dari URL (tombol back, reset) kecuali pengguna sedang mengetik.
    useEffect(() => {
        if (document.activeElement !== searchRef.current) {
            setSearch(q.search);
        }
    }, [q.search]);
    useEffect(() => setTexts(q.filters), [JSON.stringify(q.filters)]); // eslint-disable-line react-hooks/exhaustive-deps

    const go = (next: Partial<Query>) => {
        const merged = { ...q, ...next };
        const clean = Object.fromEntries(
            Object.entries(merged.filters).filter(
                ([, v]) => v !== '' && v != null,
            ),
        );
        const extra: Record<string, string> = {};

        // Parameter lain di URL (mis. tab) ikut dipertahankan.
        new URLSearchParams(window.location.search).forEach((v, k) => {
            if (!OWN_KEYS.test(k)) {
                extra[k] = v;
            }
        });

        const data: Record<string, unknown> = { ...extra };

        if (merged.search) data.search = merged.search;
        if (merged.sort) {
            data.sort = merged.sort;
            if (merged.dir) data.dir = merged.dir;
        }
        if (Object.keys(clean).length) data.filters = clean;
        if (merged.page > 1) data.page = merged.page;

        router.get(path, data as never, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            // Menu dan lencananya tidak berubah saat mencari atau menyaring tabel; jangan hitung ulang di server.
            except: ['admin'],
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };

    const pushSearch = useDebouncedCallback(
        (v: string) => go({ search: v, page: 1 }),
        400,
    );
    const pushText = useDebouncedCallback(
        (name: string, v: string) =>
            go({ filters: { ...q.filters, [name]: v }, page: 1 }),
        400,
    );
    const setFilter = (name: string, v: string | null) =>
        go({ filters: { ...q.filters, [name]: v ?? '' }, page: 1 });

    const sortBy = (key: string) =>
        go({
            sort: key,
            dir: q.sort === key && q.dir === 'asc' ? 'desc' : 'asc',
            page: 1,
        });

    const active =
        q.search !== '' ||
        Object.values(q.filters).some((v) => v !== '' && v != null);
    const sortable = columns.filter((c) => c.sortable);
    const mobileCols = columns.filter((c) => !c.hideOnMobile);
    const from = meta.total === 0 ? 0 : (meta.page - 1) * meta.per_page + 1;
    const to = Math.min(meta.page * meta.per_page, meta.total);

    const cell = (col: Column<T>, row: T, first: boolean): ReactNode => {
        if (col.render) return col.render(row);

        const v = getIn(row, col.key);
        const text =
            v === null || v === undefined || v === ''
                ? '-'
                : String(v as string);
        const href = rowUrl(row);

        return first && href ? (
            <Anchor
                component={Link}
                href={href}
                fw={600}
                c="inherit"
                underline="hover"
            >
                {text}
            </Anchor>
        ) : (
            text
        );
    };

    const open = (e: React.MouseEvent<HTMLElement>, row: T) => {
        const href = rowUrl(row);
        const target = e.target as HTMLElement;

        // Klik di dalam portal (modal) ikut menggelembung lewat React; abaikan yang bukan milik baris.
        if (
            !href ||
            !e.currentTarget.contains(target) ||
            target.closest('a,button,input,label,[role=button]')
        ) {
            return;
        }

        router.visit(href);
    };

    return (
        <div>
            {(searchable || filters.length > 0 || toolbar) && (
                <Group gap="xs" mb="sm" align="flex-end" wrap="wrap">
                    {searchable && (
                        <TextInput
                            ref={searchRef}
                            aria-label="Cari"
                            placeholder={searchPlaceholder}
                            leftSection={<IconSearch size={15} />}
                            value={search}
                            onChange={(e) => {
                                setSearch(e.currentTarget.value);
                                pushSearch(e.currentTarget.value);
                            }}
                            w={{ base: '100%', sm: 260 }}
                        />
                    )}
                    {filters.map((f) =>
                        f.type === 'select' ? (
                            <Select
                                key={f.name}
                                aria-label={f.label}
                                placeholder={f.placeholder ?? f.label}
                                data={toOptions(f.options)}
                                searchable={toOptions(f.options).length > 7}
                                nothingFoundMessage="Tidak ditemukan"
                                value={q.filters[f.name] || null}
                                onChange={(v) => setFilter(f.name, v)}
                                allowDeselect
                                clearable
                                w={{ base: '100%', sm: 180 }}
                            />
                        ) : f.type === 'text' ? (
                            <TextInput
                                key={f.name}
                                aria-label={f.label}
                                placeholder={f.placeholder ?? f.label}
                                value={texts[f.name] ?? ''}
                                onChange={(e) => {
                                    setTexts({
                                        ...texts,
                                        [f.name]: e.currentTarget.value,
                                    });
                                    pushText(f.name, e.currentTarget.value);
                                }}
                                w={{ base: '100%', sm: 180 }}
                            />
                        ) : (
                            <Group key={f.name} gap={6} wrap="nowrap">
                                <DateInput
                                    leftSection={<IconCalendar size={16} />}
                                    aria-label={`${f.label} dari`}
                                    placeholder={`${f.label}: dari`}
                                    value={q.filters[`${f.name}_from`] || null}
                                    onChange={(v) =>
                                        setFilter(`${f.name}_from`, v || null)
                                    }
                                    w={{ base: '48%', sm: 140 }}
                                />
                                <DateInput
                                    leftSection={<IconCalendar size={16} />}
                                    aria-label={`${f.label} sampai`}
                                    placeholder="sampai"
                                    value={q.filters[`${f.name}_to`] || null}
                                    onChange={(v) =>
                                        setFilter(`${f.name}_to`, v || null)
                                    }
                                    w={{ base: '48%', sm: 140 }}
                                />
                            </Group>
                        ),
                    )}
                    {mobile && sortable.length > 0 && (
                        <Select
                            aria-label="Urutkan"
                            placeholder="Urutkan"
                            w="100%"
                            data={sortable.flatMap((c) => [
                                {
                                    value: `${c.key}:asc`,
                                    label: `${c.label} (naik)`,
                                },
                                {
                                    value: `${c.key}:desc`,
                                    label: `${c.label} (turun)`,
                                },
                            ])}
                            value={
                                q.sort ? `${q.sort}:${q.dir ?? 'asc'}` : null
                            }
                            onChange={(v) => {
                                const [key, dir] = (v ?? '').split(':');
                                go({
                                    sort: key || null,
                                    dir: (dir as 'asc' | 'desc') || null,
                                    page: 1,
                                });
                            }}
                            clearable
                        />
                    )}
                    {active && (
                        <Button
                            variant="subtle"
                            color="gray"
                            size="sm"
                            leftSection={<IconX size={14} />}
                            onClick={() => {
                                setSearch('');
                                go({ search: '', filters: {}, page: 1 });
                            }}
                        >
                            Reset
                        </Button>
                    )}
                    {toolbar && <div className="ml-auto">{toolbar}</div>}
                </Group>
            )}

            <div
                className={
                    loading
                        ? 'opacity-60 transition-opacity'
                        : 'transition-opacity'
                }
                aria-busy={loading}
            >
                {table.data.length === 0 ? (
                    <Paper>
                        <EmptyState
                            variant={active ? 'search' : 'empty'}
                            title={
                                active ? 'Tidak ada hasil' : 'Belum ada data'
                            }
                            description={
                                active
                                    ? 'Coba ubah kata kunci atau filter.'
                                    : emptyText
                            }
                        />
                    </Paper>
                ) : mobile ? (
                    <div className="grid gap-2">
                        {table.data.map((row, i) => {
                            const [head, ...rest] = mobileCols;
                            const href = rowUrl(row);

                            return (
                                <Paper
                                    key={
                                        (row as { id?: string | number }).id ??
                                        i
                                    }
                                    p="sm"
                                    onClick={(e) => open(e, row)}
                                    className={
                                        href
                                            ? 'cursor-pointer active:bg-stone-50'
                                            : ''
                                    }
                                >
                                    {head && (
                                        <div className="mb-1.5 font-semibold">
                                            {cell(head, row, true)}
                                        </div>
                                    )}
                                    <dl className="m-0 grid gap-1">
                                        {rest.map((c) => (
                                            <div
                                                key={c.key}
                                                className="flex items-baseline justify-between gap-3"
                                            >
                                                <dt className="shrink-0 text-xs text-(--mantine-color-dimmed)">
                                                    {c.label}
                                                </dt>
                                                <dd className="m-0 text-right">
                                                    {cell(c, row, false)}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                    {rowActions && (
                                        <Group
                                            gap="xs"
                                            mt="xs"
                                            justify="flex-end"
                                        >
                                            {rowActions(row)}
                                        </Group>
                                    )}
                                </Paper>
                            );
                        })}
                    </div>
                ) : (
                    <Paper className="overflow-x-auto">
                        <Table fz="sm">
                            <Table.Thead bg="gray.0">
                                <Table.Tr>
                                    {columns.map((c) => (
                                        <Table.Th
                                            key={c.key}
                                            ta={c.align}
                                            w={c.width}
                                            aria-sort={
                                                q.sort === c.key
                                                    ? q.dir === 'desc'
                                                        ? 'descending'
                                                        : 'ascending'
                                                    : undefined
                                            }
                                        >
                                            {c.sortable ? (
                                                <UnstyledButton
                                                    onClick={() =>
                                                        sortBy(c.key)
                                                    }
                                                    fz="inherit"
                                                    fw="inherit"
                                                    className="inline-flex items-center gap-1"
                                                >
                                                    {c.label}
                                                    {q.sort === c.key ? (
                                                        q.dir === 'desc' ? (
                                                            <IconChevronDown
                                                                size={13}
                                                            />
                                                        ) : (
                                                            <IconChevronUp
                                                                size={13}
                                                            />
                                                        )
                                                    ) : (
                                                        <IconSelector
                                                            size={13}
                                                            opacity={0.4}
                                                        />
                                                    )}
                                                </UnstyledButton>
                                            ) : (
                                                c.label
                                            )}
                                        </Table.Th>
                                    ))}
                                    {rowActions && <Table.Th w={1} />}
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {table.data.map((row, i) => (
                                    <Table.Tr
                                        key={
                                            (row as { id?: string | number })
                                                .id ?? i
                                        }
                                        onClick={(e) => open(e, row)}
                                        className={
                                            rowUrl(row) ? 'cursor-pointer' : ''
                                        }
                                    >
                                        {columns.map((c, ci) => (
                                            <Table.Td key={c.key} ta={c.align}>
                                                {cell(c, row, ci === 0)}
                                            </Table.Td>
                                        ))}
                                        {rowActions && (
                                            <Table.Td>
                                                <Group
                                                    gap={2}
                                                    wrap="nowrap"
                                                    justify="flex-end"
                                                >
                                                    {rowActions(row)}
                                                </Group>
                                            </Table.Td>
                                        )}
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </Paper>
                )}
            </div>

            {meta.total > 0 && (
                <Group justify="space-between" mt="sm" gap="xs" wrap="wrap">
                    <Text size="xs" c="dimmed">
                        Menampilkan {from}-{to} dari {meta.total}
                    </Text>
                    {meta.last_page > 1 && (
                        <Pagination
                            total={meta.last_page}
                            value={meta.page}
                            onChange={(p) => go({ page: p })}
                            size="sm"
                            siblings={1}
                            withEdges
                        />
                    )}
                </Group>
            )}
        </div>
    );
}
