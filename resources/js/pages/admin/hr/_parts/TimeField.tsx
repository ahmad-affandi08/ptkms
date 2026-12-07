import { TimeInput } from '@mantine/dates';
import type { FormLike } from '@/admin/components';

/** Isian jam `HH:mm` untuk form Inertia (kit belum punya field jam). */
export function TimeField({
    form,
    name,
    label,
    description,
    required,
    onValueChange,
}: {
    form: FormLike;
    name: string;
    label?: string;
    description?: string;
    required?: boolean;
    onValueChange?: (v: string) => void;
}) {
    return (
        <TimeInput
            label={label}
            description={description}
            required={required}
            name={name}
            value={(form.data[name] as string) ?? ''}
            onChange={(e) => {
                form.setData(name, e.currentTarget.value);
                if (form.errors[name]) {
                    form.clearErrors?.(name);
                }
                onValueChange?.(e.currentTarget.value);
            }}
            error={form.errors[name]}
        />
    );
}
