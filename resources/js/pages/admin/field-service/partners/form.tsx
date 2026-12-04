import { Head, Link, useForm } from "@inertiajs/react";
import { Button, Group, SimpleGrid } from "@mantine/core";
import {
    FileField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    SwitchField,
    TextField,
} from "@/admin/components";

type Partner = {
    id: number;
    type: string;
    name: string;
    url: string | null;
    is_published: boolean;
    sort: number | null;
    logo: string | null;
};

export default function Form({
    partner,
    typeOptions,
    urls,
}: {
    partner: Partner | null;
    typeOptions: Record<string, string>;
    urls: { index: string; submit: string };
}) {
    const form = useForm({
        _method: partner ? "put" : "post",
        type: partner?.type ?? "brand",
        name: partner?.name ?? "",
        url: partner?.url ?? "",
        is_published: partner?.is_published ?? true,
        sort: (partner?.sort ?? "") as number | "",
        logo: null as File | null,
        remove_logo: false,
    });

    return (
        <>
            <Head title={partner ? "Ubah Brand/Klien" : "Tambah Brand/Klien"} />
            <PageHeader
                title={partner ? partner.name : "Tambah brand/klien"}
                breadcrumbs={[
                    { label: "Perusahaan" },
                    { label: "Brand & Klien", url: urls.index },
                    { label: partner ? "Ubah" : "Baru" },
                ]}
            />
            <form
                className="max-w-3xl"
                onSubmit={(e) => {
                    e.preventDefault();
                    // PHP tidak mem-parsing multipart PUT, jadi selalu POST dengan _method (unggahan logo).
                    form.post(urls.submit, { forceFormData: true });
                }}
            >
                <Section>
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="type"
                            label="Jenis"
                            options={typeOptions}
                            required
                        />
                        <TextField
                            form={form}
                            name="name"
                            label="Nama"
                            required
                        />
                        <TextField
                            form={form}
                            name="url"
                            label="Website"
                            type="url"
                            placeholder="https://"
                        />
                        <NumberField
                            form={form}
                            name="sort"
                            label="Urutan"
                            min={0}
                            decimalScale={0}
                            description="Angka kecil tampil lebih dulu."
                        />
                        <SwitchField
                            form={form}
                            name="is_published"
                            label="Tampilkan"
                            description="Tampil di situs publik"
                        />
                        <div>
                            <FileField
                                form={form}
                                name="logo"
                                label="Logo"
                                accept="image/png,image/jpeg,image/webp"
                                current={partner?.logo}
                                description="Maks. 2 MB."
                            />
                            {partner?.logo && (
                                <SwitchField
                                    form={form}
                                    name="remove_logo"
                                    label="Hapus logo saat ini"
                                />
                            )}
                        </div>
                    </SimpleGrid>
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
