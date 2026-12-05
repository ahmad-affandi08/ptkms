import {
    FileInput,
    Group,
    Input,
    MultiSelect,
    NumberInput,
    Select,
    Switch,
    Text,
    TextInput,
    Textarea,
} from '@mantine/core';
import type {
    MultiSelectProps,
    NumberInputProps,
    SelectProps,
    TextInputProps,
    TextareaProps,
} from '@mantine/core';
import { DateInput, DateTimePicker } from '@mantine/dates';
import type { DateInputProps } from '@mantine/dates';
import { Dropzone } from '@mantine/dropzone';
import { IconCalendar, IconUpload, IconX } from '@tabler/icons-react';
import type { OptionsInput } from '../lib/types';
import { toOptions, useField } from './field-utils';
import type { FieldBase } from './field-utils';

type Omitted = 'value' | 'onChange' | 'error' | 'name' | 'defaultValue';

export type TextFieldProps = FieldBase &
    Omit<TextInputProps, Omitted | keyof FieldBase> & {
        type?: 'text' | 'email' | 'password' | 'tel' | 'url' | 'search';
    };

export function TextField({
    form,
    name,
    onValueChange,
    ...rest
}: TextFieldProps) {
    const f = useField<string>({ form, name, onValueChange });

    return (
        <TextInput
            {...rest}
            name={name}
            value={f.value ?? ''}
            onChange={(e) => f.set(e.currentTarget.value)}
            error={f.error}
        />
    );
}

export type NumberFieldProps = FieldBase &
    Omit<NumberInputProps, Omitted | keyof FieldBase>;

/** Menyimpan `number` atau `''` (kosong). */
export function NumberField({
    form,
    name,
    onValueChange,
    ...rest
}: NumberFieldProps) {
    const f = useField<number | string>({ form, name, onValueChange });

    return (
        <NumberInput
            hideControls
            thousandSeparator="."
            decimalSeparator=","
            {...rest}
            name={name}
            value={f.value ?? ''}
            onChange={(v) => f.set(v)}
            error={f.error}
        />
    );
}

/** NumberField berawalan `Rp`, tanpa negatif, hingga 2 desimal (kolom decimal(15,2)). */
export function MoneyField(props: NumberFieldProps) {
    return (
        <NumberField
            prefix="Rp "
            decimalScale={2}
            allowNegative={false}
            min={0}
            {...props}
        />
    );
}

export type DateFieldProps = FieldBase &
    Omit<DateInputProps, Omitted | keyof FieldBase> & {
        /** Pilih tanggal + jam; nilai `YYYY-MM-DD HH:mm:ss`. */
        time?: boolean;
    };

/** Nilai berupa teks `YYYY-MM-DD` (atau dengan jam bila `time`), kosong `''`. */
export function DateField({
    form,
    name,
    onValueChange,
    time,
    ...rest
}: DateFieldProps) {
    const f = useField<string>({ form, name, onValueChange });

    if (time) {
        return (
            <DateTimePicker
                leftSection={<IconCalendar size={16} />}
                {...(rest as object)}
                name={name}
                valueFormat="D MMM YYYY HH:mm"
                clearable
                value={f.value || null}
                onChange={(v) => f.set(v ?? '')}
                error={f.error}
            />
        );
    }

    return (
        <DateInput
            leftSection={<IconCalendar size={16} />}
            {...rest}
            name={name}
            value={f.value || null}
            onChange={(v) => f.set(v ?? '')}
            error={f.error}
        />
    );
}

export type SelectFieldProps = FieldBase &
    Omit<SelectProps, Omitted | 'data' | keyof FieldBase> & {
        options: OptionsInput;
    };

/** Nilai selalu teks (id numerik dikirim sebagai `"5"`); kosong `''`. */
export function SelectField({
    form,
    name,
    onValueChange,
    options,
    ...rest
}: SelectFieldProps) {
    const f = useField<string | number>({ form, name, onValueChange });

    return (
        <Select
            searchable
            nothingFoundMessage="Tidak ditemukan"
            {...rest}
            name={name}
            data={toOptions(options)}
            value={
                f.value === null || f.value === undefined || f.value === ''
                    ? null
                    : String(f.value)
            }
            onChange={(v) => f.set(v ?? '')}
            error={f.error}
        />
    );
}

export type MultiSelectFieldProps = FieldBase &
    Omit<MultiSelectProps, Omitted | 'data' | keyof FieldBase> & {
        options: OptionsInput;
    };

