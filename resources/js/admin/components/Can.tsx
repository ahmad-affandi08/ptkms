import type { ReactNode } from 'react';
import { useCan } from '../lib/can';

export { useCan };

/** Tampilkan anak hanya bila pengguna punya izin (`permission`) atau salah satu dari `any`. Hanya UI; server tetap penegak. */
export function Can({
    permission,
    any,
    fallback = null,
    children,
}: {
    permission?: string;
    any?: string[];
    fallback?: ReactNode;
    children: ReactNode;
}) {
    const { can, canAny } = useCan();
    const ok = permission ? can(permission) : any ? canAny(any) : true;

    return <>{ok ? children : fallback}</>;
}
