import { Button, Group, Modal, Text } from '@mantine/core';
import type { ReactNode } from 'react';
import { ConfirmIllustration } from './ConfirmIllustration';
import type { ConfirmTone } from './ConfirmIllustration';

/**
 * Dialog konfirmasi dengan ilustrasi. `tone` menentukan gambar: `danger` (hapus), `warning`, `question` (setujui/proses).
 * Bila tidak diisi: `danger` untuk warna merah, selain itu `question`.
 */
export function ConfirmModal({
    opened,
    onClose,
    onConfirm,
    title = 'Konfirmasi',
    message,
    confirmLabel = 'Ya, lanjutkan',
    cancelLabel = 'Batal',
    color = 'signal',
    tone,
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
    tone?: ConfirmTone;
    loading?: boolean;
}) {
    const shown = tone ?? (color === 'red' ? 'danger' : 'question');

    return (
        <Modal
            opened={opened}
            onClose={onClose}
            title={title}
            size="sm"
            centered
            closeOnClickOutside={!loading}
            closeOnEscape={!loading}
        >
            <div className="flex flex-col items-center text-center">
                <ConfirmIllustration tone={shown} />
                {message && (
                    <Text size="sm" mt="xs" maw={320}>
                        {message}
                    </Text>
                )}
            </div>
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
