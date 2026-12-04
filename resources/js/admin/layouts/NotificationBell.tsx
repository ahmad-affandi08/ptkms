import { router } from '@inertiajs/react';
import {
    ActionIcon,
    Button,
    Indicator,
    Loader,
    Popover,
    ScrollArea,
    Text,
} from '@mantine/core';
import { useInterval } from '@mantine/hooks';
import { IconBell } from '@tabler/icons-react';
import { useCallback, useEffect, useState } from 'react';
import { formatAgo } from '../lib/format';
import type { BellItem } from '../lib/types';

type Payload = { unread: number; items: BellItem[] };

function xsrf(): string {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return m ? decodeURIComponent(m[1]) : '';
}

/** Bel notifikasi: polling `GET urls.notifications` tiap 30 dtk (berhenti saat tab tersembunyi). */
export function NotificationBell({
    initialUnread,
    listUrl,
    readUrl,
}: {
    initialUnread: number;
    listUrl: string;
    readUrl: string;
}) {
    const [unread, setUnread] = useState(initialUnread);
    const [items, setItems] = useState<BellItem[] | null>(null);
    const [opened, setOpened] = useState(false);
    const [failed, setFailed] = useState(false);

    const load = useCallback(async () => {
        if (document.hidden) {
            return;
        }

        try {
            const res = await fetch(listUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (!res.ok) {
                throw new Error(String(res.status));
            }

            const data = (await res.json()) as Payload;

            setUnread(data.unread);
            setItems(data.items);
            setFailed(false);
        } catch {
            setFailed(true);
        }
    }, [listUrl]);

    const poll = useInterval(load, 30_000);

    useEffect(() => {
        void load();
        poll.start();

        return poll.stop;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [load]);

    const markAll = async () => {
        setUnread(0);
        setItems(
            (cur) =>
                cur?.map((i) => ({
                    ...i,
                    read_at: i.read_at ?? new Date().toISOString(),
                })) ?? cur,
        );

        await fetch(readUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
            },
            credentials: 'same-origin',
        }).catch(() => undefined);
    };

    return (
        <Popover
            width={340}
            position="bottom-end"
            opened={opened}
            onChange={setOpened}
            onOpen={() => void load()}
            shadow="md"
        >
            <Popover.Target>
                <ActionIcon
                    variant="subtle"
                    color="gray"
                    size="lg"
                    onClick={() => setOpened((o) => !o)}
                    aria-label={`Notifikasi${unread ? `, ${unread} belum dibaca` : ''}`}
                >
                    <Indicator
                        label={unread > 99 ? '99+' : unread}
                        disabled={unread === 0}
                        size={16}
                        color="signal"
                        offset={2}
                    >
                        <IconBell size={19} />
                    </Indicator>
                </ActionIcon>
            </Popover.Target>
            <Popover.Dropdown p={0}>
                <div className="flex items-center justify-between border-b border-(--mantine-color-gray-2) px-3 py-2">
                    <Text fw={600} size="sm">
                        Notifikasi
                    </Text>
                    <Button
                        variant="subtle"
                        size="compact-xs"
                        disabled={unread === 0}
                        onClick={() => void markAll()}
                    >
                        Tandai semua terbaca
                    </Button>
                </div>
                <ScrollArea.Autosize mah={380}>
                    {items === null ? (
                        <div className="grid place-items-center py-8">
                            {failed ? (
                                <Text size="sm" c="dimmed">
                                    Gagal memuat notifikasi.
                                </Text>
                            ) : (
                                <Loader size="sm" />
                            )}
                        </div>
                    ) : items.length === 0 ? (
                        <Text size="sm" c="dimmed" ta="center" py="xl">
                            Tidak ada notifikasi.
                        </Text>
                    ) : (
                        <ul className="m-0 list-none p-0">
                            {items.map((n) => (
                                <li
                                    key={n.id}
                                    className="border-b border-(--mantine-color-gray-1) last:border-0"
                                >
                                    <button
                                        type="button"
                                        disabled={!n.url}
                                        onClick={() => {
                                            setOpened(false);
                                            if (n.url) router.visit(n.url);
                                        }}
                                        className={`block w-full px-3 py-2.5 text-left ${n.read_at ? '' : 'bg-(--mantine-color-signal-0)'} ${n.url ? 'hover:bg-(--mantine-color-gray-0)' : 'cursor-default'}`}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <span className="text-[0.8125rem] leading-snug font-semibold">
                                                {n.title}
                                            </span>
                                            <span className="shrink-0 text-[0.6875rem] text-(--mantine-color-dimmed)">
                                                {formatAgo(n.created_at)}
                                            </span>
                                        </div>
                                        {n.body && (
                                            <p className="m-0 mt-0.5 line-clamp-3 text-[0.75rem] text-(--mantine-color-dimmed)">
                                                {n.body}
                                            </p>
                                        )}
                                        {n.url && n.label && (
                                            <span className="mt-1 inline-block text-[0.75rem] font-semibold text-(--mantine-color-signal-7)">
                                                {n.label}
                                            </span>
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </ScrollArea.Autosize>
            </Popover.Dropdown>
        </Popover>
    );
}
