import { Link, usePage } from '@inertiajs/react';
import { AppShell, Burger, Tooltip, UnstyledButton } from '@mantine/core';
import { useLocalStorage } from '@mantine/hooks';
import { notifications } from '@mantine/notifications';
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { AdminProviders } from '../app-shell';
import type { AdminPageProps } from '../lib/types';
import { CommandPalette, CommandPaletteTrigger } from './CommandPalette';
import { HelpDrawer } from './HelpDrawer';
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
    const { props, component } = usePage<AdminPageProps>();
    const { admin, auth } = props;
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
    const dashboard = admin.urls.dashboard;

    return (
        <AppShell
            header={{ height: 60 }}
            navbar={{
                width: collapsed ? 62 : 244, // di ponsel Mantine melebarkannya penuh
                breakpoint: 'sm',
                collapsed: { mobile: !mobileOpen },
            }}
            padding={0}
            transitionDuration={150}
        >
            <AppShell.Header className="border-b border-(--color-line) bg-white print:hidden">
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
                    <Link
                        href={dashboard}
                        aria-label={brand}
                        className="flex items-center no-underline"
                    >
                        <img
                            src="/images/logo-medical.png"
                            alt=""
                            className="h-9 w-auto"
                        />
                    </Link>
                    <div className="ml-auto flex items-center gap-1">
                        <CommandPaletteTrigger />
                        <HelpDrawer
                            contextUrl={admin.urls.help_context}
                            indexUrl={admin.urls.help}
                        />
                        <NotificationBell
                            initialUnread={admin.unread}
                            listUrl={admin.urls.notifications}
                            readUrl={admin.urls.notifications_read}
                        />
                        {auth.user && (
                            <UserMenu
                                user={auth.user}
                                profileUrl={admin.urls.profile}
                                mobileUrl={admin.urls.mobile}
                                logoutUrl={admin.urls.logout}
                            />
                        )}
                    </div>
                </div>
            </AppShell.Header>

            <AppShell.Navbar className="border-r border-(--color-line) bg-(--color-plate)/60 backdrop-blur-sm print:hidden">
                <Sidebar
                    nav={admin.nav}
                    dashboard={{
                        url: dashboard,
                        active: component === 'admin/dashboard',
                    }}
                    collapsed={collapsed}
                    onNavigate={() => setMobileOpen(false)}
                />
                {/* Tombol di garis tepi sidebar; hanya ada di layar lebar (di ponsel menu dibuka lewat burger). */}
                <Tooltip
                    label={collapsed ? 'Lebarkan menu' : 'Ciutkan menu'}
                    position="right"
                >
                    <UnstyledButton
                        visibleFrom="sm"
                        aria-label={
                            collapsed ? 'Lebarkan menu' : 'Ciutkan menu'
                        }
                        onClick={() => setCollapsed(!collapsed)}
                        className="absolute top-4 -right-3 z-10 flex size-6 items-center justify-center rounded-full border border-(--color-line) bg-white text-(--color-steel) shadow-sm hover:text-(--color-ink)"
                    >
                        {collapsed ? (
                            <IconChevronRight size={14} />
                        ) : (
                            <IconChevronLeft size={14} />
                        )}
                    </UnstyledButton>
                </Tooltip>
            </AppShell.Navbar>

            <AppShell.Main className="min-h-dvh bg-(--color-paper)">
                <FlashNotifier />
                <CommandPalette
                    nav={admin.nav}
                    dashboardUrl={dashboard}
                    profileUrl={admin.urls.profile}
                    searchUrl={admin.urls.search}
                />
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
