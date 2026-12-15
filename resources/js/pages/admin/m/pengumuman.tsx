import { Head } from '@inertiajs/react';
import { IconSpeakerphone } from '@tabler/icons-react';
import {
    Card,
    Chip,
    Empty,
    Header,
    mobileLayout,
    tglPendek,
} from '@/admin/mobile';

type Item = {
    id: number;
    title: string;
    body: string;
    pinned: boolean;
    at: string;
};

export default function Pengumuman({
    items,
    home,
}: {
    items: Item[];
    home: string;
}) {
    return (
        <>
            <Head title="Pengumuman" />
            <Header title="Pengumuman" back={home} />
            {items.length === 0 ? (
                <Empty
                    icon={IconSpeakerphone}
                    title="Belum ada pengumuman"
                    text="Kabar dari perusahaan muncul di sini."
                />
            ) : (
                <div className="m-list m-mt12">
                    {items.map((a) => (
                        <Card key={a.id}>
                            <div className="m-row m-between m-gap10">
                                <div className="m-h3">{a.title}</div>
                                {a.pinned && <Chip tone="red">Penting</Chip>}
                            </div>
                            <div className="m-xs m-mt4">{tglPendek(a.at)}</div>
                            <div
                                className="m-mt8"
                                style={{
                                    whiteSpace: 'pre-wrap',
                                    fontSize: 15,
                                    lineHeight: 1.5,
                                }}
                            >
                                {a.body}
                            </div>
                        </Card>
                    ))}
                </div>
            )}
        </>
    );
}

Pengumuman.layout = mobileLayout();
