import { createInertiaApp } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import SiteLayout from '@/components/site-layout';

const appName = import.meta.env.VITE_APP_NAME || 'PT KMS Indonesia';

type PageModule = { default: ResolvedComponent };

// Halaman admin dimuat lazy dan hanya di klien (admin tidak di-SSR); di bundel SSR glob-nya kosong.
const adminPages: Record<string, () => Promise<PageModule>> = import.meta.env
    .SSR
    ? {}
    : import.meta.glob<PageModule>('./pages/admin/**/*.tsx');
const sitePages = import.meta.glob<PageModule>([
    './pages/**/*.tsx',
    '!./pages/admin/**',
]);

void createInertiaApp({
    title: (title) => (title ? `${title} | ${appName}` : appName),
    resolve: async (name) => {
        const isAdmin = name.startsWith('admin/');
        const load = (isAdmin ? adminPages : sitePages)[`./pages/${name}.tsx`];

        if (!load) {
            throw new Error(`Page not found: ${name}`);
        }

        if (!isAdmin) {
            return (await load()).default;
        }

        // Aplikasi mobile (/m) membawa kerangkanya sendiri dan tidak memuat Mantine.
        if (name.startsWith('admin/m/')) {
            return (await load()).default;
        }

        // Mantine dan seluruh kerangka admin hanya ikut terunduh lewat impor ini.
        const [{ default: Page }, { AdminLayout, AuthLayout }] =
            await Promise.all([load(), import('@/admin/layouts')]);

        Page.layout ??= name.startsWith('admin/auth/')
            ? AuthLayout
            : AdminLayout;

        return Page;
    },
    layout: (name) => (name.startsWith('admin/') ? undefined : SiteLayout),
    strictMode: true,
    progress: { color: '#e06a1a' },
    defaults: {
        // Animasi pindah halaman untuk kunjungan GET di situs publik; admin (html[data-admin]) tanpa tirai.
        visitOptions: (_href, options) => ({
            ...options,
            viewTransition:
                options.viewTransition ||
                (options.method === 'get' &&
                    !document.documentElement.hasAttribute('data-admin')),
        }),
    },
});
