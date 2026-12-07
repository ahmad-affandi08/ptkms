import { Input } from '@mantine/core';
import type { PointerEvent } from 'react';
import { useEffect, useRef } from 'react';

/** Kanvas tanda tangan (jari/stylus/mouse). Nilai: PNG data URL, atau null bila kosong. */
export function SignaturePad({
    label,
    value,
    onChange,
    error,
    disabled,
}: {
    label: string;
    value: string | null | undefined;
    onChange: (value: string | null) => void;
    error?: string;
    disabled?: boolean;
}) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const drawing = useRef(false);

    // Kanvas hanya menggambar nilai awal sekali; setelah itu sumber kebenarannya goresan pengguna.
    useEffect(() => {
        const c = canvas.current;
        const ctx = c?.getContext('2d');

        if (!c || !ctx) return;

        const ratio = window.devicePixelRatio || 1;
        c.width = c.offsetWidth * ratio;
        c.height = c.offsetHeight * ratio;
        ctx.scale(ratio, ratio);
        ctx.lineWidth = 2;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#111827';

        if (value) {
            const img = new Image();
            img.onload = () =>
                ctx.drawImage(img, 0, 0, c.offsetWidth, c.offsetHeight);
            img.src = value;
        }
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    const point = (e: PointerEvent<HTMLCanvasElement>): [number, number] => {
        const b = e.currentTarget.getBoundingClientRect();

        return [e.clientX - b.left, e.clientY - b.top];
    };

    const start = (e: PointerEvent<HTMLCanvasElement>) => {
        const ctx = e.currentTarget.getContext('2d');

        if (!ctx || disabled) return;

        e.currentTarget.setPointerCapture(e.pointerId);
        drawing.current = true;
        const [x, y] = point(e);
        ctx.beginPath();
        ctx.moveTo(x, y);
        ctx.lineTo(x + 0.01, y);
        ctx.stroke();
    };

    const move = (e: PointerEvent<HTMLCanvasElement>) => {
        const ctx = e.currentTarget.getContext('2d');

        if (!drawing.current || !ctx) return;

        const [x, y] = point(e);
        ctx.lineTo(x, y);
        ctx.stroke();
    };

    const end = () => {
        if (!drawing.current || !canvas.current) return;

        drawing.current = false;
        onChange(canvas.current.toDataURL('image/png'));
    };

    const clear = () => {
        const c = canvas.current;

        c?.getContext('2d')?.clearRect(0, 0, c.width, c.height);
        onChange(null);
    };

    return (
        <Input.Wrapper label={label} error={error}>
            <canvas
                ref={canvas}
                aria-label={label}
                onPointerDown={start}
                onPointerMove={move}
                onPointerUp={end}
                onPointerCancel={end}
                className={`mt-1 block h-[140px] w-full touch-none rounded-md border border-dashed border-stone-400 bg-white ${disabled ? '' : 'cursor-crosshair'}`}
            />
            {!disabled && (
                <button
                    type="button"
                    onClick={clear}
                    className="mt-1 cursor-pointer border-0 bg-transparent p-0 text-sm text-stone-500 underline"
                >
                    Hapus tanda tangan
                </button>
            )}
        </Input.Wrapper>
    );
}
