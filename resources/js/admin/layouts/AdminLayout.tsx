import { Link, usePage } from '@inertiajs/react';
import { AppShell, Burger, ActionIcon, Tooltip } from '@mantine/core';
import { useLocalStorage } from '@mantine/hooks';
import { notifications } from '@mantine/notifications';
import {
    IconLayoutSidebarLeftCollapse,
    IconLayoutSidebarLeftExpand,
} from '@tabler/icons-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { AdminProviders } from '../app-shell';
import type { AdminPageProps } from '../lib/types';
import { NotificationBell } from './NotificationBell';
import { Sidebar } from './Sidebar';
import { UserMenu } from './UserMenu';

const FLASH = {
    success: { color: 'green', title: 'Berhasil' },
    error: { color: 'red', title: 'Gagal' },
    warning: { color: 'orange', title: 'Perhatian' },
} as const;

function FlashNotifier() {
    const { flash } = usePage<AdminPageProps>().props;

    useEffect(() => {
        for (const kind of ['success', 'error', 'warning'] as const) {
            const message = flash?.[kind];

            if (message) {
                notifications.show({
                    id: `flash-${kind}-${message}`,
                    message,
                    title: FLASH[kind].title,
                    color: FLASH[kind].color,
                    autoClose: kind === 'error' ? 8000 : 4500,
                    withBorder: true,
                });
            }
        }
    }, [flash]);

    return null;
}

function Shell({ children }: { children: ReactNode }) {
    const { admin, auth } = usePage<AdminPageProps>().props;
    const [collapsed, setCollapsed] = useLocalStorage({
        key: 'kms-admin-nav-collapsed',
        defaultValue: false,
        getInitialValueInEffect: false,
    });
    const [mobileOpen, setMobileOpen] = useState(false);
    const brand =
        typeof admin.brand === 'string'
            ? admin.brand
            : (admin.brand?.name ?? 'KMS Admin');
    const dashboard = admin.nav[0]?.items[0]?.url ?? '/';

    return (
        <AppShell
            header={{ height: 54 }}
            navbar={{
                width: collapsed ? 62 : 244, // di ponsel Mantine melebarkannya penuh
                breakpoint: 'sm',
                collapsed: { mobile: !mobileOpen },
            }}
            padding={0}
            transitionDuration={150}
        >
            <AppShell.Header className="border-b border-(--color-line) bg-white">
                <div
                    aria-hidden
                    className="absolute inset-x-0 top-0 flex h-[3px]"
                >
                    <span className="w-[55%] bg-(--color-signal)" />
                    <span className="w-[25%] bg-(--color-signal-bright)" />
                    <span className="flex-1 bg-(--color-clinic)" />
                </div>
                <div className="flex h-full items-center gap-2 px-3 pt-[3px]">
                    <Burger
                        opened={mobileOpen}
                        onClick={() => setMobileOpen((o) => !o)}
                        hiddenFrom="sm"
                        size="sm"
                        aria-label="Buka menu"
                    />
                    <Tooltip
                        label={collapsed ? 'Lebarkan menu' : 'Ciutkan menu'}
                    >
                        <ActionIcon
                            visibleFrom="sm"
                            size="lg"
                            aria-label={
                                collapsed ? 'Lebarkan menu' : 'Ciutkan menu'
                            }
                            onClick={() => setCollapsed(!collapsed)}
                        >
                            {collapsed ? (
                                <IconLayoutSidebarLeftExpand size={19} />
                            ) : (
                                <IconLayoutSidebarLeftCollapse size={19} />
                            )}
                        </ActionIcon>
                    </Tooltip>
                    <Link
                        href={dashboard}
                        className="flex items-center gap-2 no-underline sm:hidden"
                    >
                        <img
                            src="/images/logo-mark.png"
                            alt=""
                            className="h-7 w-auto"
                        />
                        <span className="font-display text-base font-semibold text-(--color-ink)">
                            {brand}
                        </span>
                    </Link>
                    <div className="ml-auto flex items-center gap-1">
                        <NotificationBell
                            initialUnread={admin.unread}
                            listUrl={admin.urls.notifications}
                            readUrl={admin.urls.notifications_read}
                        />
                        {auth.user && (
                            <UserMenu
                                user={auth.user}
                                profileUrl={admin.urls.profile}
                                logoutUrl={admin.urls.logout}
                            />
                        )}
                    </div>
                </div>
            </AppShell.Header>

            <AppShell.Navbar className="border-r border-(--color-line) bg-(--color-plate)/60 backdrop-blur-sm">
                <Link
                    href={dashboard}
                    className={`flex h-[62px] shrink-0 items-center gap-2.5 no-underline ${collapsed ? 'justify-center' : 'px-4'}`}
                >
                    {collapsed ? (
                        <img
                            src="/images/logo-mark.png"
                            alt={brand}
                            className="h-8 w-auto"
                        />
                    ) : (
                        <>
                            <img
                                src="/images/logo-medical.png"
                                alt=""
                                className="h-9 w-auto"
                            />
                            <span className="font-display text-[1.0625rem] leading-none font-semibold tracking-tight text-(--color-ink)">
                                {brand}
                            </span>
                        </>
                    )}
                </Link>
                <Sidebar
                    nav={admin.nav}
                    collapsed={collapsed}
                    onNavigate={() => setMobileOpen(false)}
                />
            </AppShell.Navbar>

            <AppShell.Main className="min-h-dvh bg-(--color-paper)">
                <FlashNotifier />
                <div className="mx-auto max-w-[1500px] px-3 py-4 md:px-6 md:py-6">
                    {children}
                </div>
            </AppShell.Main>
        </AppShell>
    );
}

/** Kerangka halaman admin: sidebar berkelompok, header (bel, pengguna), notifikasi `flash`. */
export default function AdminLayout({ children }: { children: ReactNode }) {
    return (
        <AdminProviders>
            <Shell>{children}</Shell>
        </AdminProviders>
    );
}
