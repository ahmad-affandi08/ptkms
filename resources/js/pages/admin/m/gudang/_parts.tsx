import { Link } from '@inertiajs/react';
import {
    IconChevronRight,
    IconExternalLink,
    IconScan,
    IconX,
} from '@tabler/icons-react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import { Btn, Note, Sheet, Tile, tglPendek } from '@/admin/mobile';

type IconType = ComponentType<{ size?: number; stroke?: number }>;
type Tone = 'red' | 'green' | 'amber' | 'blue' | 'gray';

/** Jumlah gaya Indonesia (maksimal dua desimal): 12, 2,5. */
export const qty = (n: number | string | null | undefined): string =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(
        Number(n) || 0,
    );

/** `14 Des, 09:30` dari `YYYY-MM-DD HH:mm:ss`. */
export const tglJam = (iso: string): string =>
    `${tglPendek(iso)}, ${iso.slice(11, 16)}`;

/** Tautan ke tampilan lengkap (desktop) untuk bagian yang tidak dikerjakan di ponsel. Pindah di tab yang sama. */
export function DesktopLink({
    href,
    children = 'Buka di tampilan lengkap',
}: {
    href: string;
    children?: ReactNode;
}) {
    return (
        <div className="m-row" style={{ justifyContent: 'center' }}>
            <Btn
                small
                auto
                variant="ghost"
                icon={IconExternalLink}
                href={href}
                external
                sameTab
            >
                {children}
            </Btn>
        </div>
    );
}

/** Pintu besar di Beranda Gudang: ikon, judul, keterangan, dan angka yang mudah diketuk dengan sarung tangan. */
export function Door({
    href,
    icon,
    tone,
    title,
    text,
    count,
    countTone,
}: {
    href: string;
    icon: IconType;
    tone: Tone;
    title: string;
    text: string;
    count: number;
    countTone?: Tone;
}) {
    return (
        <Link
            href={href}
            className="m-card m-row m-gap14"
            style={{ display: 'flex', alignItems: 'center', minHeight: 104 }}
        >
            <Tile icon={icon} tone={tone} large />
            <div className="m-grow">
                <div className="m-h2">{title}</div>
                <div className="m-s m-mt4">{text}</div>
            </div>
            <div className="m-row m-gap6" style={{ flex: 'none' }}>
                <span
                    className="m-num"
                    style={{
                        fontSize: 38,
                        lineHeight: 1,
                        color:
                            count > 0 && countTone === 'red'
                                ? 'var(--red)'
                                : 'var(--ink)',
                    }}
                >
                    {count}
                </span>
                <IconChevronRight size={22} color="var(--s4)" />
            </div>
        </Link>
    );
}

/** Daftar nomor seri satu per baris dengan tombol hapus yang lebar. `onRemove` kosong = hanya baca. */
export function SerialList({
    serials,
    onRemove,
}: {
    serials: string[];
    onRemove?: (index: number) => void;
}) {
    if (serials.length === 0) {
        return null;
    }

    return (
        <div className="m-card m-flat">
            {serials.map((s, i) => (
                <div
                    className="m-line"
                    key={`${s}-${i}`}
                    style={{ padding: onRemove ? '4px 0' : '10px 0' }}
                >
                    <span className="m-xs" style={{ width: 24 }}>
                        {i + 1}
                    </span>
                    <div
                        className="m-grow"
                        style={{ fontWeight: 600, overflowWrap: 'anywhere' }}
                    >
                        {s}
                    </div>
                    {onRemove && (
                        <button
                            type="button"
                            className="m-iconbtn"
                            style={{
                                boxShadow: 'none',
                                background: 'var(--s1)',
                            }}
                            aria-label={`Hapus nomor seri ${s}`}
                            onClick={() => onRemove(i)}
                        >
                            <IconX size={19} />
                        </button>
                    )}
                </div>
            ))}
        </div>
    );
}

type Detector = {
    detect: (src: HTMLVideoElement) => Promise<{ rawValue: string }[]>;
};
type DetectorCtor = new () => Detector;

const detectorCtor = (): DetectorCtor | null =>
    typeof window !== 'undefined' && 'BarcodeDetector' in window
        ? (window as unknown as { BarcodeDetector: DetectorCtor })
              .BarcodeDetector
        : null;

function Scanner({
    open,
    onClose,
    onResult,
}: {
    open: boolean;
    onClose: () => void;
    onResult: (value: string) => void;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const done = useRef(onResult);
    done.current = onResult;
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const Detector = detectorCtor();

        if (!open || !Detector) {
            return;
        }

        let stopped = false;
        let timer = 0;
        let stream: MediaStream | null = null;
        setError(null);

        const start = async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false,
                });
                const el = video.current;

                if (stopped || !el) {
                    stream.getTracks().forEach((t) => t.stop());

                    return;
                }

                el.srcObject = stream;
                await el.play();
                const detector = new Detector();
                const tick = async () => {
                    if (stopped) {
                        return;
                    }

                    try {
                        const value = (await detector.detect(el))[0]?.rawValue;

                        if (value) {
                            done.current(value);

                            return;
                        }
                    } catch {
                        // Bingkai belum siap; coba lagi.
                    }

                    timer = window.setTimeout(() => void tick(), 250);
                };
                void tick();
            } catch {
                setError(
                    'Kamera tidak bisa dibuka. Izinkan akses kamera di peramban, atau ketik manual.',
                );
            }
        };
        void start();

        return () => {
            stopped = true;
            window.clearTimeout(timer);
            stream?.getTracks().forEach((t) => t.stop());
        };
    }, [open]);

    return (
        <Sheet open={open} onClose={onClose} title="Pindai kode">
            {error ? (
                <Note tone="red">{error}</Note>
            ) : (
                <>
                    <video
                        ref={video}
                        muted
                        playsInline
                        style={{
                            width: '100%',
                            aspectRatio: '4 / 3',
                            objectFit: 'cover',
                            borderRadius: 22,
                            background: '#14110f',
                        }}
                    />
                    <div className="m-s m-mt10" style={{ textAlign: 'center' }}>
                        Arahkan kamera ke barcode atau QR.
                    </div>
                </>
            )}
            <div className="m-mt16">
                <Btn variant="line" onClick={onClose}>
                    Tutup
                </Btn>
            </div>
        </Sheet>
    );
}

/** Tombol "Pindai": hanya muncul bila peramban punya `BarcodeDetector`; hasilnya diberikan ke `onScan`. */
export function ScanButton({
    onScan,
    block,
}: {
    onScan: (value: string) => void;
    block?: boolean;
}) {
    const [supported, setSupported] = useState(false);
    const [open, setOpen] = useState(false);

    useEffect(() => setSupported(detectorCtor() !== null), []);

    if (!supported) {
        return null;
    }

    return (
        <>
            {block ? (
                <Btn
                    variant="line"
                    icon={IconScan}
                    onClick={() => setOpen(true)}
                >
                    Pindai
                </Btn>
            ) : (
                <button
                    type="button"
                    className="m-iconbtn"
                    style={{ width: 52, height: 52 }}
                    aria-label="Pindai barcode atau QR"
                    onClick={() => setOpen(true)}
                >
                    <IconScan size={26} stroke={1.8} />
                </button>
            )}
            <Scanner
                open={open}
                onClose={() => setOpen(false)}
                onResult={(v) => {
                    setOpen(false);
                    onScan(v);
                }}
            />
        </>
    );
}
