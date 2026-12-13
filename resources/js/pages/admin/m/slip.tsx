import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    IconChevronLeft,
    IconDownload,
    IconEye,
    IconEyeOff,
    IconReceipt,
} from '@tabler/icons-react';
import { useState } from 'react';
import {
    angka,
    Btn,
    Card,
    Dock,
    Empty,
    hariTanggal,
    IconBtn,
    mobileLayout,
    rupiah,
} from '@/admin/mobile';
import type { MobileProps } from '@/admin/mobile';

type Line = { label: string; amount: number };
type Slip = {
    id: number;
    period: string;
    run_status: string;
    paid_on: string | null;
    employee_no: string | null;
    job_title: string | null;
    department: string | null;
    workdays: number | null;
    absent_days: number | null;
    earnings: Line[];
    deductions: Line[];
    total_earnings: number;
    total_deductions: number;
    rounding: number;
    net_pay: number;
    net_words: string | null;
    pdf: string;
};
type Month = { id: number; label: string; url: string; active: boolean };

const KEY = 'kms-m-hide-pay';

function usePrivacy() {
    const [hidden, setHidden] = useState(() => {
        try {
            return localStorage.getItem(KEY) === '1';
        } catch {
            return false;
        }
    });

    return [
        hidden,
        (v: boolean) => {
            setHidden(v);

            try {
                localStorage.setItem(KEY, v ? '1' : '0');
            } catch {
                /* penyimpanan dinonaktifkan: pilihan hanya berlaku di layar ini */
            }
        },
    ] as const;
}

function Rows({
    title,
    lines,
    total,
    mask,
}: {
    title: string;
    lines: Line[];
    total?: number;
    mask: (n: number) => string;
}) {
    return (
        <Card className="m-mt12">
            <div className="m-h3" style={{ marginBottom: 2 }}>
                {title}
            </div>
            {lines.length === 0 && <div className="m-s">Tidak ada.</div>}
            {lines.map((l) => (
                <div key={l.label} className="m-kv">
                    <span>{l.label}</span>
                    <span>{mask(l.amount)}</span>
                </div>
            ))}
            {total !== undefined && (
                <div className="m-kv m-total">
                    <span style={{ fontWeight: 600 }}>Total</span>
                    <span>{mask(total)}</span>
                </div>
            )}
        </Card>
    );
}

