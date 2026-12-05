import { router } from '@inertiajs/react';
import { Kbd, UnstyledButton } from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { Spotlight, spotlight } from '@mantine/spotlight';
import type {
    SpotlightActionData,
    SpotlightActionGroupData,
    SpotlightFilterFunction,
} from '@mantine/spotlight';
import { useEffect, useState } from 'react';
import { IconSearch } from '@tabler/icons-react';
import { Icon } from '../components/icon';
import type { NavGroup } from '../lib/types';

/** Tombol pembuka di header: kolom pura-pura di layar lebar, ikon saja di ponsel. */
export function CommandPaletteTrigger() {
    return (
        <>
            <UnstyledButton
                visibleFrom="sm"
                onClick={() => spotlight.open()}
                aria-label="Cari menu atau data (Ctrl K)"
                className="flex h-9 w-64 items-center gap-2 rounded-md border border-(--color-line) bg-(--color-paper) px-3 text-sm text-(--color-steel) hover:border-(--color-steel)"
            >
                <IconSearch size={15} />
                <span className="flex-1 text-left">Cari menu atau data…</span>
                <Kbd size="xs">Ctrl K</Kbd>
            </UnstyledButton>
            <UnstyledButton
                hiddenFrom="sm"
                onClick={() => spotlight.open()}
                aria-label="Cari menu atau data"
                className="flex size-9 items-center justify-center rounded-md text-(--color-steel)"
            >
                <IconSearch size={20} />
            </UnstyledButton>
        </>
    );
}

type Hit = {
    group: string;
    icon: string;
    label: string;
    description?: string | null;
    url: string;
};

const HIT = 'hit:';

/** Menu disaring di klien; baris data dari server sudah cocok dengan kata kunci dan dibiarkan apa adanya. */
const filter: SpotlightFilterFunction = (query, actions) => {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    const keep = (a: SpotlightActionData) =>
        a.id?.startsWith(HIT) ||
        words.every((w) =>
            `${a.label ?? ''} ${a.description ?? ''}`.toLowerCase().includes(w),
        );

    return actions
        .map((g) =>
            'actions' in g ? { ...g, actions: g.actions.filter(keep) } : g,
        )
        .filter((g) => !('actions' in g) || g.actions.length > 0);
};

/**
 * Palet pencarian (Ctrl+K atau Cmd+K): menu yang boleh dibuka pengguna ini, ditambah data (pelanggan, faktur, karyawan, dst.)
 * dari server yang sudah dibatasi hak aksesnya; data muncul setelah dua huruf atau lebih.
 */
export function CommandPalette({
    nav,
    dashboardUrl,
    profileUrl,
    searchUrl,
}: {
    nav: NavGroup[];
    dashboardUrl: string;
    profileUrl: string;
    searchUrl: string;
}) {
    const [query, setQuery] = useState('');
    const [debounced] = useDebouncedValue(query.trim(), 250);
    const [found, setFound] = useState<{ q: string; hits: Hit[] }>({
        q: '',
        hits: [],
    });

    useEffect(() => {
        if (debounced.length < 2) {
            return;
        }

        const abort = new AbortController();

        fetch(`${searchUrl}?q=${encodeURIComponent(debounced)}`, {
            headers: { Accept: 'application/json' },
            signal: abort.signal,
        })
            .then((r) => (r.ok ? r.json() : { results: [] }))
            .then((d: { results: Hit[] }) =>
                setFound({ q: debounced, hits: d.results }),
            )
            .catch(() => undefined);

        return () => abort.abort();
    }, [debounced, searchUrl]);

    // Spotlight memilih baris pertama saat kata kunci berubah, sebelum hasil dari server tiba; pilih lagi setelah hasil tampil.
    useEffect(() => {
        if (found.hits.length === 0) {
            return;
        }

        const timer = setTimeout(() => {
            const list = document.querySelector(
                '.mantine-Spotlight-actionsList',
            );

            if (list && !list.querySelector('[data-selected]')) {
                list.querySelector('[data-action]')?.setAttribute(
                    'data-selected',
                    'true',
                );
            }
        }, 30);

        return () => clearTimeout(timer);
    }, [found]);

    const go = (url: string) => router.visit(url);
    const action = (
        id: string,
        label: string,
        url: string,
        icon: string | null | undefined,
        description?: string | null,
    ): SpotlightActionData => ({
        id,
        label,
        description: description ?? undefined,
        leftSection: <Icon name={icon} size={18} />,
        onClick: () => go(url),
    });

    // Hasil milik kata kunci yang sedang diketik saja; yang basi tidak ditampilkan.
    const hits = found.q === query.trim() ? found.hits : [];
    const dataGroups: SpotlightActionGroupData[] = [
        ...new Set(hits.map((h) => h.group)),
    ].map((group) => ({
        group,
        actions: hits
            .filter((h) => h.group === group)
            .map((h) =>
                action(`${HIT}${h.url}`, h.label, h.url, h.icon, h.description),
            ),
    }));
    const actions: SpotlightActionGroupData[] = [
        ...dataGroups,
        {
            group: 'Umum',
            actions: [
                action('dashboard', 'Dasbor', dashboardUrl, 'layout-dashboard'),
                action('profile', 'Profil saya', profileUrl, 'user-circle'),
            ],
        },
        ...nav.map((g) => ({
            group: g.group,
            actions: g.items.map((it) =>
                action(
                    `${g.group}:${it.url}`,
                    it.label,
                    it.url,
                    it.icon,
                    g.group,
                ),
            ),
        })),
    ];

    return (
        <Spotlight
            actions={actions}
            query={query}
            onQueryChange={setQuery}
            filter={filter}
            shortcut="mod + K"
            highlightQuery
            scrollable
            maxHeight={420}
            nothingFound="Tidak ditemukan"
            searchProps={{
                leftSection: <IconSearch size={18} />,
                placeholder:
                    'Cari menu atau data… mis. nama pelanggan, nomor faktur',
            }}
        />
    );
}
