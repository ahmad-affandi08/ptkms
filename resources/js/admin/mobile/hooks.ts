import { useEffect, useState } from 'react';

/** Jam berjalan menurut zona kerja; titik awalnya jam server (`nowIso`), bukan jam ponsel. */
export function useServerClock(nowIso: string, timezone: string) {
    const [, setTick] = useState(0);
    const [offset] = useState(() => new Date(nowIso).getTime() - Date.now());

    useEffect(() => {
        const id = setInterval(() => setTick((n) => n + 1), 5000);

        return () => clearInterval(id);
    }, []);

    const at = new Date(Date.now() + offset);
    const fmt = (o: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat('id-ID', { timeZone: timezone, ...o }).format(
            at,
        );

    return {
        time: fmt({
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        }).replace('.', ':'),
        date: fmt({ weekday: 'long', day: 'numeric', month: 'long' }),
        dateLong: fmt({
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }),
    };
}

export type GeoState = {
    status: 'seeking' | 'ok' | 'denied' | 'unsupported' | 'error';
    latitude: number | null;
    longitude: number | null;
    accuracy: number | null;
};

/** Membaca GPS terus-menerus selama layar terbuka, untuk menunjukkan jarak ke kantor dan akurasi sebelum absen. */
export function useGeo(enabled: boolean): GeoState {
    const [state, setState] = useState<GeoState>({
        status: 'seeking',
        latitude: null,
        longitude: null,
        accuracy: null,
    });

    useEffect(() => {
        if (!enabled) {
            return;
        }

        if (!('geolocation' in navigator)) {
            setState((s) => ({ ...s, status: 'unsupported' }));

            return;
        }

        const id = navigator.geolocation.watchPosition(
            (p) =>
                setState({
                    status: 'ok',
                    latitude: p.coords.latitude,
                    longitude: p.coords.longitude,
                    accuracy: Math.round(p.coords.accuracy),
                }),
            (e) =>
                setState((s) => ({
                    ...s,
                    status: e.code === 1 ? 'denied' : 'error',
                })),
            { enableHighAccuracy: true, maximumAge: 5000, timeout: 30000 },
        );

        return () => navigator.geolocation.clearWatch(id);
    }, [enabled]);

    return state;
}

/** Jarak (m) dan arah timur/utara (m) dari titik `from` ke titik `to`; cukup akurat untuk jarak ratusan meter. */
export function offsetMeters(
    from: { latitude: number; longitude: number },
    to: { latitude: number; longitude: number },
) {
    const dy = (to.latitude - from.latitude) * 110540;
    const dx =
        (to.longitude - from.longitude) *
        111320 *
        Math.cos((from.latitude * Math.PI) / 180);

    return { dx, dy, distance: Math.hypot(dx, dy) };
}
