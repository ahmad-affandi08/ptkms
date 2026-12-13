import { Head, router } from '@inertiajs/react';
import {
    IconAlertCircle,
    IconBed,
    IconCar,
    IconFileTypePdf,
    IconGasStation,
    IconMotorbike,
    IconParking,
    IconReceipt,
    IconToolsKitchen2,
    IconTrain,
} from '@tabler/icons-react';
import { useState } from 'react';
import type { ComponentType } from 'react';
import {
    Btn,
    Card,
    Chip,
    Dock,
    Header,
    Note,
    Photos,
    Section,
    Stages,
    Tile,
    angka,
    mobileLayout,
    rupiah,
} from '@/admin/mobile';
import { ConfirmSheet, compressImage, rentang } from '../ajuan/_parts';
import type { Tone } from '../ajuan/_parts';

type Expense = {
    key: string;
    label: string;
    sub: string | null;
    amount: number;
};
type Receipt = {
    id: number;
    name: string;
    href: string;
    url: string | null;
    destroy_url: string | null;
};

type Props = {
    trip: {
        id: number;
        number: string | null;
        destination: string;
        depart_on: string;
        return_on: string;
        span: number;
        purpose: string;
        status_label: string;
        label: string;
        tone: Tone;
        reject_note: string | null;
        return_note: string | null;
        settlement_label: string | null;
    };
    stage: number | null;
    advance: {
        total: number;
        settled: boolean;
        actual: number | null;
        balance: number | null;
        voucher: string | null;
        approved: boolean;
    };
    expenses: Expense[];
    receipts: Receipt[];
    can: { settle: boolean; cancel: boolean };
    max_receipts: number;
    urls: {
        index: string;
        settlement: string;
        receipts: string;
        cancel: string;
        pdf: string | null;
    };
};

const ICONS: Record<
    string,
    ComponentType<{ size?: number; stroke?: number }>
> = {
    transit: IconTrain,
    local: IconCar,
    rental: IconMotorbike,
    fuel: IconGasStation,
    toll: IconParking,
    other: IconReceipt,
    hotel: IconBed,
    meal: IconToolsKitchen2,
};