export default function Slip({
    slip,
    months,
}: {
    slip: Slip | null;
    months: Month[];
}) {
    const [hidden, setHidden] = usePrivacy();
    const mask = (n: number) => (hidden ? '••••••' : angka(n));
    const { mobile } = usePage<{ mobile: MobileProps }>().props;
    const back = () =>
        window.history.length > 1
            ? window.history.back()
            : router.visit(mobile.tabs[0]?.url ?? '/');

    return (
        <>
            <Head title="Slip gaji" />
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
                    <div className="m-h3">Slip gaji</div>
                </div>
                <div className="m-side">
                    {slip && (
                        <IconBtn
                            icon={IconDownload}
                            label="Unduh PDF"
                            href={slip.pdf}
                        />
                    )}
                </div>
            </div>

            {!slip ? (
                <Empty
                    icon={IconReceipt}
                    title="Belum ada slip gaji"
                    text="Slip muncul di sini setelah penggajian periodenya disetujui."
                />
            ) : (
                <>
                    <div
                        className="m-row m-gap8"
                        style={{
                            overflowX: 'auto',
                            margin: '0 -20px',
                            padding: '4px 20px',
                        }}
                    >
                        {months.map((m) => (
                            <Link
                                key={m.id}
                                href={m.url}
                                className={`m-chip m-lg ${m.active ? '' : ''}`}
                                style={
                                    m.active
                                        ? {
                                              background: 'var(--ink)',
                                              color: '#fff',
                                          }
                                        : undefined
                                }
                                preserveScroll
                            >
                                {m.label}
                            </Link>
                        ))}
                    </div>

                    <div className="m-hero m-dark m-mt16">
                        <div className="m-row m-between">
                            <span style={{ fontSize: 14.5, opacity: 0.75 }}>
                                Gaji bersih {slip.period}
                            </span>
                            <span
                                className="m-chip"
                                style={{
                                    background: 'rgba(126,226,168,.18)',
                                    color: '#8ee9b5',
                                }}
                            >
                                {slip.run_status === 'paid' && slip.paid_on
                                    ? `Dibayar ${hariTanggal(slip.paid_on, { day: 'numeric', month: 'short' })}`
                                    : 'Disetujui'}
                            </span>
                        </div>
                        <div className="m-row m-gap10 m-mt8">
                            <div
                                className="m-num"
                                style={{
                                    fontSize: 42,
                                    lineHeight: 1.05,
                                    letterSpacing: -0.5,
                                }}
                            >
                                {hidden ? 'Rp ••••••••' : rupiah(slip.net_pay)}
                            </div>
                            <button
                                type="button"
                                onClick={() => setHidden(!hidden)}
                                aria-label={
                                    hidden
                                        ? 'Tampilkan angka'
                                        : 'Sembunyikan angka'
                                }
                                style={{ opacity: 0.7, color: '#fff' }}
                            >
                                {hidden ? (
                                    <IconEyeOff size={22} />
                                ) : (
                                    <IconEye size={22} />
                                )}
                            </button>
                        </div>
                        {slip.total_earnings > 0 && (
                            <>
                                <div
                                    style={{
                                        display: 'flex',
                                        height: 8,
                                        borderRadius: 4,
                                        overflow: 'hidden',
                                        marginTop: 16,
                                        gap: 3,
                                    }}
                                >
                                    <div
                                        style={{
                                            flex: Math.max(
                                                slip.total_earnings -
                                                    slip.total_deductions,
                                                0,
                                            ),
                                            background: '#e05a5d',
                                            borderRadius: 4,
                                        }}
                                    />
                                    {slip.total_deductions > 0 && (
                                        <div
                                            style={{
                                                flex: slip.total_deductions,
                                                background: '#7a746f',
                                                borderRadius: 4,
                                            }}
                                        />
                                    )}
                                </div>
                                <div
                                    className="m-row m-between m-mt8"
                                    style={{ fontSize: 13, opacity: 0.8 }}
                                >
                                    <span>
                                        Pendapatan {mask(slip.total_earnings)}
                                    </span>
                                    <span>
                                        Potongan {mask(slip.total_deductions)}
                                    </span>
                                </div>
                            </>
                        )}
                    </div>

                    <Rows
                        title="Pendapatan"
                        lines={slip.earnings}
                        total={slip.total_earnings}
                        mask={mask}
                    />
                    <Rows
                        title="Potongan"
                        lines={slip.deductions}
                        total={
                            slip.deductions.length > 1
                                ? slip.total_deductions
                                : undefined
                        }
                        mask={mask}
                    />
                    {Math.abs(slip.rounding) > 0.004 && (
                        <div
                            className="m-s m-mt8"
                            style={{ textAlign: 'center' }}
                        >
                            Pembulatan {mask(slip.rounding)}
                        </div>
                    )}
                    {(slip.workdays !== null || slip.absent_days) && (
                        <div
                            className="m-s m-mt12"
                            style={{ textAlign: 'center' }}
                        >
                            {slip.workdays !== null &&
                                `${slip.workdays} hari kerja`}
                            {slip.absent_days
                                ? ` · ${slip.absent_days} hari tidak hadir`
                                : ''}
                        </div>
                    )}
                    {slip.net_words && !hidden && (
                        <div
                            className="m-xs m-mt8"
                            style={{ textAlign: 'center' }}
                        >
                            {slip.net_words}
                        </div>
                    )}
                </>
            )}

            {slip && (
                <Dock>
                    <Btn href={slip.pdf} external icon={IconDownload}>
                        Unduh slip PDF
                    </Btn>
                </Dock>
            )}
        </>
    );
}

Slip.layout = mobileLayout({ nav: false, dock: true });
