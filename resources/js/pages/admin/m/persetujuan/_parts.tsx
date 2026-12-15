import {
    IconCalendar,
    IconCash,
    IconFileText,
    IconMoon,
    IconPencil,
    IconPlane,
    IconReceipt,
    IconShoppingCart,
    IconSignature,
    IconWallet,
} from '@tabler/icons-react';
import type { ComponentType } from 'react';
import { Btn, Sheet, TextArea } from '@/admin/mobile';

export type Tone = 'red' | 'green' | 'amber' | 'blue' | 'gray';
export type Kind =
    | 'leave'
    | 'overtime'
    | 'correction'
    | 'claim'
    | 'loan'
    | 'trip'
    | 'settlement'
    | 'quotation'
    | 'order'
    | 'payment'
    | 'voucher'
    | 'sign';

type IconType = ComponentType<{ size?: number; stroke?: number }>;

/** Ikon dan warna tile tiap jenis. */
export const KINDS: Record<
    Kind,
    { icon: IconType; tone: Tone; label: string }
> = {
    leave: { icon: IconCalendar, tone: 'red', label: 'Cuti' },
    overtime: { icon: IconMoon, tone: 'blue', label: 'Lembur' },
    correction: { icon: IconPencil, tone: 'gray', label: 'Koreksi absensi' },
    claim: { icon: IconReceipt, tone: 'green', label: 'Klaim biaya' },
    loan: { icon: IconCash, tone: 'green', label: 'Pinjaman karyawan' },
    trip: { icon: IconPlane, tone: 'amber', label: 'Perjalanan dinas' },
    settlement: {
        icon: IconReceipt,
        tone: 'amber',
        label: 'Pertanggungjawaban dinas',
    },
    quotation: { icon: IconFileText, tone: 'blue', label: 'Penawaran' },
    order: {
        icon: IconShoppingCart,
        tone: 'blue',
        label: 'Pesanan pembelian',
    },
    payment: { icon: IconCash, tone: 'green', label: 'Pembayaran pemasok' },
    voucher: { icon: IconWallet, tone: 'green', label: 'Voucher' },
    sign: { icon: IconSignature, tone: 'gray', label: 'Tanda tangan voucher' },
};

/** Baris segmen filter yang bisa digeser mendatar (jumlah segmen tergantung hak pengguna). */
export function FilterBar<T extends string>({
    options,
    value,
    onChange,
}: {
    options: { value: T; label: string; count: number }[];
    value: T;
    onChange: (v: T) => void;
}) {
    return (
        <div
            role="tablist"
            style={{
                display: 'flex',
                gap: 8,
                overflowX: 'auto',
                margin: '0 -16px',
                padding: '0 16px 2px',
                scrollbarWidth: 'none',
            }}
        >
            {options.map((o) => {
                const on = o.value === value;

                return (
                    <button
                        key={o.value}
                        type="button"
                        role="tab"
                        aria-selected={on}
                        onClick={() => onChange(o.value)}
                        style={{
                            flex: 'none',
                            height: 40,
                            padding: '0 14px',
                            borderRadius: 20,
                            fontSize: 14,
                            fontWeight: 600,
                            whiteSpace: 'nowrap',
                            background: on ? 'var(--ink)' : '#fff',
                            color: on ? '#fff' : 'var(--s6)',
                            boxShadow: on
                                ? 'none'
                                : 'inset 0 0 0 1.5px var(--s3)',
                        }}
                    >
                        {o.label}
                        <span style={{ marginLeft: 6, opacity: 0.7 }}>
                            {o.count}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

/** Lembar konfirmasi singkat sebelum menyetujui hal yang berdampak uang. */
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

/** Lembar tolak / kembalikan: catatan wajib, galat validasi server ditampilkan di bawah isian. */
export function RejectSheet({
    open,
    title,
    label,
    action,
    max,
    value,
    error,
    busy,
    onChange,
    onConfirm,
    onClose,
}: {
    open: boolean;
    title: string;
    label: string;
    action: string;
    max: number;
    value: string;
    error?: string;
    busy?: boolean;
    onChange: (v: string) => void;
    onConfirm: () => void;
    onClose: () => void;
}) {
    return (
        <Sheet open={open} onClose={onClose} title={title}>
            <TextArea
                label={label}
                value={value}
                onChange={onChange}
                rows={4}
                maxLength={max}
                error={error}
                placeholder="Tulis alasan singkat yang jelas"
            />
            <div className="m-col m-gap10 m-mt16">
                <Btn onClick={onConfirm} loading={busy}>
                    {action}
                </Btn>
                <Btn variant="line" onClick={onClose}>
                    Batal
                </Btn>
            </div>
        </Sheet>
    );
}
