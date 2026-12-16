import { Link, usePage } from '@inertiajs/react';
import {
    IconBuildingWarehouse,
    IconChecklist,
    IconClock,
    IconFilter,
    IconFileText,
    IconHome,
    IconTool,
    IconUser,
} from '@tabler/icons-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import '../../../css/mobile.css';
import type { MobileProps } from './types';

const TAB_ICONS = {
    home: IconHome,
    servis: IconTool,
    persetujuan: IconChecklist,
    gudang: IconBuildingWarehouse,
    absen: IconClock,
    prospek: IconFilter,
    ajuan: IconFileText,
    saya: IconUser,
} as const;

/** Halaman mana yang menyalakan tab mana (nama komponen Inertia tanpa awalan `admin/m/`). */
function activeTab(component: string): string {
    const area = component.replace(/^admin\/m\//, '').split('/')[0];

    return (
        (
            {
                dinas: 'ajuan',
                persetujuan: 'persetujuan',
                gudang: 'gudang',
                prospek: 'prospek',
                slip: 'saya',
                absen: 'absen',
                servis: 'servis',
                ajuan: 'ajuan',
                saya: 'saya',
                panduan: 'saya',
                penilaian: 'saya',
                jadwal: 'saya',
            } as Record<string, string>
        )[area] ?? 'home'
    );
}

type Flash = { success?: string | null; error?: string | null };

function Toasts() {
    const { flash } = usePage<{ flash?: Flash }>().props;
    const [items, setItems] = useState<
        { id: number; kind: 'success' | 'error'; text: string }[]
    >([]);

    useEffect(() => {
        const next: typeof items = [];

        for (const kind of ['success', 'error'] as const) {
            const text = flash?.[kind];

            if (text) {
                next.push({ id: Date.now() + next.length, kind, text });
            }
        }

        if (next.length === 0) {
            return;
        }

        setItems((cur) => [...cur, ...next]);
        const timers = next.map((n) =>
            setTimeout(
                () => setItems((cur) => cur.filter((c) => c.id !== n.id)),
                n.kind === 'error' ? 7000 : 3800,
            ),
        );

        return () => timers.forEach(clearTimeout);
    }, [flash]);

    return (
        <div className="m-toasts" role="status" aria-live="polite">
            {items.map((t) => (
                <div key={t.id} className={`m-toast m-${t.kind}`}>
                    {t.text}
                </div>
            ))}
        </div>
    );
}

function BottomNav({
    tabs,
    active,
}: {
    tabs: MobileProps['tabs'];
    active: string;
}) {
    return (
        <nav className="m-nav" aria-label="Menu utama">
            {tabs.map((tab) => {
                const Icon = TAB_ICONS[tab.key as keyof typeof TAB_ICONS];
                const on = tab.key === active;

                return (
                    <Link
                        key={tab.key}
                        href={tab.url}
                        className={`m-ni${on ? ' m-on' : ''}${tab.key === 'absen' ? ' m-fab-i' : ''}`}
                        aria-current={on ? 'page' : undefined}
                    >
                        {tab.key === 'absen' ? (
                            <span className="m-fc">
                                <Icon size={26} stroke={2} />
                            </span>
                        ) : (
                            <Icon size={25} stroke={on ? 2 : 1.7} />
                        )}
                        <span>{tab.label}</span>
                    </Link>
                );
            })}
        </nav>
    );
}

/**
 * Kerangka aplikasi mobile: kolom selebar ponsel (di desktop dipusatkan), navigasi bawah menurut hak pengguna, dan notifikasi dari flash.
 * `nav={false}` untuk layar form dan detail yang memakai bilah aksi di bawah.
 */
export function MobileLayout({
    children,
    nav = true,
    dock = false,
}: {
    children: ReactNode;
    nav?: boolean;
    /** Ada bilah aksi tetap di bawah: beri ruang ekstra. */
    dock?: boolean;
}) {
    const { component, props } = usePage<{ mobile: MobileProps }>();

    useEffect(() => {
        document.documentElement.classList.add('m-html');

        if ('serviceWorker' in navigator) {
            void navigator.serviceWorker.register('/sw.js').catch(() => {});
        }

        return () => document.documentElement.classList.remove('m-html');
    }, []);

    return (
        <div className="m-app">
            <Toasts />
            <div
                className={`m-scroll${nav ? '' : ' m-nonav'}${dock ? ' m-dock-pad' : ''}`}
            >
                {children}
            </div>
            {nav && (
                <BottomNav
                    tabs={props.mobile?.tabs ?? []}
                    active={activeTab(component)}
                />
            )}
        </div>
    );
}

/** Pasang kerangka pada halaman: `Page.layout = mobileLayout()` (atau `{ nav: false }`). */
export function mobileLayout(options: { nav?: boolean; dock?: boolean } = {}) {
    const Layout = (page: ReactNode) => (
        <MobileLayout nav={options.nav} dock={options.dock}>
            {page}
        </MobileLayout>
    );

    return Layout;
}
