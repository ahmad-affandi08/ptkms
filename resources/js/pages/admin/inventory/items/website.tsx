import { useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid, Stack } from '@mantine/core';
import {
    LinesField,
    NumberField,
    RichTextField,
    Section,
    SwitchField,
    TextareaField,
    TextField,
} from '@/admin/components';
import {
    emptyLoc,
    emptySeo,
    ImagesField,
    LocalizedTabs,
    PublicLink,
    SeoSection,
} from '@/pages/admin/site/_shared/parts';
import type {
    ExistingImage,
    Loc,
    SeoValue,
} from '@/pages/admin/site/_shared/parts';

type Spec = { label: string; value: string };

export type Website = {
    excerpt: Loc;
    web_description: Loc;
    specs: Spec[];
    seo: SeoValue;
    is_published: boolean;
    is_featured: boolean;
    sort: number;
    demo_url: string;
    tokopedia_url: string;
    shopee_url: string;
    public_url: string | null;
    images: ExistingImage[];
};

/** Bagian "Tampil di website": katalog publik dibaca dari barang yang `is_published`. Disimpan terpisah dari data stok. */
export function WebsiteSection({
    website,
    url,
    software,
}: {
    website: Website;
    url: string;
    software: boolean;
}) {
    const form = useForm({
        excerpt: website.excerpt ?? emptyLoc(),
        web_description: website.web_description ?? emptyLoc(),
        specs: (website.specs ?? []) as Spec[],
        seo: website.seo ?? emptySeo(),
        is_published: website.is_published,
        is_featured: website.is_featured,
        sort: website.sort,
        demo_url: website.demo_url,
        tokopedia_url: website.tokopedia_url,
        shopee_url: website.shopee_url,
        images: [] as File[],
        keep_images: website.images.map((i) => i.id),
    });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                // PHP tidak membaca multipart lewat PUT; kirim POST dengan _method=put.
                form.transform((d) => ({ ...d, _method: 'put' }) as never);
                form.post(url, { forceFormData: true, preserveScroll: true });
            }}
        >
            <Section
                title="Tampil di website"
                description="Katalog situs publik membaca barang yang ditandai tampil. Nama, merek, tipe, kategori, dan nomor izin edar diambil dari data barang di atas."
            >
                <Stack gap="md">
                    <PublicLink url={website.public_url} />
                    <SimpleGrid cols={{ base: 1, md: 3 }}>
                        <SwitchField
                            form={form}
                            name="is_published"
                            label="Tampilkan di website"
                        />
                        <SwitchField
                            form={form}
                            name="is_featured"
                            label="Unggulan di beranda"
                        />
                        <NumberField
                            form={form}
                            name="sort"
                            label="Urutan tampil"
                            min={0}
                            decimalScale={0}
                            description="Angka kecil tampil lebih dulu."
                        />
                    </SimpleGrid>
                    <LocalizedTabs
                        form={form}
                        render={(l) => (
                            <>
                                <TextareaField
                                    form={form}
                                    name={`excerpt.${l}`}
                                    label="Ringkasan"
                                    description="Boleh dikosongkan, akan diambil otomatis dari kalimat awal isi."
                                    maxLength={300}
                                    minRows={2}
                                />
                                <RichTextField
                                    form={form}
                                    name={`web_description.${l}`}
                                    label="Deskripsi"
                                />
                            </>
                        )}
                    />
                    <LinesField<Spec>
                        form={form}
                        name="specs"
                        label="Spesifikasi"
                        addLabel="Tambah parameter"
                        newLine={() => ({ label: '', value: '' })}
                        columns={[
                            {
                                key: 'label',
                                label: 'Parameter',
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('label')}
                                        aria-label="Parameter"
                                        placeholder="Daya"
                                    />
                                ),
                            },
                            {
                                key: 'value',
                                label: 'Nilai',
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('value')}
                                        aria-label="Nilai"
                                        placeholder="220V / 50Hz"
                                    />
                                ),
                            },
                        ]}
                    />
                    <ImagesField
                        form={form}
                        existing={website.images}
                        label={software ? 'Gambar / screenshot' : 'Foto'}
                    />
                    {software ? (
                        <TextField
                            form={form}
                            name="demo_url"
                            label="Link demo"
                            type="url"
                            placeholder="https://demo.contoh.com"
                            description='Tombol "Coba demo" di halaman produk.'
                        />
                    ) : (
                        <SimpleGrid cols={{ base: 1, md: 2 }}>
                            <TextField
                                form={form}
                                name="tokopedia_url"
                                label="Link Tokopedia"
                                type="url"
                            />
                            <TextField
                                form={form}
                                name="shopee_url"
                                label="Link Shopee"
                                type="url"
                            />
                        </SimpleGrid>
                    )}
                </Stack>
            </Section>
            <SeoSection form={form} />
            <Group justify="flex-end" mb="lg">
                <Button type="submit" loading={form.processing}>
                    Simpan tampilan website
                </Button>
            </Group>
        </form>
    );
}
