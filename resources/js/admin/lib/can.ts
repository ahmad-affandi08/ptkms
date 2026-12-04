import { usePage } from '@inertiajs/react';
import type { AdminPageProps } from './types';

/** Pemeriksa izin dari `auth.can`. Hanya untuk menyembunyikan UI; server tetap penegak. */
export function useCan() {
    const { auth } = usePage<AdminPageProps>().props;
    const set = new Set(auth?.can ?? []);

    return {
        can: (permission: string) => set.has(permission),
        canAny: (permissions: string[]) => permissions.some((p) => set.has(p)),
    };
}
