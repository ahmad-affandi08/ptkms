import { Link } from '@inertiajs/react';
import { Collapse, ScrollArea, Tooltip } from '@mantine/core';
import { useLocalStorage } from '@mantine/hooks';
import { IconChevronDown } from '@tabler/icons-react';
import { Icon } from '../components/icon';
import type { NavGroup, NavItem } from '../lib/types';

const GROUP_ICONS: Record<string, string> = {
    Servis: 'tool',
    Penjualan: 'shopping-cart',
    'Stok & Pengiriman': 'truck-delivery',
    Pembelian: 'receipt',
    Penggajian: 'wallet',
    'Keuangan & Akuntansi': 'books',
    SDM: 'users-group',
    'Pengaturan SDM': 'settings',
    Inbox: 'inbox',
    Konten: 'news',
    Perusahaan: 'building',
    Sistem: 'shield-check',
};

const hasBadge = (it: NavItem) =>
    it.badge !== null &&
    it.badge !== undefined &&
    it.badge !== 0 &&
    it.badge !== '';

/**
 * Navigasi berkelompok. Kelompok bisa dilipat (pilihan diingat); yang berisi halaman aktif
 * terbuka secara bawaan. `collapsed` menyisakan ikon saja (dengan tooltip).
 */
export function Sidebar({
    nav,
    dashboard,
    collapsed,
    onNavigate,
}: {
    nav: NavGroup[];
    dashboard: { url: string; active: boolean };
    collapsed: boolean;
    onNavigate: () => void;
}) {
    const [folded, setFolded] = useLocalStorage<Record<string, boolean>>({
        key: 'kms-admin-nav-groups',
        defaultValue: {},
        getInitialValueInEffect: false,
    });

    return (
        <ScrollArea className="min-h-0 flex-1" type="auto" scrollbarSize={6}>
            <nav aria-label="Menu utama" className="px-2.5 py-3">
                <NavLink
                    item={{
                        label: 'Dasbor',
                        url: dashboard.url,
                        icon: 'layout-dashboard',
                        active: dashboard.active,
                    }}
                    collapsed={collapsed}
                    onNavigate={onNavigate}
                />
                {nav.map((g) => {
                    // Kelompok dengan satu menu tampil sebagai tautan langsung, tanpa panah.
                    if (g.items.length === 1 && !collapsed) {
                        const only = g.items[0];

                        return (
                            <NavLink
                                key={g.group}
                                item={{
                                    ...only,
                                    icon: GROUP_ICONS[g.group] ?? only.icon,
                                }}
                                collapsed={false}
                                onNavigate={onNavigate}
                            />
                        );
                    }

                    const hasActive = g.items.some((it) => it.active);
                    const open = collapsed || (folded[g.group] ?? hasActive);
                    const pending = g.items.filter(hasBadge).length;

                    return (
                        <div key={g.group}>
                            {collapsed ? (
                                <div className="mx-2 my-2 h-px bg-(--color-line)" />
                            ) : (
                                <button
                                    type="button"
                                    aria-expanded={open}
                                    onClick={() =>
                                        setFolded({
                                            ...folded,
                                            [g.group]: !open,
                                        })
                                    }
                                    className="flex w-full cursor-pointer items-center gap-2.5 rounded-[3px] border-0 bg-transparent px-2.5 py-2 text-left font-sans text-[0.875rem] font-semibold text-(--color-ink) hover:bg-black/[0.045]"
                                >
                                    <Icon
                                        name={GROUP_ICONS[g.group]}
                                        size={18}
                                    />
                                    <span className="min-w-0 flex-1 truncate">
                                        {g.group}
                                    </span>
                                    {!open && pending > 0 && (
                                        <span className="size-1.5 rounded-full bg-(--color-signal)" />
                                    )}
                                    <IconChevronDown
                                        size={13}
                                        className={`shrink-0 transition-transform ${open ? '' : '-rotate-90'}`}
                                    />
                                </button>
                            )}
                            <Collapse expanded={open}>
                                <ul
                                    className={`m-0 grid list-none gap-px p-0 pb-1 ${collapsed ? '' : 'ml-[19px] border-l border-(--color-line) pl-2'}`}
                                >
                                    {g.items.map((it) => (
                                        <li key={it.url + it.label}>
                                            <NavLink
                                                item={it}
                                                collapsed={collapsed}
                                                onNavigate={onNavigate}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            </Collapse>
                        </div>
                    );
                })}
            </nav>
        </ScrollArea>
    );
}

function NavLink({
    item: it,
    collapsed,
    onNavigate,
}: {
    item: NavItem;
    collapsed: boolean;
    onNavigate: () => void;
}) {
    const link = (
        <Link
            href={it.url}
            onClick={onNavigate}
            aria-current={it.active ? 'page' : undefined}
            className={[
                'relative flex items-center gap-2.5 rounded-[3px] py-[7px] text-[0.8125rem] leading-tight font-medium no-underline',
                collapsed ? 'justify-center px-0' : 'px-2.5',
                it.active
                    ? 'bg-white font-semibold text-(--color-signal-dark) shadow-[0_0_0_1px_var(--color-line)] before:absolute before:inset-y-1.5 before:left-0 before:w-[3px] before:rounded-r before:bg-(--color-signal)'
                    : 'text-stone-700 hover:bg-black/[0.045] hover:text-(--color-ink)',
            ].join(' ')}
        >
            <span className="shrink-0">
                <Icon name={it.icon} size={17} />
            </span>
            {!collapsed && (
                <span className="min-w-0 flex-1 truncate">{it.label}</span>
            )}
            {hasBadge(it) && (
                <span
                    className={
                        collapsed
                            ? 'absolute top-0.5 right-1.5 size-2 rounded-full bg-(--color-signal)'
                            : 'tnum rounded-full bg-(--color-signal) px-1.5 text-[0.6875rem] leading-[1.35] font-semibold text-white'
                    }
                >
                    {collapsed ? '' : it.badge}
                </span>
            )}
        </Link>
    );

    return collapsed ? (
        <Tooltip label={it.label} position="right" withArrow>
            {link}
        </Tooltip>
    ) : (
        link
    );
}