export default function DinasShow({
    trip,
    stage,
    advance,
    expenses,
    receipts,
    can,
    max_receipts,
    urls,
}: Props) {
    const [uploading, setUploading] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [removing, setRemoving] = useState<Receipt | null>(null);
    const [cancelling, setCancelling] = useState(false);
    const [busy, setBusy] = useState(false);
    const used =
        advance.settled && advance.actual !== null && advance.total > 0
            ? Math.round((advance.actual / advance.total) * 100)
            : 0;

    const upload = async (files: File[]) => {
        setProblem(null);
        const ready = await Promise.all(files.map((f) => compressImage(f)));
        router.post(
            urls.receipts,
            { files: ready },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setUploading(true),
                onFinish: () => setUploading(false),
                onError: (e) =>
                    setProblem(Object.values(e)[0] ?? 'Gagal mengunggah.'),
            },
        );
    };

    return (
        <>
            <Head title="Perjalanan dinas" />
            <Header
                title="Perjalanan dinas"
                subtitle={trip.number ?? 'Belum bernomor'}
                back={urls.index}
                right={<Chip tone={trip.tone}>{trip.label}</Chip>}
            />
            <Card>
                <div
                    className="m-row m-between m-gap10"
                    style={{ alignItems: 'flex-start' }}
                >
                    <div className="m-grow">
                        <div className="m-h1" style={{ fontSize: 28 }}>
                            {trip.destination}
                        </div>
                        {trip.purpose && (
                            <div className="m-s m-mt4">{trip.purpose}</div>
                        )}
                    </div>
                    <div
                        className="m-col"
                        style={{ textAlign: 'right', flex: 'none' }}
                    >
                        <span className="m-h3">
                            {rentang(trip.depart_on, trip.return_on)}
                        </span>
                        <span className="m-xs">{trip.span} hari</span>
                    </div>
                </div>
                {stage !== null ? (
                    <div className="m-mt16">
                        <Stages
                            labels={[
                                'Diajukan',
                                'Disetujui',
                                'Berjalan',
                                'Pertanggungjawaban',
                            ]}
                            index={stage}
                        />
                    </div>
                ) : (
                    <div className="m-mt12">
                        <Note tone="red" icon={IconAlertCircle}>
                            {trip.status_label}
                            {trip.reject_note ? `: ${trip.reject_note}` : ''}
                        </Note>
                    </div>
                )}
            </Card>
            {trip.return_note && (
                <div className="m-mt12">
                    <Note tone="amber" icon={IconAlertCircle}>
                        Dikembalikan Keuangan: {trip.return_note}
                    </Note>
                </div>
            )}
            <div className="m-mt12">
                <Card>
                    <div className="m-row m-between">
                        <span className="m-s">Uang muka</span>
                        {advance.settled && (
                            <span className="m-xs">Terpakai {used}%</span>
                        )}
                    </div>
                    <div
                        className="m-h1 m-mt4"
                        style={{ fontSize: 34, lineHeight: 1 }}
                    >
                        {rupiah(advance.total)}
                    </div>
                    {advance.settled &&
                    advance.actual !== null &&
                    advance.balance !== null ? (
                        <>
                            <div
                                style={{
                                    height: 9,
                                    borderRadius: 5,
                                    background: '#f6cccd',
                                    marginTop: 12,
                                    overflow: 'hidden',
                                }}
                            >
                                <div
                                    style={{
                                        width: `${Math.min(100, used)}%`,
                                        height: '100%',
                                        borderRadius: 5,
                                        background: 'var(--red)',
                                    }}
                                />
                            </div>
                            <div
                                className="m-row m-between m-mt8"
                                style={{ fontSize: 13.5 }}
                            >
                                <span style={{ color: 'var(--s5)' }}>
                                    Terpakai {rupiah(advance.actual)}
                                </span>
                                <span style={{ fontWeight: 600 }}>
                                    {advance.balance >= 0
                                        ? `Sisa ${rupiah(advance.balance)}`
                                        : `Kurang ${rupiah(-advance.balance)}`}
                                </span>
                            </div>
                        </>
                    ) : (
                        <div className="m-s m-mt8">
                            {advance.voucher
                                ? `Voucher pencairan ${advance.voucher}`
                                : advance.approved
                                  ? 'Menunggu pencairan Keuangan'
                                  : 'Rencana uang muka'}
                        </div>
                    )}
                    {trip.settlement_label && (
                        <div className="m-xs m-mt6">
                            Pertanggungjawaban: {trip.settlement_label}
                        </div>
                    )}
                </Card>
            </div>
            {expenses.length > 0 && (
                <>
                    <Section
                        title={
                            advance.settled
                                ? 'Biaya sebenarnya'
                                : 'Rencana biaya'
                        }
                    />
                    <Card flat>
                        {expenses.map((e) => (
                            <div className="m-line" key={e.key}>
                                <Tile
                                    icon={ICONS[e.key] ?? IconReceipt}
                                    size="sm"
                                />
                                <div className="m-grow">
                                    <div
                                        className="m-h3"
                                        style={{ fontSize: 15 }}
                                    >
                                        {e.label}
                                    </div>
                                    {e.sub && (
                                        <div className="m-xs">{e.sub}</div>
                                    )}
                                </div>
                                <span style={{ fontWeight: 600 }}>
                                    {angka(e.amount)}
                                </span>
                            </div>
                        ))}
                    </Card>
                </>
            )}
            {(receipts.length > 0 || can.settle) && (
                <>
                    <Section title="Foto nota" />
                    <Photos
                        items={receipts.map((r) => ({
                            id: r.id,
                            url: r.url,
                            name: r.name,
                        }))}
                        max={can.settle ? max_receipts : receipts.length}
                        uploading={uploading}
                        onAdd={upload}
                        onRemove={
                            can.settle
                                ? (id) =>
                                      setRemoving(
                                          receipts.find((r) => r.id === id) ??
                                              null,
                                      )
                                : undefined
                        }
                    />
                    {problem && <div className="m-errtext">{problem}</div>}
                </>
            )}
            {receipts.some((r) => r.url === null) && (
                <div className="m-xs m-mt8">
                    Berkas PDF:{' '}
                    {receipts
                        .filter((r) => r.url === null)
                        .map((r) => (
                            <a
                                key={r.id}
                                href={r.href}
                                target="_blank"
                                rel="noopener"
                                style={{
                                    color: 'var(--red)',
                                    fontWeight: 600,
                                    marginRight: 8,
                                }}
                            >
                                {r.name}
                            </a>
                        ))}
                </div>
            )}
            {!can.settle &&
                trip.settlement_label === 'Belum diisi' &&
                advance.approved && (
                    <div className="m-mt12">
                        <Note tone="amber">
                            Pertanggungjawaban bisa diisi setelah tanggal
                            pulang.
                        </Note>
                    </div>
                )}
            <div className="m-col m-gap10 m-mt20">
                {urls.pdf && (
                    <Btn
                        variant="line"
                        icon={IconFileTypePdf}
                        href={urls.pdf}
                        external
                    >
                        Unduh PDF
                    </Btn>
                )}
                {can.cancel && (
                    <Btn variant="soft" onClick={() => setCancelling(true)}>
                        Batalkan perjalanan
                    </Btn>
                )}
            </div>
            {can.settle && (
                <Dock>
                    <Btn href={urls.settlement}>Kirim pertanggungjawaban</Btn>
                </Dock>
            )}
            <ConfirmSheet
                open={removing !== null}
                title="Hapus foto nota?"
                text={
                    removing
                        ? `${removing.name} akan dihapus dari bukti perjalanan ini.`
                        : ''
                }
                action="Ya, hapus"
                busy={busy}
                onClose={() => setRemoving(null)}
                onConfirm={() =>
                    removing?.destroy_url &&
                    router.delete(removing.destroy_url, {
                        preserveScroll: true,
                        onStart: () => setBusy(true),
                        onFinish: () => {
                            setBusy(false);
                            setRemoving(null);
                        },
                    })
                }
            />
            <ConfirmSheet
                open={cancelling}
                title="Batalkan perjalanan?"
                text="Pengajuan dinas yang dibatalkan tidak bisa dibuka kembali. Anda bisa mengajukan lagi di versi lengkap."
                action="Ya, batalkan"
                busy={busy}
                onClose={() => setCancelling(false)}
                onConfirm={() =>
                    router.post(
                        urls.cancel,
                        {},
                        {
                            onStart: () => setBusy(true),
                            onFinish: () => {
                                setBusy(false);
                                setCancelling(false);
                            },
                        },
                    )
                }
            />
        </>
    );
}

DinasShow.layout = mobileLayout({ nav: false, dock: true });
