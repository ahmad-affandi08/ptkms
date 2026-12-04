import { Head, Link, useForm } from '@inertiajs/react';
import { Anchor, Button, Stack, Text, Title } from '@mantine/core';
import { TextField } from '@/admin/components';

export default function ForgotPassword({
    urls,
}: {
    urls: { email: string; login: string };
}) {
    const form = useForm({ email: '' });

    return (
        <>
            <Head title="Lupa kata sandi" />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.email);
                }}
            >
                <Stack gap="md">
                    <div>
                        <Title order={2}>Lupa kata sandi</Title>
                        <Text size="sm" c="dimmed">
                            Masukkan email akun Anda; kami kirim tautan untuk
                            mengatur ulang kata sandi.
                        </Text>
                    </div>
                    <TextField
                        form={form}
                        name="email"
                        label="Email"
                        type="email"
                        autoComplete="username"
                        autoFocus
                        required
                    />
                    <Button type="submit" fullWidth loading={form.processing}>
                        Kirim tautan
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
