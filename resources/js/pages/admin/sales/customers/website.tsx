import { useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    FileField,
    NumberField,
    Section,
    SwitchField,
    TextField,
} from '@/admin/components';

export type ClientWebsite = {
    show_on_site: boolean;
    site_url: string;
    site_sort: number;
    logo: string | null;
};

/** Logo klien di situs publik: pelanggan yang ditandai tampil muncul di beranda dan halaman Tentang. Disimpan terpisah dari data pelanggan. */
export function ClientWebsiteSection({
    website,
    url,
}: {
    website: ClientWebsite;
    url: string;
}) {
    const form = useForm({
        _method: 'put',
        show_on_site: website.show_on_site,
        site_url: website.site_url,
        site_sort: website.site_sort as number | '',
        logo: null as File | null,
        remove_logo: false,
    });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                // PHP tidak membaca multipart lewat PUT; kirim POST dengan _method=put.
                form.post(url, { forceFormData: true, preserveScroll: true });
            }}
        >
            <Section
                title="Tampil di website sebagai klien"
                description="Logo dan nama pelanggan ini muncul di daftar klien situs publik bila ditandai tampil."
            >
                <SimpleGrid cols={{ base: 1, md: 2 }}>
                    <SwitchField
                        form={form}
                        name="show_on_site"
                        label="Tampilkan sebagai klien"
                    />
                    <NumberField
                        form={form}
                        name="site_sort"
                        label="Urutan tampil"
                        min={0}
                        decimalScale={0}
                        description="Angka kecil tampil lebih dulu."
                    />
                    <TextField
                        form={form}
                        name="site_url"
                        label="Website klien"
                        type="url"
                        placeholder="https://"
                    />
                    <div>
                        <FileField
                            form={form}
                            name="logo"
                            label="Logo"
                            accept="image/png,image/jpeg,image/webp"
                            current={website.logo}
                            description="Maks. 2 MB."
                        />
                        {website.logo && (
                            <SwitchField
                                form={form}
                                name="remove_logo"
                                label="Hapus logo saat ini"
                            />
                        )}
                    </div>
                </SimpleGrid>
            </Section>
            <Group justify="flex-end" mb="lg">
                <Button type="submit" loading={form.processing}>
                    Simpan tampilan klien
                </Button>
            </Group>
        </form>
    );
}
