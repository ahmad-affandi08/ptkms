import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import type { MobileProps } from './types';

/** unsupported: peramban/perangkat tidak bisa; blocked: izin ditolak; off: belum aktif; on: perangkat ini berlangganan. */
export type PushState = 'unsupported' | 'blocked' | 'off' | 'on' | 'busy';

const supported = () =>
    typeof window !== 'undefined' &&
    'serviceWorker' in navigator &&
    'PushManager' in window &&
    'Notification' in window;

function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return m ? decodeURIComponent(m[1]) : '';
}

async function call(method: 'POST' | 'DELETE', url: string, body: unknown) {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrf(),
        },
        body: JSON.stringify(body),
    });

    if (!res.ok) {
        throw new Error(String(res.status));
    }
}

function keyBytes(base64Url: string): Uint8Array<ArrayBuffer> {
    const pad = '='.repeat((4 - (base64Url.length % 4)) % 4);
    const raw = atob((base64Url + pad).replace(/-/g, '+').replace(/_/g, '/'));
    const out = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) {
        out[i] = raw.charCodeAt(i);
    }

    return out;
}

/**
 * Notifikasi push di perangkat ini. Bila izin sudah diberikan dan langganan ada di perangkat, didaftarkan ulang ke server sekali per sesi
 * (langganan di server bisa terhapus). Mengaktifkan harus dari ketukan pengguna (aturan peramban).
 */
export function usePush() {
    const { mobile } = usePage<{ mobile: MobileProps }>().props;
    const [state, setState] = useState<PushState>(
        supported() ? 'off' : 'unsupported',
    );

    useEffect(() => {
        if (!supported()) {
            return;
        }

        if (Notification.permission === 'denied') {
            setState('blocked');

            return;
        }

        void navigator.serviceWorker.ready
            .then((reg) => reg.pushManager.getSubscription())
            .then(async (sub) => {
                if (!sub) {
                    setState('off');

                    return;
                }

                setState('on');

                if (!sessionStorage.getItem('push-synced')) {
                    await call('POST', mobile.push.subscribe, sub.toJSON());
                    sessionStorage.setItem('push-synced', '1');
                }
            })
            .catch(() => {});
    }, [mobile.push.subscribe]);

    const enable = useCallback(async () => {
        setState('busy');

        try {
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                setState(permission === 'denied' ? 'blocked' : 'off');

                return;
            }

            const reg = await navigator.serviceWorker.ready;
            const sub =
                (await reg.pushManager.getSubscription()) ??
                (await reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: keyBytes(mobile.push.key),
                }));
            await call('POST', mobile.push.subscribe, sub.toJSON());
            sessionStorage.setItem('push-synced', '1');
            setState('on');
        } catch {
            setState('off');
        }
    }, [mobile.push.key, mobile.push.subscribe]);

    const disable = useCallback(async () => {
        setState('busy');

        try {
            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.getSubscription();

            if (sub) {
                await call('DELETE', mobile.push.unsubscribe, {
                    endpoint: sub.endpoint,
                });
                await sub.unsubscribe();
            }

            sessionStorage.removeItem('push-synced');
            setState('off');
        } catch {
            setState('on');
        }
    }, [mobile.push.unsubscribe]);

    return { state, enable, disable };
}
