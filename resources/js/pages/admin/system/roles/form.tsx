import { Head, Link, useForm } from "@inertiajs/react";
import {
    Button,
    Checkbox,
    Group,
    SimpleGrid,
    Stack,
    Text,
} from "@mantine/core";
import { PageHeader, Section, TextField } from "@/admin/components";

type Module = {
    module: string;
    items: { name: string; label: string; held: boolean }[];
};

type RoleData = {
    id: number | null;
    name: string;
    system: boolean;
    permissions: string[];
};

export default function RoleForm({
    role,
    modules,
    urls,
}: {
    role: RoleData;
    modules: Module[];
    urls: { index: string; submit: string };
}) {
    const editing = role.id !== null;
    const form = useForm({ name: role.name, permissions: role.permissions });
    const toggle = (name: string, on: boolean) =>
        form.setData(
            "permissions",
            on
                ? [...form.data.permissions, name]
                : form.data.permissions.filter((p) => p !== name),
        );

    return (
        <>
            <Head title={editing ? "Ubah peran" : "Tambah peran"} />
            <PageHeader
                title={editing ? `Ubah peran: ${role.name}` : "Tambah peran"}
                breadcrumbs={[
                    { label: "Peran & hak akses", url: urls.index },
                    { label: editing ? role.name : "Baru" },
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
                className="max-w-4xl"
            >
                <Section>
                    <TextField
                        form={form}
                        name="name"
                        label="Nama peran"
                        required
                        maxLength={60}
                        disabled={role.system}
                        description="Peran bawaan tidak bisa diganti namanya atau dihapus. Hak akses yang tidak Anda miliki tidak bisa Anda berikan."
                    />
                </Section>
                {modules.map((m) => (
                    <Section key={m.module} title={m.module}>
                        <SimpleGrid cols={{ base: 1, md: 2 }} spacing="sm">
                            {m.items.map((p) => (
                                <Checkbox
                                    key={p.name}
                                    label={p.label}
                                    description={p.name}
                                    disabled={!p.held}
                                    checked={form.data.permissions.includes(
                                        p.name,
                                    )}
                                    onChange={(e) =>
                                        toggle(p.name, e.currentTarget.checked)
                                    }
                                />
                            ))}
                        </SimpleGrid>
                    </Section>
                ))}
                {Object.keys(form.errors).some((k) =>
                    k.startsWith("permissions"),
                ) && (
                    <Stack gap={2} mb="md">
                        {Object.entries(form.errors)
                            .filter(([k]) => k.startsWith("permissions"))
                            .map(([k, v]) => (
                                <Text key={k} size="sm" c="red">
                                    {v}
                                </Text>
                            ))}
                    </Stack>
                )}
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
