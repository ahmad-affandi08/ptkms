import { Head, Link, useForm } from '@inertiajs/react';
import { Anchor, Button, Stack, Text, Title } from '@mantine/core';
import { TextField } from '@/admin/components';

export default function ResetPassword({
    token,
    email,
    urls,
}: {
    token: string;
    email: string;
    urls: { update: string; login: string };
}) {
    const form = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    return (
        <>
            <Head title="Atur ulang kata sandi" />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.update, {
                        onFinish: () =>
                            form.reset('password', 'password_confirmation'),
                    });
                }}
            >
                <Stack gap="md">
                    <div>
                        <Title order={2}>Atur ulang kata sandi</Title>
                        <Text size="sm" c="dimmed">
                            Buat kata sandi baru untuk akun Anda.
                        </Text>
                    </div>
                    <TextField
                        form={form}
                        name="email"
                        label="Email"
                        type="email"
                        autoComplete="username"
                        required
                    />
                    <TextField
                        form={form}
                        name="password"
                        label="Kata sandi baru"
                        type="password"
                        autoComplete="new-password"
                        autoFocus
                        required
                    />
                    <TextField
                        form={form}
                        name="password_confirmation"
                        label="Ulangi kata sandi baru"
                        type="password"
                        autoComplete="new-password"
                        required
                    />
                    {form.errors.token && (
                        <Text size="sm" c="red">
                            {form.errors.token}
                        </Text>
                    )}
                    <Button type="submit" fullWidth loading={form.processing}>
                        Simpan kata sandi
                    </Button>
                    <Anchor
                        component={Link}
                        href={urls.login}
                        size="sm"
                        ta="center"
                    >
                        Kembali ke halaman masuk
                    </Anchor>
                </Stack>
            </form>
        </>
    );
}
