import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Anchor,
    Button,
    Checkbox,
    Stack,
    Text,
    Title,
} from '@mantine/core';
import { TextField } from '@/admin/components';

export default function Login({
    urls,
    status,
}: {
    urls: { login: string; forgot: string };
    status?: string | null;
}) {
    const form = useForm({ email: '', password: '', remember: false });

    return (
        <>
            <Head title="Masuk" />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.login, {
                        onFinish: () => form.reset('password'),
                    });
                }}
            >
                <Stack gap="md">
                    <div>
                        <Title order={2}>Masuk</Title>
                        <Text size="sm" c="dimmed">
                            Gunakan akun KMS Anda untuk melanjutkan.
                        </Text>
                    </div>
                    {status && <Alert color="green">{status}</Alert>}
                    <TextField
                        form={form}
                        name="email"
                        label="Email"
                        type="email"
                        autoComplete="username"
                        autoFocus
                        required
                    />
                    <TextField
                        form={form}
                        name="password"
                        label="Kata sandi"
                        type="password"
                        autoComplete="current-password"
                        required
                    />
                    <div className="flex items-center justify-between gap-3">
                        <Checkbox
                            label="Ingat saya"
                            checked={form.data.remember}
                            onChange={(e) =>
                                form.setData(
                                    'remember',
                                    e.currentTarget.checked,
                                )
                            }
                        />
                        <Anchor component={Link} href={urls.forgot} size="sm">
                            Lupa kata sandi?
                        </Anchor>
                    </div>
                    <Button type="submit" fullWidth loading={form.processing}>
                        Masuk
                    </Button>
                </Stack>
            </form>
        </>
    );
}
