import type { ReactNode } from 'react';

export type Flash = {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
};

export type NavItem = {
    label: string;
    url: string;
    icon?: string | null;
    active?: boolean;
    badge?: number | string | null;
};

export type NavGroup = { group: string; items: NavItem[] };

export type AdminUrls = {
    dashboard: string;
    notifications: string;
    search: string;
    notifications_read: string;
    logout: string;
    profile: string;
    mobile: string;
    help: string;
    help_context: string;
};

export type AdminShared = {
    company?: string;
    brand?: string | { name?: string; logo?: string | null } | null;
    nav: NavGroup[];
    unread: number;
    urls: AdminUrls;
};

export type AuthShared = {
    user: { id: number; name: string; email: string } | null;
    can: string[];
};

/** Props bersama yang dibagikan HandleInertiaRequests ke setiap halaman admin. */
export type AdminPageProps = {
    auth: AuthShared;
    admin: AdminShared;
    flash: Flash;
    errors: Record<string, string>;
};

/** Kembalian App\Admin\Table (bagian 4.2 ARCHITECTURE.md). */
export type Paginated<T> = {
    data: T[];
    meta: { page: number; last_page: number; per_page: number; total: number };
    query: {
        search?: string | null;
        sort?: string | null;
        dir?: 'asc' | 'desc' | null;
        /** PHP bisa mengirim `[]` untuk filter kosong; DataTable menormalkannya. */
        filters?: Record<string, string> | never[];
        page?: number;
    };
};

export type SelectOption = { value: string; label: string };

/** Opsi dari server: peta `{nilai: label}`, daftar `[nilai]`, atau `[{value,label}]`. */
export type OptionsInput =
    | Record<string, string>
    | string[]
    | SelectOption[]
    | undefined
    | null;

export type StatusMap = Record<string, { label: string; color: string }>;

export type Notice = { title: ReactNode; body?: ReactNode };

export type BellItem = {
    id: string;
    title: string;
    body: string | null;
    url: string | null;
    label: string | null;
    read_at: string | null;
    created_at: string;
};

export type DashboardCard = {
    label: string;
    value: string | number;
    description?: string;
    color?: string;
    url?: string;
};

/** Isi dasbor (kontrak: docs/ARCHITECTURE.md bagian 4.9). */
export type DashKpi = {
    label: string;
    value: string;
    hint?: string;
    url?: string;
    tone?: 'good' | 'warn' | 'bad';
    priority?: number;
};

export type DashTask = {
    label: string;
    count: number;
    url: string;
    tone?: 'warn' | 'bad' | 'info';
    detail?: string;
};

export type DashChart = {
    key: string;
    title: string;
    type: 'line' | 'bar' | 'stacked' | 'funnel';
    x: string;
    series: { name: string; label: string; color?: string }[];
    data: Record<string, string | number>[];
    money?: boolean;
    url?: string;
    note?: string;
};

export type DashTable = {
    title: string;
    url?: string;
    columns: {
        key: string;
        label: string;
        align?: 'right';
        money?: boolean;
    }[];
    rows: (Record<string, string | number | null> & { url?: string })[];
};
