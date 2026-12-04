import type { OptionsInput, SelectOption } from '../lib/types';

/**
 * Bentuk minimal objek `useForm` Inertia yang dipakai komponen Field.
 * `data` dan `setData` dilonggarkan supaya nama bertitik (`lines.0.qty`) lolos pemeriksaan tipe.
 */
export type FormLike = {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    data: any;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    setData: (...args: any[]) => void;
    errors: Record<string, string | undefined>;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    clearErrors?: (...fields: any[]) => void;
    processing?: boolean;
};

/** Props yang dimiliki semua komponen Field. */
export type FieldBase = {
    form: FormLike;
    /** Kunci data form; boleh bertitik / berindeks: `customer.name`, `lines.0.qty`. */
    name: string;
    label?: React.ReactNode;
    description?: React.ReactNode;
    required?: boolean;
    disabled?: boolean;
    placeholder?: string;
    /** Dipanggil setelah nilai diubah pengguna, mis. untuk mengisi kolom lain. */
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    onValueChange?: (value: any) => void;
};

export function getIn(obj: unknown, path: string): unknown {
    return path
        .split('.')
        .reduce<unknown>(
            (acc, key) =>
                acc && typeof acc === 'object'
                    ? (acc as Record<string, unknown>)[key]
                    : undefined,
            obj,
        );
}

/** Nilai, galat, dan pengubah satu field dari objek form. */
export function useField<T = unknown>({
    form,
    name,
    onValueChange,
}: Pick<FieldBase, 'form' | 'name' | 'onValueChange'>) {
    return {
        value: getIn(form.data, name) as T | null | undefined,
        error: form.errors[name],
        set: (value: unknown) => {
            form.setData(name, value);
            onValueChange?.(value);

            if (form.errors[name]) {
                form.clearErrors?.(name);
            }
        },
    };
}

export function toOptions(
    input: OptionsInput,
): (SelectOption & { disabled?: boolean })[] {
    if (!input) {
        return [];
    }

    if (Array.isArray(input)) {
        return (
            input as (string | (SelectOption & { disabled?: boolean }))[]
        ).map((o) =>
            typeof o === 'string'
                ? { value: o, label: o }
                : { ...o, value: String(o.value) },
        );
    }

    return Object.entries(input).map(([value, label]) => ({ value, label }));
}
