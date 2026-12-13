import { Link } from '@inertiajs/react';
import {
    IconCamera,
    IconChevronDown,
    IconChevronLeft,
    IconX,
} from '@tabler/icons-react';
import { useEffect, useId, useRef } from 'react';
import type {
    ChangeEvent,
    ComponentType,
    InputHTMLAttributes,
    MouseEvent,
    ReactNode,
} from 'react';

type IconType = ComponentType<{ size?: number; stroke?: number }>;
type Tone = 'red' | 'green' | 'amber' | 'blue' | 'gray';

const tone = (t?: Tone) => (t && t !== 'gray' ? ` m-${t}` : '');

/** Kelas gabungan, abaikan yang kosong. */
export const cx = (...c: (string | false | null | undefined)[]) =>
    c.filter(Boolean).join(' ');

export function Chip({
    tone: t,
    large,
    children,
}: {
    tone?: Tone;
    large?: boolean;
    children: ReactNode;
}) {
    return (
        <span className={cx('m-chip', tone(t).trim(), large && 'm-lg')}>
            {children}
        </span>
    );
}

/** Chip dari peta status server: `{ status: [label, tone] }`. */
export function StatusChip({
    status,
    map,
}: {
    status: string;
    map: Record<string, [string, Tone]>;
}) {
    const [label, t] = map[status] ?? [status, 'gray' as Tone];

    return <Chip tone={t}>{label}</Chip>;
}

export function Tile({
    icon: Icon,
    tone: t,
    size,
    large,
}: {
    icon: IconType;
    tone?: Tone;
    size?: 'sm';
    large?: boolean;
}) {
    return (
        <span
            className={cx(
                'm-tile',
                tone(t).trim(),
                size === 'sm' && 'm-sm',
                large && 'm-lg',
            )}
        >
            <Icon size={large ? 27 : size === 'sm' ? 20 : 23} stroke={1.8} />
        </span>
    );
}

type BtnProps = {
    children: ReactNode;
    variant?: 'light' | 'line' | 'soft' | 'ghost';
    small?: boolean;
    auto?: boolean;
    icon?: IconType;
    href?: string;
    /** Tautan ke luar Inertia (PDF, unduhan, peta); terbuka di tab baru. */
    external?: boolean;
    /** Dengan `external`: tetap di tab ini (mis. pindah ke tampilan lengkap). */
    sameTab?: boolean;
    onClick?: (e: MouseEvent) => void;
    loading?: boolean;
    disabled?: boolean;
    type?: 'button' | 'submit';
    className?: string;
};

/** Tombol atau tautan bergaya tombol. `href` = tautan Inertia; `external` = tautan biasa. */
export function Btn({
    children,
    variant,
    small,
    auto,
    icon: Icon,
    href,
    external,
    sameTab,
    onClick,
    loading,
    disabled,
    type = 'button',
    className,
}: BtnProps) {
    const cls = cx(
        'm-btn',
        variant && `m-${variant}`,
        small && 'm-sm',
        auto && 'm-auto',
        className,
    );
    const inner = (
        <>
            {loading ? (
                <span className="m-spin" />
            ) : (
                Icon && <Icon size={small ? 18 : 22} stroke={2} />
            )}
            {children}
        </>
    );

    if (href && external) {
        return (
            <a
                className={cls}
                href={href}
                {...(sameTab ? {} : { target: '_blank', rel: 'noopener' })}
                aria-disabled={disabled}
            >
                {inner}
            </a>
        );
    }

    if (href) {
        return (
            <Link
                className={cls}
                href={href}
                aria-disabled={disabled}
                onClick={onClick}
            >
                {inner}
            </Link>
        );
    }

    return (
        <button
            type={type}
            className={cls}
            onClick={onClick}
            disabled={disabled || loading}
        >
            {inner}
        </button>
    );
}

