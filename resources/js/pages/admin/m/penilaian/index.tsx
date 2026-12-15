import { Head } from '@inertiajs/react';
import { IconStar } from '@tabler/icons-react';
import {
    Card,
    Chip,
    Empty,
    Header,
    Section,
    mobileLayout,
} from '@/admin/mobile';

type Row = {
    id: number;
    employee: string;
    cycle: string;
    status: 'pending' | 'submitted' | 'acknowledged';
    average: number | null;
    url: string;
};

function List({ rows, mine }: { rows: Row[]; mine?: boolean }) {
    return (
        <div className="m-list">
            {rows.map((r) => (
                <Card key={r.id} href={r.url}>
                    <div className="m-row m-between m-gap10">
                        <div>
                            <div className="m-h3">
                                {mine ? r.cycle : r.employee}
                            </div>
                            <div className="m-xs m-mt4">
                                {mine ? 'Hasil penilaian Anda' : r.cycle}
                            </div>
                        </div>
                        {r.status === 'pending' ? (
                            <Chip tone="amber">Menilai</Chip>
                        ) : (
                            <Chip tone="green">{r.average?.toFixed(1)}</Chip>
                        )}
                    </div>
                </Card>
            ))}
        </div>
    );
}

export default function Penilaian({
    todo,
    mine,
    given,
    home,
}: {
    todo: Row[];
    mine: Row[];
    given: Row[];
    home: string;
}) {
    const empty = todo.length + mine.length + given.length === 0;

    return (
        <>
            <Head title="Penilaian kinerja" />
            <Header title="Penilaian kinerja" back={home} />
            {empty && (
                <Empty
                    icon={IconStar}
                    title="Belum ada penilaian"
                    text="Penilaian muncul di sini saat SDM membuka siklus baru."
                />
            )}
            {todo.length > 0 && (
                <div className="m-mt12">
                    <Section title="Perlu Anda nilai" />
                    <List rows={todo} />
                </div>
            )}
            {mine.length > 0 && (
                <div className="m-mt12">
                    <Section title="Penilaian saya" />
                    <List rows={mine} mine />
                </div>
            )}
            {given.length > 0 && (
                <div className="m-mt12">
                    <Section title="Sudah Anda nilai" />
                    <List rows={given} />
                </div>
            )}
        </>
    );
}

Penilaian.layout = mobileLayout();
