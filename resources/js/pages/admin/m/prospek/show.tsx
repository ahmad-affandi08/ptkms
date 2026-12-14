import { Head, router, useForm } from '@inertiajs/react';
import {
    IconArrowsExchange,
    IconBrandWhatsapp,
    IconCheck,
    IconPhone,
    IconPlus,
} from '@tabler/icons-react';
import { useState } from 'react';
import { waLink } from '@/admin/help/rich';
import {
    Btn,
    Card,
    Chip,
    DateField,
    Header,
    Section,
    SelectField,
    Sheet,
    Stages,
    TextArea,
    TextField,
    mobileLayout,
    rupiah,
    tglPendek,
} from '@/admin/mobile';

type Contact = { name: string; position: string | null; phone: string };
type Activity = {
    id: number;
    type: string;
    summary: string;
    date: string;
    user: string | null;
    next_follow_up: string | null;
    done: boolean;
    done_url: string | null;
};
type ActivityForm = {
    url: string;
    customer_id: number;
    now: string;
    today: string;
    types: Record<string, string>;
};

const RUNNING = ['lead', 'qualified', 'proposal', 'negotiation'];

/** `0812-...` menjadi `62812...` supaya bisa dibuka WhatsApp. */
const waNumber = (phone: string) =>
    phone.replace(/\D/g, '').replace(/^0/, '62');

function StageSheet({
    url,
    stages,
    current,
    onClose,
}: {
    url: string;
    stages: Record<string, string>;
    current: string;
    onClose: () => void;
}) {
    const form = useForm({ stage: '', lost_reason: '' });

    return (
        <Sheet open onClose={onClose} title="Ubah tahap">
            <form
                className="m-col m-gap12"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(url, {
                        preserveScroll: true,
                        onSuccess: onClose,
                    });
                }}
            >
                <SelectField
                    label="Tahap baru"
                    value={form.data.stage}
                    onChange={(v) => form.setData('stage', v)}
                    options={Object.entries(stages)
                        .filter(([key]) => key !== current)
                        .map(([value, label]) => ({ value, label }))}
                    placeholder="Pilih tahap"
                    error={form.errors.stage}
                />
                {form.data.stage === 'lost' && (
                    <TextField
                        label="Alasan kalah"
                        value={form.data.lost_reason}
                        onChange={(v) => form.setData('lost_reason', v)}
                        error={form.errors.lost_reason}
                        maxLength={255}
                    />
                )}
                <Btn type="submit" icon={IconCheck} loading={form.processing}>
                    Simpan
                </Btn>
            </form>
        </Sheet>
    );
}

function ActivitySheet({
    config,
    onClose,
}: {
    config: ActivityForm;
    onClose: () => void;
}) {
    const form = useForm({
        customer_id: config.customer_id,
        happened_at: config.now,
        type: 'visit',
        summary: '',
        next_follow_up: '',
    });

    return (
        <Sheet open onClose={onClose} title="Catat aktivitas">
            <form
                className="m-col m-gap12"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(config.url, {
                        preserveScroll: true,
                        onSuccess: onClose,
                    });
                }}
            >
                <SelectField
                    label="Jenis"
                    value={form.data.type}
                    onChange={(v) => form.setData('type', v)}
                    options={Object.entries(config.types).map(
                        ([value, label]) => ({ value, label }),
                    )}
                    error={form.errors.type}
                />
                <TextArea
                    label="Hasilnya"
                    value={form.data.summary}
                    onChange={(v) => form.setData('summary', v)}
                    error={form.errors.summary}
                    maxLength={255}
                />
                <DateField
                    label="Tindak lanjut berikutnya (boleh kosong)"
                    value={form.data.next_follow_up}
                    onChange={(v) => form.setData('next_follow_up', v)}
                    min={config.today}
                    error={form.errors.next_follow_up}
                />
                <Btn type="submit" icon={IconCheck} loading={form.processing}>
                    Simpan
                </Btn>
            </form>
        </Sheet>
    );
}

