import { Button, Group, Modal, Stack } from '@mantine/core';
import type { ReactNode } from 'react';

/** Modal isian untuk data induk (tambah/ubah): satu halaman daftar, tanpa halaman formulir terpisah. */
export function MasterModal({
    title,
    processing,
    onClose,
    onSubmit,
    submitLabel = 'Simpan',
    size = 'lg',
    children,
}: {
    title: string;
    processing: boolean;
    onClose: () => void;
    onSubmit: () => void;
    submitLabel?: string;
    size?: 'md' | 'lg' | 'xl';
    children: ReactNode;
}) {
    return (
        <Modal opened onClose={onClose} title={title} size={size}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    onSubmit();
                }}
            >
                <Stack gap="md">{children}</Stack>
                <Group justify="flex-end" mt="lg" gap="xs">
                    <Button
                        variant="default"
                        onClick={onClose}
                        disabled={processing}
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={processing}>
                        {submitLabel}
                    </Button>
                </Group>
            </form>
        </Modal>
    );
}