export function IconBtn({
    icon: Icon,
    label,
    href,
    onClick,
    dot,
}: {
    icon: IconType;
    label: string;
    href?: string;
    onClick?: () => void;
    dot?: boolean;
}) {
    const inner = (
        <>
            <Icon size={22} stroke={1.8} />
            {dot && <span className="m-dot" />}
        </>
    );

    return href ? (
        <Link href={href} className="m-iconbtn" aria-label={label}>
            {inner}
        </Link>
    ) : (
        <button
            type="button"
            className="m-iconbtn"
            aria-label={label}
            onClick={onClick}
        >
            {inner}
        </button>
    );
}

/** Bilah judul layar detail: tombol kembali (tautan ke induk), judul dan keterangan di tengah, aksi di kanan. */
export function Header({
    title,
    subtitle,
    back,
    right,
}: {
    title: string;
    subtitle?: string | null;
    back?: string;
    right?: ReactNode;
}) {
    return (
        <div className="m-hdr">
            <div className="m-side" style={{ justifyContent: 'flex-start' }}>
                {back && (
                    <IconBtn
                        icon={IconChevronLeft}
                        label="Kembali"
                        href={back}
                    />
                )}
            </div>
            <div className="m-mid">
                <div className="m-h3 m-trunc">{title}</div>
                {subtitle && <div className="m-xs m-trunc">{subtitle}</div>}
            </div>
            <div className="m-side" style={{ width: right ? 'auto' : 44 }}>
                {right}
            </div>
        </div>
    );
}

/** Judul besar layar tab dengan aksi opsional di kanan. */
export function Title({
    title,
    subtitle,
    right,
}: {
    title: string;
    subtitle?: string | null;
    right?: ReactNode;
}) {
    return (
        <div className="m-row m-between m-gap10">
            <div className="m-grow">
                <div className="m-h1">{title}</div>
                {subtitle && <div className="m-s m-mt4">{subtitle}</div>}
            </div>
            {right}
        </div>
    );
}

export function Section({
    title,
    action,
    children,
}: {
    title: string;
    action?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <>
            <div className="m-sec">
                <span className="m-h2">{title}</span>
                {action}
            </div>
            {children}
        </>
    );
}

export function Card({
    children,
    href,
    flat,
    highlight,
    className,
    onClick,
}: {
    children: ReactNode;
    href?: string;
    flat?: boolean;
    highlight?: boolean;
    className?: string;
    onClick?: () => void;
}) {
    const cls = cx('m-card', flat && 'm-flat', highlight && 'm-hl', className);

    if (href) {
        return (
            <Link href={href} className={cls}>
                {children}
            </Link>
        );
    }

    return onClick ? (
        <button
            type="button"
            className={cls}
            onClick={onClick}
            style={{ width: '100%', textAlign: 'left' }}
        >
            {children}
        </button>
    ) : (
        <div className={cls}>{children}</div>
    );
}

