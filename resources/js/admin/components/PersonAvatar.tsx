import { Avatar } from '@mantine/core';

/** Foto orang, atau inisial nama bila belum ada foto. */
export function PersonAvatar({
    name,
    src,
    size = 36,
}: {
    name: string;
    src?: string | null;
    size?: number;
}) {
    return (
        <Avatar
            src={src ?? undefined}
            name={name}
            color="initials"
            size={size}
            radius={999}
            alt={name}
        />
    );
}
