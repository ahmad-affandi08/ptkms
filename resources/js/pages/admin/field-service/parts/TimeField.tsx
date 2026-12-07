import { TimeInput } from '@mantine/dates';
import type { FormLike } from '@/admin/components';

/** Jam `HH:mm` pada objek form (kit belum punya field jam). Mengambil 5 karakter pertama bila server mengirim `HH:mm:ss`. */
export function TimeField({
    form,
    name,
    label,
    ariaLabel,
}: {
    form: FormLike;
    name: string;
    label?: string;
    ariaLabel?: string;
}) {
    const value = name
        .split('.')
        .reduce<unknown>(
            (o, k) => (o as Record<string, unknown> | undefined)?.[k],
            form.data,
        );

    return (
        <TimeInput
            label={label}
            aria-label={ariaLabel ?? label}
            value={typeof value === 'string' ? value.slice(0, 5) : ''}
            onChange={(e) => form.setData(name, e.currentTarget.value)}
            error={form.errors[name]}
        />
    );
}