export function Seg<T extends string>({
    options,
    value,
    onChange,
}: {
    options: { value: T; label: string }[];
    value: T;
    onChange: (v: T) => void;
}) {
    return (
        <div className="m-seg" role="tablist">
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    role="tab"
                    aria-selected={o.value === value}
                    className={o.value === value ? 'm-on' : ''}
                    onClick={() => onChange(o.value)}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}

export function Empty({
    icon: Icon,
    title,
    text,
}: {
    icon: IconType;
    title: string;
    text?: string;
}) {
    return (
        <div className="m-empty">
            <Tile icon={Icon} large />
            <div className="m-h3" style={{ color: 'var(--ink)' }}>
                {title}
            </div>
            {text && <div className="m-s m-mt4">{text}</div>}
        </div>
    );
}

export function Note({
    tone: t = 'green',
    icon: Icon,
    children,
}: {
    tone?: 'green' | 'amber' | 'red';
    icon?: IconType;
    children: ReactNode;
}) {
    return (
        <div className={cx('m-note', `m-${t}`)}>
            {Icon && <Icon size={18} stroke={2} />}
            <span>{children}</span>
        </div>
    );
}

/** Bilah aksi tetap di bawah layar form (gunakan `mobileLayout({ nav: false, dock: true })`). */
export function Dock({ children }: { children: ReactNode }) {
    return <div className="m-dock">{children}</div>;
}

/** Lembar yang naik dari bawah. Menutup lewat ketukan latar, tombol X, atau Esc. */
export function Sheet({
    open,
    onClose,
    title,
    children,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    children: ReactNode;
}) {
    const id = useId();

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        document.addEventListener('keydown', onKey);
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = prev;
        };
    }, [open, onClose]);

    if (!open) {
        return null;
    }

    return (
        <>
            <div className="m-dim" onClick={onClose} />
            <div
                className="m-sheet"
                role="dialog"
                aria-modal="true"
                aria-labelledby={id}
            >
                <div className="m-grab" />
                <div
                    className="m-row m-between m-gap10"
                    style={{ marginBottom: 12 }}
                >
                    <div className="m-h1" id={id} style={{ fontSize: 26 }}>
                        {title}
                    </div>
                    <button
                        type="button"
                        className="m-iconbtn"
                        style={{
                            width: 38,
                            height: 38,
                            boxShadow: 'none',
                            background: 'var(--s1)',
                        }}
                        aria-label="Tutup"
                        onClick={onClose}
                    >
                        <IconX size={19} />
                    </button>
                </div>
                {children}
            </div>
        </>
    );
}

type FieldBase = { label: string; error?: string; className?: string };

export function TextField({
    label,
    error,
    className,
    value,
    onChange,
    ...rest
}: FieldBase & { value: string | number; onChange: (v: string) => void } & Omit<
        InputHTMLAttributes<HTMLInputElement>,
        'value' | 'onChange' | 'className'
    >) {
    return (
        <div className={className}>
            <label className={cx('m-field', error && 'm-err')}>
                <span className="m-lbl">{label}</span>
                <input
                    value={value}
                    onChange={(e: ChangeEvent<HTMLInputElement>) =>
                        onChange(e.target.value)
                    }
                    {...rest}
                />
            </label>
            {error && <div className="m-errtext">{error}</div>}
        </div>
    );
}

export function TextArea({
    label,
    error,
    className,
    value,
    onChange,
    rows = 3,
    ...rest
}: FieldBase & {
    value: string;
    onChange: (v: string) => void;
    rows?: number;
    placeholder?: string;
    maxLength?: number;
}) {
    return (
        <div className={className}>
            <label className={cx('m-field', error && 'm-err')}>
                <span className="m-lbl">{label}</span>
                <textarea
                    value={value}
                    rows={rows}
                    onChange={(e) => onChange(e.target.value)}
                    {...rest}
                />
            </label>
            {error && <div className="m-errtext">{error}</div>}
        </div>
    );
}

export function SelectField({
    label,
    error,
    className,
    value,
    onChange,
    options,
    placeholder,
}: FieldBase & {
    value: string;
    onChange: (v: string) => void;
    options: { value: string; label: string }[];
    placeholder?: string;
}) {
    return (
        <div className={className}>
            <label className={cx('m-field m-sel', error && 'm-err')}>
                <span className="m-lbl">{label}</span>
                <select
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                >
                    {placeholder !== undefined && (
                        <option value="">{placeholder}</option>
                    )}
                    {options.map((o) => (
                        <option key={o.value} value={o.value}>
                            {o.label}
                        </option>
                    ))}
                </select>
                <IconChevronDown className="m-chev" size={20} />
            </label>
            {error && <div className="m-errtext">{error}</div>}
        </div>
    );
}

/** Pemilih tanggal bawaan ponsel (`YYYY-MM-DD`). */
export function DateField(
    props: FieldBase & {
        value: string;
        onChange: (v: string) => void;
        min?: string;
        max?: string;
    },
) {
    return <TextField {...props} type="date" />;
}

