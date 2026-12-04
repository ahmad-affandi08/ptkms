import { Head, Link, useForm } from "@inertiajs/react";
import { Button, Group, SimpleGrid } from "@mantine/core";
import {
    MultiSelectField,
    PageHeader,
    Section,
    SwitchField,
    TextField,
} from "@/admin/components";

type UserData = {
    id: number | null;
    name: string;
    email: string;
    is_active: boolean;
    roles: string[];
};

export default function UserForm({
    user,
    roleOptions,
    urls,
}: {
    user: UserData;
    roleOptions: { value: string; label: string }[];
    urls: { index: string; submit: string };
}) {
    const editing = user.id !== null;
    const form = useForm({
        name: user.name,
        email: user.email,
        password: "",
        is_active: user.is_active,
        roles: user.roles,
    });

    return (
        <>
            <Head title={editing ? "Ubah pengguna" : "Tambah pengguna"} />
            <PageHeader
                title={editing ? "Ubah pengguna" : "Tambah pengguna"}
                breadcrumbs={[
                    { label: "Pengguna", url: urls.index },
                    { label: editing ? user.name : "Baru" },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();

                    if (editing) {
                        form.put(urls.submit);
                    } else {
                        form.post(urls.submit);
                    }
                }}
                className="max-w-3xl"
            >
                <Section>
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField
                            form={form}
                            name="name"
                            label="Nama"
                            required
                        />
                        <TextField
                            form={form}
                            name="email"
                            label="Email"
                            type="email"
                            required
                            autoComplete="off"
                        />
                        <TextField
                            form={form}
                            name="password"
                            label="Kata sandi"
                            type="password"
                            required={!editing}
                            autoComplete="new-password"
                            description={
                                editing
                                    ? "Kosongkan bila tidak diganti. Minimal 10 karakter."
                                    : "Minimal 10 karakter."
                            }
                        />
                        <MultiSelectField
                            form={form}
                            name="roles"
                            label="Peran"
                            required
                            options={roleOptions}
                            description="Satu orang boleh punya beberapa peran; hak aksesnya digabungkan. Hanya peran yang tidak melebihi hak akses Anda yang tampil."
                        />
                    </SimpleGrid>
                    <div className="mt-4">
                        <SwitchField
                            form={form}
                            name="is_active"
                            label="Aktif"
                        />
                    </div>
                </Section>
                <Group justify="flex-end">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
