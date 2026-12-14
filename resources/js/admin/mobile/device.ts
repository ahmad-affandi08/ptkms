import { useEffect, useState } from 'react';

export type Permission = 'granted' | 'denied' | 'prompt' | 'unknown';

/** Status izin peramban. Safari lama tidak mendukung sebagian nama izin: hasilnya "unknown", bukan galat. */
export function usePermission(
    name: 'geolocation' | 'camera',
): [Permission, (v: Permission) => void] {
    const [state, setState] = useState<Permission>('unknown');

    useEffect(() => {
        let status: PermissionStatus | null = null;
        let alive = true;
        const read = () =>
            alive && status && setState(status.state as Permission);

        navigator.permissions
            ?.query({ name: name as PermissionName })
            .then((s) => {
                status = s;
                read();
                s.addEventListener('change', read);
            })
            .catch(() => {});

        return () => {
            alive = false;
            status?.removeEventListener('change', read);
        };
    }, [name]);

    return [state, setState];
}

/** Terpasang di layar utama (terbuka tanpa bilah peramban). */
export function isInstalled(): boolean {
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        (navigator as { standalone?: boolean }).standalone === true
    );
}
