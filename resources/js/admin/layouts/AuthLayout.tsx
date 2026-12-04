import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useEffect } from 'react';
import { notifications } from '@mantine/notifications';
import { AdminProviders } from '../app-shell';
import type { Flash } from '../lib/types';

function FlashNotifier() {
    const { flash } = usePage<{ flash?: Flash }>().props;

    useEffect(() => {
        if (flash?.error)
            notifications.show({
                id: `flash-${flash.error}`,
                message: flash.error,
                color: 'red',
                withBorder: true,
            });
        if (flash?.success)
            notifications.show({
                id: `flash-${flash.success}`,
                message: flash.success,
                color: 'green',
                withBorder: true,
            });
    }, [flash]);

    return null;
}

/** Kerangka halaman tanpa sidebar (masuk, lupa/atur ulang kata sandi). */
export default function AuthLayout({ children }: { children: ReactNode }) {
    return (
        <AdminProviders>
            <FlashNotifier />
            <div className="flex min-h-dvh flex-col bg-(--color-paper)">
                <div aria-hidden className="flex h-[3px]">
                    <span className="w-[55%] bg-(--color-signal)" />
                    <span className="w-[25%] bg-(--color-signal-bright)" />
                    <span className="flex-1 bg-(--color-clinic)" />
                </div>
                <main className="grid flex-1 place-items-center px-4 py-10">
                    <div className="w-full max-w-[400px]">
                        <img
                            src="/images/logo-medical.png"
                            alt="KMS"
                            className="mx-auto mb-6 h-16 w-auto"
                        />
                        <div className="rounded-md border border-(--color-line) bg-white p-6 shadow-[0_1px_2px_rgb(28_27_26/0.06)]">
                            {children}
                        </div>
                        <p className="mt-5 text-center text-xs text-(--color-steel)">
                            PT KMS Indonesia
                        </p>
                    </div>
                </main>
            </div>
        </AdminProviders>
    );
}
