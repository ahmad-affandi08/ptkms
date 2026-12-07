import { Link, router, useForm } from '@inertiajs/react';
import {
    ActionIcon,
    Button,
    Group,
    Modal,
    Stack,
    Text,
    Tooltip,
} from '@mantine/core';
import { useDisclosure } from '@mantine/hooks';
import type { ReactNode } from 'react';
import { useState } from 'react';
import type { OptionsInput } from '../lib/types';
import { ConfirmModal } from './ConfirmModal';
import {
    DateField,
    NumberField,
    SelectField,
    SwitchField,
    TextField,
    TextareaField,
} from './fields';
import { Icon } from './icon';

export type ActionFieldDef = {
    name: string;
    label: string;
    type?: 'text' | 'textarea' | 'number' | 'date' | 'select' | 'switch';
    options?: OptionsInput;
    required?: boolean;
    placeholder?: string;
    description?: string;
    defaultValue?: string | number | boolean;
};

export type ActionButtonProps = {
    label: string;
    /** URL jadi dari server. */
    url: string;
    /** Default `post`. `get` menjadi tautan (dengan `newTab` untuk PDF/unduhan). */
    method?: 'get' | 'post' | 'put' | 'patch' | 'delete';
    /** Teks konfirmasi, atau `{title, message, confirmLabel}`; menampilkan modal sebelum mengirim. */
    confirm?:
        | string
        | { title?: string; message: string; confirmLabel?: string };
    /** Isian dalam modal (mis. alasan penolakan); dikirim sebagai body. */
    fields?: ActionFieldDef[];
    /** Judul modal `fields` (default: label). */
    modalTitle?: string;
    /** Data tetap tambahan yang dikirim. */
    data?: Record<string, unknown>;
    /** Nama ikon Tabler (lihat icon.tsx). */
    icon?: string;
    color?: string;
    variant?: 'filled' | 'light' | 'outline' | 'default' | 'subtle';
    size?: 'xs' | 'sm' | 'md';
    /** Hanya ikon (dengan tooltip `label`), untuk baris tabel. */
    iconOnly?: boolean;
    disabled?: boolean;
    /** Untuk `method="get"`: buka di tab baru (PDF, ekspor). */
    newTab?: boolean;
    onSuccess?: () => void;
};

/** Tombol aksi ke server dengan konfirmasi dan/atau modal isian. Galat bisnis kembali sebagai notifikasi `flash.error`. */
export function ActionButton(props: ActionButtonProps) {
    const {
        label,
        url,
        method = 'post',
        confirm,
        fields,
        modalTitle,
        data,
        icon,
        color,
        variant = 'default',
        size = 'sm',
        iconOnly,
        disabled,
        newTab,
        onSuccess,
    } = props;
    const [opened, { open, close }] = useDisclosure(false);
    const [busy, setBusy] = useState(false);
    const danger = method === 'delete';
    const tint = color ?? (danger ? 'red' : undefined);

    const send = () => {
        setBusy(true);
        router.visit(url, {
            method,
            data: (data ?? {}) as never,
            preserveScroll: true,
            onSuccess: () => {
                close();
                onSuccess?.();
            },
            onFinish: () => setBusy(false),
        });
    };

    const trigger = (
        <TriggerButton
            {...{ label, icon, tint, variant, size, iconOnly, disabled }}
            loading={busy}
            {...(method === 'get'
                ? newTab
                    ? { href: url, external: true }
                    : { href: url }
                : { onClick: confirm || fields ? open : send })}
        />
    );

    const c = typeof confirm === 'string' ? { message: confirm } : confirm;

    return (
        <>
            {trigger}
            {fields ? (
                <FieldsModal
                    opened={opened}
                    onClose={close}
                    title={modalTitle ?? c?.title ?? label}
                    message={c?.message}
                    confirmLabel={c?.confirmLabel ?? label}
                    fields={fields}
                    url={url}
                    method={method === 'get' ? 'post' : method}
                    data={data}
                    color={tint}
                    onSuccess={onSuccess}
                />
            ) : (
                confirm && (
                    <ConfirmModal
                        opened={opened}
                        onClose={close}
                        onConfirm={send}
                        title={c?.title ?? label}
                        message={c?.message}
                        confirmLabel={c?.confirmLabel ?? label}
                        color={tint ?? 'signal'}
                        tone={danger ? 'danger' : undefined}
                        loading={busy}
                    />
                )
            )}
        </>
    );
}