export function Switch({
    on,
    onChange,
    label,
}: {
    on: boolean;
    onChange: (v: boolean) => void;
    label: string;
}) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={on}
            aria-label={label}
            className={cx('m-sw', on && 'm-on')}
            onClick={() => onChange(!on)}
        />
    );
}

/** Kotak foto: gambar yang sudah ada (dengan tombol hapus) dan tombol tambah yang membuka kamera ponsel. */
export function Photos({
    items,
    onAdd,
    onRemove,
    max = 6,
    uploading,
}: {
    items: { id: number | string; url: string | null; name?: string }[];
    onAdd: (files: File[]) => void;
    onRemove?: (id: number | string) => void;
    max?: number;
    uploading?: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);

    return (
        <div className="m-photos">
            {items.map((p) => (
                <div className="m-photo" key={p.id}>
                    {p.url ? (
                        <img
                            src={p.url}
                            alt={p.name ?? 'Foto'}
                            loading="lazy"
                        />
                    ) : (
                        <IconCamera size={28} />
                    )}
                    {onRemove && (
                        <button
                            type="button"
                            className="m-x"
                            aria-label="Hapus foto"
                            onClick={() => onRemove(p.id)}
                        >
                            <IconX size={15} />
                        </button>
                    )}
                </div>
            ))}
            {items.length < max && (
                <div className="m-photo m-add">
                    {uploading ? (
                        <span className="m-spin" />
                    ) : (
                        <IconCamera size={26} />
                    )}
                    <span>{uploading ? 'Mengunggah' : 'Tambah'}</span>
                    <input
                        ref={input}
                        type="file"
                        accept="image/*"
                        capture="environment"
                        multiple
                        aria-label="Tambah foto"
                        onChange={(e) => {
                            const files = Array.from(e.target.files ?? []);
                            e.target.value = '';
                            if (files.length > 0) {
                                onAdd(files);
                            }
                        }}
                    />
                </div>
            )}
        </div>
    );
}

/** Tahapan mendatar: `index` = tahap yang sedang berjalan (0-based); sebelum itu selesai. */
export function Stages({ labels, index }: { labels: string[]; index: number }) {
    return (
        <div className="m-st">
            {labels.map((l, i) => (
                <div
                    key={l}
                    className={cx(
                        'm-s',
                        i < index && 'm-d',
                        i === index && 'm-n',
                    )}
                >
                    <span className="m-c">
                        {i < index && <IconCheckSmall />}
                    </span>
                    {l}
                </div>
            ))}
        </div>
    );
}

function IconCheckSmall() {
    return (
        <svg
            width="17"
            height="17"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="3"
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            <path d="m5 12.5 4.6 4.6L19 7.6" />
        </svg>
    );
}

/** Garis kemajuan form berlangkah: `step` 1-based dari `labels.length`. */
export function StepBar({ labels, step }: { labels: string[]; step: number }) {
    return (
        <>
            <div className="m-steps">
                {labels.map((l, i) => (
                    <i key={l} className={i < step ? 'm-on' : ''} />
                ))}
            </div>
            <div className="m-stepl">
                {labels.map((l, i) => (
                    <span key={l} className={i === step - 1 ? 'm-on' : ''}>
                        {l}
                    </span>
                ))}
            </div>
        </>
    );
}

export function Rings({
    size = 260,
    color = '#fff',
}: {
    size?: number;
    color?: string;
}) {
    return (
        <svg
            className="m-rings"
            width={size}
            height={size}
            viewBox="0 0 260 260"
            fill="none"
            stroke={color}
            aria-hidden
        >
            {[40, 72, 104, 128].map((r) => (
                <circle key={r} cx="130" cy="130" r={r} strokeWidth="1.5" />
            ))}
        </svg>
    );
}
