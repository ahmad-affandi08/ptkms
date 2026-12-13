import { Link, router } from '@inertiajs/react';
import { Avatar, Menu, Text, UnstyledButton } from '@mantine/core';
import { IconDeviceMobile, IconLogout, IconUser } from '@tabler/icons-react';

function initials(name: string) {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');
}

export function UserMenu({
    user,
    profileUrl,
    mobileUrl,
    logoutUrl,
}: {
    user: { name: string; email: string };
    profileUrl: string;
    mobileUrl: string;
    logoutUrl: string;
}) {
    return (
        <Menu position="bottom-end" width={230}>
            <Menu.Target>
                <UnstyledButton
                    aria-label="Menu pengguna"
                    className="flex items-center gap-2 rounded px-1 py-0.5 hover:bg-black/5"
                >
                    <Avatar
                        size={30}
                        radius="xl"
                        color="signal"
                        variant="filled"
                        name={undefined}
                    >
                        {initials(user.name)}
                    </Avatar>
                    <Text
                        size="sm"
                        fw={600}
                        visibleFrom="sm"
                        maw={160}
                        truncate
                    >
                        {user.name}
                    </Text>
                </UnstyledButton>
            </Menu.Target>
            <Menu.Dropdown>
                <div className="px-3 py-2">
                    <Text size="sm" fw={600} truncate>
                        {user.name}
                    </Text>
                    <Text size="xs" c="dimmed" truncate>
                        {user.email}
                    </Text>
                </div>
                <Menu.Divider />
                <Menu.Item
                    component={Link}
                    href={profileUrl}
                    leftSection={<IconUser size={15} />}
                >
                    Profil
                </Menu.Item>
                <Menu.Item
                    component="a"
                    href={mobileUrl}
                    leftSection={<IconDeviceMobile size={15} />}
                >
                    Aplikasi mobile
                </Menu.Item>
                <Menu.Item
                    color="red"
                    leftSection={<IconLogout size={15} />}
                    onClick={() => router.post(logoutUrl)}
                >
                    Keluar
                </Menu.Item>
            </Menu.Dropdown>
        </Menu>
    );
}