/** Ikon aksi baris tabel berlatar (tooltip = label) untuk aksi sisi klien: buka modal ubah, atau tautan. */
export function RowButton({
    label,
    icon = 'edit',
    color,
    variant = 'filled',
    onClick,
    href,
}: {
    label: string;
    icon?: string;
    color?: string;
    variant?: 'light' | 'filled';
    onClick?: () => void;
    href?: string;
}) {
    return (
        <Tooltip label={label}>
            <ActionIcon
                {...(href ? { component: Link, href } : {})}
                aria-label={label}
                color={color ?? 'gray'}
                variant={variant}
                size="sm"
                onClick={onClick}
            >
                <Icon name={icon} size={16} />
            </ActionIcon>
        </Tooltip>
    );
}

function TriggerButton({
    label,
    icon,
    tint,
    variant,
    size,
    iconOnly,
    disabled,
    loading,
    onClick,
    href,
    external,
}: {
    label: string;
    icon?: string;
    tint?: string;
    variant: NonNullable<ActionButtonProps['variant']>;
    size: NonNullable<ActionButtonProps['size']>;
    iconOnly?: boolean;
    disabled?: boolean;
    loading: boolean;
    onClick?: () => void;
    href?: string;
    external?: boolean;
}) {
    const link: Record<string, unknown> = href
        ? external
            ? { component: 'a', href, target: '_blank', rel: 'noreferrer' }
            : { component: Link, href }
        : {};

    if (iconOnly) {
        return (
            <Tooltip label={label}>
                <ActionIcon
                    {...link}
                    aria-label={label}
                    color={tint ?? 'gray'}
                    variant={
                        variant === 'default' ||
                        variant === 'subtle' ||
                        variant === 'light'
                            ? 'filled'
                            : variant
                    }
                    size={size}
                    disabled={disabled}
                    loading={loading}
                    onClick={onClick}
                >
                    <Icon name={icon} size={16} />
                </ActionIcon>
            </Tooltip>
        );
    }

    return (
        <Button
            {...link}
            color={tint}
            variant={variant}
            size={size}
            disabled={disabled}
            loading={loading}
            onClick={onClick}
            leftSection={icon ? <Icon name={icon} size={16} /> : undefined}
        >
            {label}
        </Button>
    );
}

function FieldsModal({
    opened,
    onClose,
    title,
    message,
    confirmLabel,
    fields,
    url,
    method,
    data,
    color,
    onSuccess,
}: {
    opened: boolean;
    onClose: () => void;
    title: string;
    message?: ReactNode;
    confirmLabel: string;
    fields: ActionFieldDef[];
    url: string;
    method: 'post' | 'put' | 'patch' | 'delete';
    data?: Record<string, unknown>;
    color?: string;
    onSuccess?: () => void;
}) {
    const form = useForm<Record<string, string | number | boolean>>(
        Object.fromEntries(
            fields.map((f) => [
                f.name,
                f.defaultValue ?? (f.type === 'switch' ? false : ''),
            ]),
        ),
    );

    const submit = () => {
        form.transform((d) => ({ ...d, ...data }) as never);
        form.submit(method, url, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
                onSuccess?.();
            },
        });
    };

    return (
        <Modal opened={opened} onClose={onClose} title={title} size="md">
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                <Stack gap="md">
                    {message && <Text size="sm">{message}</Text>}
                    {fields.map((f) => {
                        const common = {
                            form,
                            name: f.name,
                            label: f.label,
                            required: f.required,
                            placeholder: f.placeholder,
                            description: f.description,
                        };

                        switch (f.type) {
                            case 'textarea':
                                return (
                                    <TextareaField key={f.name} {...common} />
                                );
                            case 'number':
                                return <NumberField key={f.name} {...common} />;
                            case 'date':
                                return <DateField key={f.name} {...common} />;
                            case 'select':
                                return (
                                    <SelectField
                                        key={f.name}
                                        {...common}
                                        options={f.options}
                                    />
                                );
                            case 'switch':
                                return <SwitchField key={f.name} {...common} />;
                            default:
                                return <TextField key={f.name} {...common} />;
                        }
                    })}
                </Stack>
                <Group justify="flex-end" mt="lg" gap="xs">
                    <Button
                        variant="default"
                        onClick={onClose}
                        disabled={form.processing}
                    >
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        color={color}
                        loading={form.processing}
                    >
                        {confirmLabel}
                    </Button>
                </Group>
            </form>
        </Modal>
    );
}
