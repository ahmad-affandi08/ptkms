import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    FileField,
    NumberField,
    PageHeader,
    Section,
    SwitchField,
    TextField,
} from '@/admin/components';

type Partner = {
    id: number;
    name: string;
    url: string | null;
    is_published: boolean;
    sort: number | null;
    logo: string | null;
};

export default function Form({
    partner,
    urls,
}: {
    partner: Partner | null;
    urls: { index: string; submit: string };
}) {
    const form = useForm({
        _method: partner ? 'put' : 'post',
        name: partner?.name ?? '',
        url: partner?.url ?? '',
        is_published: partner?.is_published ?? true,
        sort: (partner?.sort ?? '') as number | '',
        logo: null as File | null,
        remove_logo: false,
    });

    return (
        <>
            <Head title={partner ? 'Ubah Merek' : 'Tambah Merek'} />
            <PageHeader
                title={partner ? partner.name : 'Tambah merek'}
                breadcrumbs={[
                    { label: 'Perusahaan' },
                    { label: 'Merek (Brand)', url: urls.index },
                    { label: partner ? 'Ubah' : 'Baru' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    // PHP tidak mem-parsing multipart PUT, jadi selalu POST dengan _method (unggahan logo).
                    form.post(urls.submit, { forceFormData: true });
                }}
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
                            description="Logo tampil di situs publik sebagai prinsipal"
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
