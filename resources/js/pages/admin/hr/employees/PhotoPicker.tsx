import { Button, FileButton, Group, Text } from '@mantine/core';
import { IconCamera, IconTrash } from '@tabler/icons-react';
import { useEffect, useState } from 'react';
import { PersonAvatar } from '@/admin/components';

/** Pilih/ganti/hapus foto karyawan; pratinjau langsung dari berkas yang dipilih. */
export function PhotoPicker({
    name,
    current,
    file,
    remove,
    error,
    onFile,
    onRemove,
}: {
    name: string;
    current: string | null;
    file: File | null;
    remove: boolean;
    error?: string;
    onFile: (file: File | null) => void;
    onRemove: (remove: boolean) => void;
}) {
    const [preview, setPreview] = useState<string | null>(null);

    useEffect(() => {
        if (!file) {
            setPreview(null);

            return;
        }

        const url = URL.createObjectURL(file);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [file]);

    const shown = preview ?? (remove ? null : current);

    return (
        <Group gap="md" wrap="nowrap" align="center">
            <PersonAvatar name={name || '?'} src={shown} size={84} />
            <div>
                <Text fw={600} size="sm">
                    Foto karyawan
                </Text>
                <Text size="xs" c="dimmed" mb={6}>
                    JPG, PNG, atau WebP, maks. 4 MB. Wajah terlihat jelas, latar
                    polos.
                </Text>
                <Group gap="xs">
                    <FileButton
                        accept="image/jpeg,image/png,image/webp"
                        onChange={(f) => {
                            onFile(f);
                            if (f) {
                                onRemove(false);
                            }
                        }}
                    >
                        {(props) => (
                            <Button
                                {...props}
                                size="xs"
                                variant="default"
                                leftSection={<IconCamera size={14} />}
                            >
                                {shown ? 'Ganti foto' : 'Pilih foto'}
                            </Button>
                        )}
                    </FileButton>
                    {(file || (current && !remove)) && (
                        <Button
                            size="xs"
                            variant="subtle"
                            color="red"
                            leftSection={<IconTrash size={14} />}
                            onClick={() => {
                                onFile(null);
                                if (current) {
                                    onRemove(true);
                                }
                            }}
                        >
                            Hapus foto
                        </Button>
                    )}
                </Group>
                {error && (
                    <Text size="xs" c="red.7" mt={4}>
                        {error}
                    </Text>
                )}
            </div>
        </Group>
    );
}
