import { IconX } from '@tabler/icons-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { PointerEvent } from 'react';

/** Batas data URL yang diterima ServiceReportRequest (300000), disisakan sedikit. */
const SIGNATURE_MAX_CHARS = 280_000;

type Stroke = [number, number][];

/**
 * Kanvas tanda tangan sentuh (jari/stylus/mouse), tanpa Mantine. Goresan disimpan dalam koordinat relatif sehingga tetap utuh saat
 * ukuran layar berubah. Nilai: PNG data URL transparan (diperkecil ke maks. 560 px lebar), atau null bila kosong.
 */
export function SignaturePad({
    label,
    value,
    onChange,
    height = 200,
    hint = 'Tanda tangan di sini',
}: {
    label: string;
    value: string | null;
    onChange: (value: string | null) => void;
    height?: number;
    hint?: string;
}) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const strokes = useRef<Stroke[]>([]);
    const current = useRef<Stroke | null>(null);
    const base = useRef<HTMLImageElement | null>(null);
    const [inked, setInked] = useState(!!value);

    /** Gambar tanda tangan lama (dari server) lalu semua goresan ke konteks berukuran w x h. */
    const paint = useCallback(
        (
            ctx: CanvasRenderingContext2D,
            w: number,
            h: number,
            scale: number,
        ) => {
            ctx.clearRect(0, 0, w, h);

            if (base.current?.complete) {
                ctx.drawImage(base.current, 0, 0, w, h);
            }

            ctx.lineWidth = 2.6 * scale;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#111827';

            for (const s of [
                ...strokes.current,
                ...(current.current ? [current.current] : []),
            ]) {
                ctx.beginPath();
                s.forEach(([x, y], i) =>
                    i === 0
                        ? ctx.moveTo(x * w, y * h)
                        : ctx.lineTo(x * w, y * h),
                );

                // Satu titik (ketukan) tetap terlihat sebagai noktah.
                if (s.length === 1) {
                    ctx.lineTo(s[0][0] * w + 0.01, s[0][1] * h);
                }

                ctx.stroke();
            }
        },
        [],
    );

    const redraw = useCallback(() => {
        const c = canvas.current;
        const ctx = c?.getContext('2d');

        if (!c || !ctx) {
            return;
        }

        const ratio = window.devicePixelRatio || 1;
        const w = c.clientWidth;
        const h = c.clientHeight;

        if (
            c.width !== Math.round(w * ratio) ||
            c.height !== Math.round(h * ratio)
        ) {
            c.width = Math.round(w * ratio);
            c.height = Math.round(h * ratio);
        }

        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        paint(ctx, w, h, 1);
    }, [paint]);

    useEffect(() => {
        const c = canvas.current;

        if (!c) {
            return;
        }

        if (value && !base.current) {
            const img = new Image();
            img.onload = redraw;
            img.src = value;
            base.current = img;
        }

        redraw();
        const observer = new ResizeObserver(redraw);
        observer.observe(c);

        return () => observer.disconnect();
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    // Dikosongkan dari luar (mis. laporan dimuat ulang tanpa tanda tangan).
    useEffect(() => {
        if (value === null && (strokes.current.length > 0 || base.current)) {
            strokes.current = [];
            base.current = null;
            setInked(false);
            redraw();
        }
    }, [value, redraw]);

    const point = (e: PointerEvent<HTMLCanvasElement>): [number, number] => {
        const b = e.currentTarget.getBoundingClientRect();

        return [(e.clientX - b.left) / b.width, (e.clientY - b.top) / b.height];
    };

    const exportPng = (): string | null => {
        const c = canvas.current;

        if (!c) {
            return null;
        }

        // Ekspor di kanvas terpisah yang lebih kecil: PNG goresan tipis kecil, tetapi layar 3x terlalu besar untuk batas server.
        for (const width of [560, 420, 300]) {
            const w = Math.min(width, c.clientWidth);
            const h = Math.round((w * c.clientHeight) / c.clientWidth);
            const out = document.createElement('canvas');
            out.width = w;
            out.height = h;
            const ctx = out.getContext('2d');

            if (!ctx) {
                return null;
            }

            paint(ctx, w, h, w / c.clientWidth);
            const url = out.toDataURL('image/png');

            if (url.length <= SIGNATURE_MAX_CHARS) {
                return url;
            }
        }

        return null;
    };

    const start = (e: PointerEvent<HTMLCanvasElement>) => {
        if (!e.isPrimary) {
            return;
        }

        e.currentTarget.setPointerCapture(e.pointerId);
        current.current = [point(e)];
        setInked(true);
        redraw();
    };

    const move = (e: PointerEvent<HTMLCanvasElement>) => {
        if (!current.current) {
            return;
        }

        current.current.push(point(e));
        redraw();
    };

    const end = () => {
        if (!current.current) {
            return;
        }

        strokes.current.push(current.current);
        current.current = null;
        redraw();
        onChange(exportPng());
    };

    const clear = () => {
        strokes.current = [];
        current.current = null;
        base.current = null;
        setInked(false);
        redraw();
        onChange(null);
    };

    return (
        <div
            className="m-card"
            style={{ padding: 0, position: 'relative', overflow: 'hidden' }}
        >
            <canvas
                ref={canvas}
                role="img"
                aria-label={label}
                onPointerDown={start}
                onPointerMove={move}
                onPointerUp={end}
                onPointerCancel={end}
                style={{
                    display: 'block',
                    width: '100%',
                    height,
                    touchAction: 'none',
                    cursor: 'crosshair',
                }}
            />
            <div
                aria-hidden
                style={{
                    position: 'absolute',
                    left: 20,
                    right: 20,
                    bottom: 14,
                    borderTop: '1.5px dashed var(--s3)',
                    paddingTop: 6,
                    pointerEvents: 'none',
                }}
                className="m-s"
            >
                {inked ? label : hint}
            </div>
            {inked && (
                <button
                    type="button"
                    onClick={clear}
                    style={{
                        position: 'absolute',
                        top: 10,
                        right: 10,
                        height: 40,
                        padding: '0 14px',
                        borderRadius: 20,
                        background: 'var(--s1)',
                        display: 'flex',
                        alignItems: 'center',
                        gap: 6,
                        fontWeight: 600,
                        fontSize: 14,
                    }}
                >
                    <IconX size={16} /> Hapus
                </button>
            )}
        </div>
    );
}

/** Foto kamera ponsel 5-12 MB dikecilkan (sisi terpanjang 1600 px, JPEG) sebelum diunggah supaya cepat di sinyal lapangan. */
export async function shrinkImage(file: File, max = 1600): Promise<File> {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
        return file;
    }

    try {
        const bmp = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(1, max / Math.max(bmp.width, bmp.height));

        if (scale === 1 && file.size < 1_500_000) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bmp.width * scale);
        canvas.height = Math.round(bmp.height * scale);
        canvas
            .getContext('2d')
            ?.drawImage(bmp, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise<Blob | null>((ok) =>
            canvas.toBlob(ok, 'image/jpeg', 0.85),
        );

        return blob
            ? new File([blob], `${file.name.replace(/\.\w+$/, '')}.jpg`, {
                  type: 'image/jpeg',
              })
            : file;
    } catch {
        return file;
    }
}

/** `YYYY-MM-DD` menurut jam perangkat (bukan UTC). */
export function localDate(d = new Date()): string {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function localTime(d = new Date()): string {
    return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

/** Selisih menit `HH:MM` ke `HH:MM` pada hari yang sama; null bila tidak masuk akal. */
export function minutesBetween(start: string, finish: string): number | null {
    const m = (t: string) => {
        const [h, mm] = t.split(':').map(Number);

        return h * 60 + mm;
    };

    if (!/^\d{2}:\d{2}/.test(start) || !/^\d{2}:\d{2}/.test(finish)) {
        return null;
    }

    const diff = m(finish) - m(start);

    return diff > 0 ? diff : null;
}
