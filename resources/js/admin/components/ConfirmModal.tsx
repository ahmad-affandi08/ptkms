import { Button, Group, Modal, Text } from '@mantine/core';
import type { ReactNode } from 'react';

export function ConfirmModal({
    opened,
    onClose,
    onConfirm,
    title = 'Konfirmasi',
    message,
    confirmLabel = 'Ya, lanjutkan',
    cancelLabel = 'Batal',
    color = 'signal',
    loading,
}: {
    opened: boolean;
    onClose: () => void;
    onConfirm: () => void;
    title?: ReactNode;
    message?: ReactNode;
    confirmLabel?: string;
    cancelLabel?: string;
    color?: string;
    loading?: boolean;
}) {
    return (
        <Modal opened={opened} onClose={onClose} title={title} size="sm">
            {message && <Text size="sm">{message}</Text>}
            <Group justify="flex-end" mt="lg" gap="xs">
                <Button variant="default" onClick={onClose} disabled={loading}>
                    {cancelLabel}
                </Button>
                <Button color={color} onClick={onConfirm} loading={loading}>
                    {confirmLabel}
                </Button>
            </Group>
        </Modal>
    );
}
