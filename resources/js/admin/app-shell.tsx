import { DatesProvider } from '@mantine/dates';
import { MantineProvider } from '@mantine/core';
import { Notifications } from '@mantine/notifications';
import type { ReactNode } from 'react';
import 'dayjs/locale/id';
import '../../css/admin.css';
import { theme } from './theme';

/** Penyedia Mantine, tanggal Indonesia, dan notifikasi. Dibungkus AdminLayout dan AuthLayout. */
export function AdminProviders({ children }: { children: ReactNode }) {
    return (
        <MantineProvider theme={theme} forceColorScheme="light">
            <DatesProvider settings={{ locale: 'id', firstDayOfWeek: 1 }}>
                <Notifications
                    position="bottom-right"
                    zIndex={1000}
                    limit={4}
                />
                {children}
            </DatesProvider>
        </MantineProvider>
    );
}