/** Nilai berupa larik teks. */
export function MultiSelectField({
    form,
    name,
    onValueChange,
    options,
    ...rest
}: MultiSelectFieldProps) {
    const f = useField<(string | number)[]>({ form, name, onValueChange });

    return (
        <MultiSelect
            searchable
            clearable
            nothingFoundMessage="Tidak ditemukan"
            {...rest}
            data={toOptions(options)}
            value={(f.value ?? []).map(String)}
            onChange={(v) => f.set(v)}
            error={f.error}
        />
    );
}

export type TextareaFieldProps = FieldBase &
    Omit<TextareaProps, Omitted | keyof FieldBase>;

export function TextareaField({
    form,
    name,
    onValueChange,
    ...rest
}: TextareaFieldProps) {
    const f = useField<string>({ form, name, onValueChange });

    return (
        <Textarea
            {...rest}
            name={name}
            value={f.value ?? ''}
            onChange={(e) => f.set(e.currentTarget.value)}
            error={f.error}
        />
    );
}

export function SwitchField({
    form,
    name,
    label,
    description,
    disabled,
    onValueChange,
}: Pick<
    FieldBase,
    'form' | 'name' | 'label' | 'description' | 'disabled' | 'onValueChange'
>) {
    const f = useField<boolean>({ form, name, onValueChange });

    return (
        <Input.Wrapper error={f.error}>
            <Switch
                name={name}
                label={label}
                description={description}
                disabled={disabled}
                checked={!!f.value}
                onChange={(e) => f.set(e.currentTarget.checked)}
            />
        </Input.Wrapper>
    );
}

export type FileFieldProps = FieldBase & {
    accept?: string;
    multiple?: boolean;
    /** Tampilkan area seret-lepas alih-alih tombol pilih berkas. */
    dropzone?: boolean;
    /** Berkas yang sudah tersimpan (nama atau URL), ditampilkan di bawah input. */
    current?: string | null;
    /** Batas ukuran dropzone dalam MB (default 5). */
    maxSizeMb?: number;
};

/** Nilai: `File` (atau `File[]` bila `multiple`) atau `null`. Inertia mengirim multipart otomatis. */
export function FileField({
    form,
    name,
    label,
    description,
    required,
    disabled,
    placeholder,
    accept,
    multiple,
    dropzone,
    current,
    maxSizeMb = 5,
    onValueChange,
}: FileFieldProps) {
    const f = useField<File | File[]>({ form, name, onValueChange });
    const files = ([] as File[]).concat(f.value ?? []);
    const hint = current ? (
        <Text size="xs" c="dimmed" mt={4}>
            Saat ini:{' '}
            {/^(https?:)?\//.test(current) ? (
                <a
                    href={current}
                    target="_blank"
                    rel="noreferrer"
                    className="underline"
                >
                    lihat berkas
                </a>
            ) : (
                current
            )}
        </Text>
    ) : null;

    if (!dropzone) {
        return (
            <div>
                <FileInput
                    label={label}
                    description={description}
                    required={required}
                    disabled={disabled}
                    placeholder={placeholder ?? 'Pilih berkas'}
                    accept={accept}
                    multiple={multiple}
                    clearable
                    value={(multiple ? files : (files[0] ?? null)) as never}
                    onChange={(v) => f.set(v ?? null)}
                    error={f.error}
                />
                {hint}
            </div>
        );
    }

    return (
        <Input.Wrapper
            label={label}
            description={description}
            required={required}
            error={f.error}
        >
            <Dropzone
                mt={4}
                disabled={disabled}
                multiple={!!multiple}
                maxSize={maxSizeMb * 1024 * 1024}
                accept={
                    accept ? accept.split(',').map((a) => a.trim()) : undefined
                }
                onDrop={(dropped) => f.set(multiple ? dropped : dropped[0])}
                radius="md"
                styles={{ root: { borderStyle: 'dashed', padding: 14 } }}
            >
                <Group gap="sm" justify="center" mih={44}>
                    <Dropzone.Accept>
                        <IconUpload size={22} />
                    </Dropzone.Accept>
                    <Dropzone.Reject>
                        <IconX size={22} />
                    </Dropzone.Reject>
                    <Dropzone.Idle>
                        <IconUpload
                            size={22}
                            color="var(--mantine-color-dimmed)"
                        />
                    </Dropzone.Idle>
                    <Text size="sm" c="dimmed">
                        {files.length
                            ? files.map((x) => x.name).join(', ')
                            : (placeholder ??
                              'Seret berkas ke sini atau klik untuk memilih')}
                    </Text>
                </Group>
            </Dropzone>
            {hint}
        </Input.Wrapper>
    );
}