export default function ProspekShow({
    opportunity: o,
    stages,
    contacts,
    activities,
    activity_form,
    stage_url,
    back_url,
}: {
    opportunity: {
        title: string;
        stage: string;
        amount: number;
        expected_close: string | null;
        source: string | null;
        lost_reason: string | null;
        owner: string | null;
        customer: string;
        open: boolean;
    };
    stages: Record<string, string>;
    contacts: Contact[];
    activities: Activity[];
    activity_form: ActivityForm | null;
    stage_url: string | null;
    back_url: string;
}) {
    const [sheet, setSheet] = useState<'stage' | 'activity' | null>(null);
    const close = () => setSheet(null);
    const rows: [string, string | null][] = [
        ['Perkiraan nilai', rupiah(o.amount)],
        [
            'Target',
            o.expected_close ? tglPendek(o.expected_close) : 'Belum ditentukan',
        ],
        ['Sumber', o.source],
        ['Penanggung jawab', o.owner],
        ['Alasan kalah', o.lost_reason],
    ];

    return (
        <>
            <Head title={o.customer} />
            <Header title={o.customer} subtitle={o.title} back={back_url} />

            <Card className="m-mt16">
                {o.open ? (
                    <Stages
                        labels={RUNNING.map((k) => stages[k])}
                        index={RUNNING.indexOf(o.stage)}
                    />
                ) : (
                    <Chip tone={o.stage === 'won' ? 'green' : 'red'} large>
                        {stages[o.stage]}
                    </Chip>
                )}
                <div className="m-hr" />
                {rows.map(
                    ([label, value]) =>
                        value && (
                            <div key={label} className="m-kv">
                                <span>{label}</span>
                                <span>{value}</span>
                            </div>
                        ),
                )}
                {stage_url && (
                    <Btn
                        variant="soft"
                        icon={IconArrowsExchange}
                        onClick={() => setSheet('stage')}
                        className="m-mt12"
                    >
                        Ubah tahap
                    </Btn>
                )}
            </Card>

            {contacts.length > 0 && (
                <Section title="Kontak">
                    <Card flat>
                        {contacts.map((c) => (
                            <div
                                key={`${c.name}-${c.phone}`}
                                className="m-line"
                            >
                                <div className="m-grow">
                                    <div className="m-h3 m-trunc">{c.name}</div>
                                    <div className="m-s m-trunc">
                                        {c.position ? `${c.position} · ` : ''}
                                        {c.phone}
                                    </div>
                                </div>
                                <a
                                    className="m-iconbtn"
                                    href={`tel:${c.phone}`}
                                    aria-label={`Telepon ${c.name}`}
                                >
                                    <IconPhone size={21} />
                                </a>
                                <a
                                    className="m-iconbtn"
                                    href={waLink(waNumber(c.phone), '')}
                                    target="_blank"
                                    rel="noopener"
                                    aria-label={`WhatsApp ${c.name}`}
                                >
                                    <IconBrandWhatsapp size={21} />
                                </a>
                            </div>
                        ))}
                    </Card>
                </Section>
            )}

            <Section title="Aktivitas">
                {activity_form && (
                    <Btn icon={IconPlus} onClick={() => setSheet('activity')}>
                        Catat kunjungan / telepon
                    </Btn>
                )}
                {activities.length === 0 ? (
                    <div className="m-s m-mt12">Belum ada aktivitas.</div>
                ) : (
                    <div className="m-col m-gap10 m-mt12">
                        {activities.map((a) => (
                            <Card key={a.id}>
                                <div className="m-xs">
                                    {a.type} · {tglPendek(a.date)}
                                    {a.user && ` · ${a.user}`}
                                </div>
                                <div className="m-mt4">{a.summary}</div>
                                {a.next_follow_up && (
                                    <div className="m-xs m-mt6">
                                        Tindak lanjut{' '}
                                        {tglPendek(a.next_follow_up)}
                                        {a.done && ' (selesai)'}
                                    </div>
                                )}
                                {a.done_url && (
                                    <Btn
                                        small
                                        variant="soft"
                                        className="m-mt12"
                                        onClick={() =>
                                            router.post(
                                                a.done_url as string,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Tandai selesai
                                    </Btn>
                                )}
                            </Card>
                        ))}
                    </div>
                )}
            </Section>

            {sheet === 'stage' && stage_url && (
                <StageSheet
                    url={stage_url}
                    stages={stages}
                    current={o.stage}
                    onClose={close}
                />
            )}
            {sheet === 'activity' && activity_form && (
                <ActivitySheet config={activity_form} onClose={close} />
            )}
        </>
    );
}

ProspekShow.layout = mobileLayout({ nav: false });
