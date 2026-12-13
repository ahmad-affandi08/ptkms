import { Head, router, usePage } from '@inertiajs/react';
import { IconBell, IconChevronLeft } from '@tabler/icons-react';
import { Btn, Card, Empty, IconBtn, mobileLayout } from '@/admin/mobile';
import type { MobileProps } from '@/admin/mobile';

type Item = {
    id: string;
    title: string;
    body: string;
    url: string | null;
    at: string | null;
    unread: boolean;
};

/** "3 jam lalu" dari waktu ISO. */
function ago(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const sec = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat('id-ID', { numeric: 'auto' });

    for (const [unit, size] of [
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ] as const) {
        if (Math.abs(sec) >= size) {
            return rtf.format(Math.round(sec / size), unit);
        }
    }

    return 'baru saja';
}

export default function Notifikasi({
    items,
    read_url,
}: {
    items: Item[];
    read_url: string;
}) {
    const unread = items.filter((i) => i.unread).length;
    const { mobile } = usePage<{ mobile: MobileProps }>().props;
    const back = () =>
        window.history.length > 1
            ? window.history.back()
            : router.visit(mobile.tabs[0]?.url ?? '/');

    return (
        <>
            <Head title="Notifikasi" />
            <div className="m-hdr">
                <div
                    className="m-side"
                    style={{ justifyContent: 'flex-start' }}
                >
                    <IconBtn
                        icon={IconChevronLeft}
                        label="Kembali"
                        onClick={back}
                    />
                </div>
                <div className="m-mid">
                    <div className="m-h3">Notifikasi</div>
                </div>
                <div className="m-side" />
            </div>

            {items.length === 0 ? (
                <Empty
                    icon={IconBell}
                    title="Belum ada notifikasi"
                    text="Kabar penugasan servis dan keputusan pengajuan muncul di sini."
                />
            ) : (
                <>
                    {unread > 0 && (
                        <div className="m-mt8">
                            <Btn
                                small
                                variant="soft"
                                onClick={() =>
                                    router.post(
                                        read_url,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Tandai {unread} notifikasi dibaca
                            </Btn>
                        </div>
                    )}
                    <div className="m-list m-mt12">
                        {items.map((n) => {
                            const body = (
                                <div
                                    className="m-row m-gap10"
                                    style={{ alignItems: 'flex-start' }}
                                >
                                    <span
                                        style={{
                                            width: 9,
                                            height: 9,
                                            borderRadius: 5,
                                            marginTop: 6,
                                            flex: 'none',
                                            background: n.unread
                                                ? 'var(--red)'
                                                : 'transparent',
                                        }}
                                    />
                                    <div className="m-grow">
                                        <div className="m-h3">{n.title}</div>
                                        {n.body && (
                                            <div className="m-s m-mt4">
                                                {n.body}
                                            </div>
                                        )}
                                        <div className="m-xs m-mt6">
                                            {ago(n.at)}
                                        </div>
                                    </div>
                                </div>
                            );

                            return n.url ? (
                                <a key={n.id} href={n.url} className="m-card">
                                    {body}
                                </a>
                            ) : (
                                <Card key={n.id}>{body}</Card>
                            );
                        })}
                    </div>
                </>
            )}
        </>
    );
}

Notifikasi.layout = mobileLayout({ nav: false });
