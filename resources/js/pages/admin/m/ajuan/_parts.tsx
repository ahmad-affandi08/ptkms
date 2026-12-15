import {
    IconCalendar,
    IconCash,
    IconMoon,
    IconPencil,
    IconPlane,
    IconReceipt,
} from '@tabler/icons-react';
import type { ComponentType } from 'react';
import { Btn, Sheet, hariTanggal, tglPendek } from '@/admin/mobile';

export type Tone = 'red' | 'green' | 'amber' | 'blue' | 'gray';
export type Kind =
    | 'leave'
    | 'overtime'
    | 'correction'
    | 'trip'
    | 'claim'
    | 'loan';

type IconType = ComponentType<{ size?: number; stroke?: number }>;

/** Ikon dan warna tile tiap jenis pengajuan (rancangan 06). */
export const KINDS: Record<
    Kind,
    { icon: IconType; tone: Tone; label: string }
> = {
    leave: { icon: IconCalendar, tone: 'red', label: 'Cuti' },
    overtime: { icon: IconMoon, tone: 'blue', label: 'Lembur' },
    correction: { icon: IconPencil, tone: 'gray', label: 'Koreksi' },
    trip: { icon: IconPlane, tone: 'amber', label: 'Dinas' },
    claim: { icon: IconReceipt, tone: 'green', label: 'Klaim' },
    loan: { icon: IconCash, tone: 'blue', label: 'Pinjaman' },
};

/** Angka gaya Indonesia: 2,5. */
export const num = (n: number | string | null | undefined): string =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(
        Number(n) || 0,
    );

/** `22 – 24 Des`, `30 Des – 2 Jan`, atau `Sab 12 Des` untuk satu hari. */
export function rentang(from: string, to?: string | null): string {
    if (!to || to === from) {
        return hariTanggal(from, {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
        });
    }

    const [a, b] = [tglPendek(from), tglPendek(to)];

    // Bulan sama: "22 – 24 Des"
    return a.split(' ')[1] === b.split(' ')[1]
        ? `${a.split(' ')[0]} – ${b}`
        : `${a} – ${b}`;
}

/**
 * Perkecil foto kamera sebelum diunggah: foto ponsel mudah melewati batas 5 MB server. Bila gagal atau tidak lebih kecil, berkas asli dipakai.
 */
export async function compressImage(file: File, maxSide = 1600): Promise<File> {
    if (!file.type.startsWith('image/') || file.size < 800_000) {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(
            1,
            maxSide / Math.max(bitmap.width, bitmap.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        const ctx = canvas.getContext('2d');

        if (!ctx) {
            return file;
        }

        ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();
        const blob = await new Promise<Blob | null>((done) =>
            canvas.toBlob(done, 'image/jpeg', 0.82),
        );

        return blob && blob.size < file.size
            ? new File([blob], `${file.name.replace(/\.\w+$/, '')}.jpg`, {
                  type: 'image/jpeg',
              })
            : file;
    } catch {
        return file;
    }
}

/** Cincin kemajuan: `value` 0..1, isi di tengah. */
export function ProgressRing({
    value,
    size = 76,
    children,
}: {
    value: number;
    size?: number;
    children?: React.ReactNode;
}) {
    const r = (size - 12) / 2;
    const c = 2 * Math.PI * r;
    const v = Math.max(0, Math.min(1, value));

    return (
        <div
            style={{
                position: 'relative',
                width: size,
                height: size,
                flex: 'none',
            }}
        >
            <svg
                width={size}
                height={size}
                viewBox={`0 0 ${size} ${size}`}
                fill="none"
                aria-hidden
            >
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={r}
                    stroke="#f6cccd"
                    strokeWidth="9"
                />
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={r}
                    stroke="#b83336"
                    strokeWidth="9"
                    strokeLinecap="round"
                    strokeDasharray={`${c * v} ${c}`}
                    transform={`rotate(-90 ${size / 2} ${size / 2})`}
                />
            </svg>
            <div
                className="m-col m-center"
                style={{
                    position: 'absolute',
                    inset: 0,
                    justifyContent: 'center',
                }}
            >
                {children}
            </div>
        </div>
    );
}

/** Tautan ke form lengkap di versi desktop (muat ulang penuh supaya kerangka desktop bersih). */
export function DesktopLink({
    href,
    children,
}: {
    href: string;
    children: React.ReactNode;
}) {
    return (
        <a className="m-btn m-line m-sm" href={href}>
            {children}
        </a>
    );
}

/** Lembar konfirmasi untuk aksi yang tidak bisa diulang (batalkan, hapus bukti). */
export function ConfirmSheet({
    open,
    title,
    text,
    action,
    busy,
    onConfirm,
    onClose,
}: {
    open: boolean;
    title: string;
    text: string;
    action: string;
    busy?: boolean;
    onConfirm: () => void;
    onClose: () => void;
}) {
    return (
        <Sheet open={open} onClose={onClose} title={title}>
            <p className="m-s" style={{ marginBottom: 16 }}>
                {text}
            </p>
            <div className="m-col m-gap10">
                <Btn onClick={onConfirm} loading={busy}>
                    {action}
                </Btn>
                <Btn variant="line" onClick={onClose}>
                    Kembali
                </Btn>
            </div>
        </Sheet>
    );
}
