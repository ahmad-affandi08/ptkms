import { Head } from '@inertiajs/react';
import { Card, Chip, Header, mobileLayout, tglPendek } from '@/admin/mobile';

type Day = {
    date: string;
    today: boolean;
    state: 'work' | 'off' | 'holiday';
    label: string | null;
    shift: string | null;
    hours: string | null;
    assigned: boolean;
};

export default function Jadwal({ days, home }: { days: Day[]; home: string }) {
    return (
        <>
            <Head title="Jadwal kerja" />
            <Header
                title="Jadwal kerja"
                subtitle="14 hari ke depan"
                back={home}
            />
            <div className="m-list m-mt12">
                {days.map((d) => (
                    <Card key={d.date} flat={d.state !== 'work'}>
                        <div className="m-row m-between m-gap10">
                            <div>
                                <div className="m-h3">
                                    {new Date(
                                        `${d.date}T00:00:00`,
                                    ).toLocaleDateString('id-ID', {
                                        weekday: 'long',
                                    })}
                                    {d.today ? ' · hari ini' : ''}
                                </div>
                                <div className="m-xs">{tglPendek(d.date)}</div>
                            </div>
                            <div style={{ textAlign: 'right' }}>
                                {d.state === 'work' ? (
                                    <>
                                        <div style={{ fontWeight: 600 }}>
                                            {d.hours}
                                        </div>
                                        <div className="m-xs">
                                            {d.shift}
                                            {d.assigned ? ' · shift' : ''}
                                        </div>
                                    </>
                                ) : (
                                    <Chip
                                        tone={
                                            d.state === 'holiday'
                                                ? 'amber'
                                                : 'gray'
                                        }
                                    >
                                        {d.state === 'holiday'
                                            ? (d.label ?? 'Libur')
                                            : 'Libur'}
                                    </Chip>
                                )}
                            </div>
                        </div>
                    </Card>
                ))}
            </div>
        </>
    );
}

Jadwal.layout = mobileLayout();
