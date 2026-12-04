import { Head, useForm } from '@inertiajs/react';
import { Button, Group, Stack } from '@mantine/core';
import { PageHeader, Section, TextField, useCan } from '@/admin/components';

export default function Profile({
    profile,
    urls,
}: {
    profile: { name: string; email: string };
    urls: { update: string };
}) {
    const { can } = useCan();
    // Nama dan email adalah identitas login: hanya pengguna dengan izin `pengguna.kelola` yang boleh mengubahnya (server menegakkan).
    const isAdmin = can('pengguna.kelola');
    const form = useForm({
        name: profile.name,
        email: profile.email,
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    return (
        <>
            <Head title="Profil" />
            <PageHeader
                title="Profil"
                description="Data akun dan kata sandi Anda."
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform(
                        (d) =>
                            (isAdmin
                                ? d
                                : {
                                      ...d,
                                      name: undefined,
                                      email: undefined,
                                  }) as never,
                    );
                    form.put(urls.update, {
                        preserveScroll: true,
                        onSuccess: () =>
                            form.reset(
                                'current_password',
                                'password',
                                'password_confirmation',
                            ),
                    });
                }}
                className="max-w-2xl"
            >
                <Section title="Data akun">
                    <Stack gap="md">
                        <TextField
                            form={form}
                            name="name"
                            label="Nama"
                            required
                            disabled={!isAdmin}
                        />
                        <TextField
                            form={form}
                            name="email"
                            label="Email"
                            type="email"
                            required
                            disabled={!isAdmin}
                            description={
                                isAdmin
                                    ? undefined
                                    : 'Untuk mengganti nama atau email, hubungi admin.'
                            }
                        />
                    </Stack>
                </Section>
                <Section
                    title="Ganti kata sandi"
                    description="Kosongkan bila tidak ingin mengganti."
                >
                    <Stack gap="md">
                        <TextField
                            form={form}
                            name="current_password"
                            label="Kata sandi saat ini"
                            type="password"
                            autoComplete="current-password"
                        />
                        <TextField
                            form={form}
                            name="password"
                            label="Kata sandi baru"
                            type="password"
                            autoComplete="new-password"
                        />
                        <TextField
                            form={form}
                            name="password_confirmation"
                            label="Ulangi kata sandi baru"
                            type="password"
                            autoComplete="new-password"
                        />
                    </Stack>
                </Section>
                <Group justify="flex-end">
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
