import { useForm } from "@inertiajs/react";
import { SimpleGrid, Stack } from "@mantine/core";
import {
    LinesField,
    RichTextField,
    Section,
    SelectField,
    SwitchField,
    TextareaField,
    TextField,
} from "@/admin/components";
import {
    emptyLoc,
    emptySeo,
    FormPage,
    ImagesField,
    LocalizedTabs,
    PublicLink,
    SeoSection,
} from "@/pages/admin/site/_shared/parts";
import type {
    ExistingImage,
    FormUrls,
    Loc,
    SeoValue,
} from "@/pages/admin/site/_shared/parts";

type Spec = { label: string; value: string };

type ProductRecord = {
    type: string;
    name: string;
    model: string;
    akl_number: string;
    product_category_id: string;
    brand_id: string;
    excerpt: Loc;
    description: Loc;
    specs: Spec[];
    seo: SeoValue;
    is_published: boolean;
    is_featured: boolean;
    demo_url: string;
    tokopedia_url: string;
    shopee_url: string;
    public_url: string | null;
    images: ExistingImage[];
};

export default function Form({
    record,
    options,
    urls,
}: {
    record: ProductRecord | null;
    options: {
        types: Record<string, string>;
        categories: Record<string, string>;
        brands: Record<string, string>;
    };
    urls: FormUrls;
}) {
    const form = useForm({
        type: record?.type ?? "device",
        name: record?.name ?? "",
        model: record?.model ?? "",
        akl_number: record?.akl_number ?? "",
        product_category_id: record?.product_category_id ?? "",
        brand_id: record?.brand_id ?? "",
        excerpt: record?.excerpt ?? emptyLoc(),
        description: record?.description ?? emptyLoc(),
        specs: (record?.specs ?? []) as Spec[],
        seo: record?.seo ?? emptySeo(),
        is_published: record?.is_published ?? true,
        is_featured: record?.is_featured ?? false,
        demo_url: record?.demo_url ?? "",
        tokopedia_url: record?.tokopedia_url ?? "",
        shopee_url: record?.shopee_url ?? "",
        images: [] as File[],
        keep_images: (record?.images ?? []).map((i) => i.id),
    });
    const software = form.data.type === "software";

    return (
        <FormPage
            form={form}
            urls={urls}
            label="Produk"
            noun="produk"
            isNew={!record}
        >
            <SimpleGrid
                cols={{ base: 1, lg: 3 }}
                spacing={0}
                className="gap-x-4"
            >
                <div className="lg:col-span-2">
                    <Section title="Produk">
                        <Stack gap="sm">
                            <SelectField
                                form={form}
                                name="type"
                                label="Jenis"
                                required
                                options={options.types}
                                allowDeselect={false}
                                description="Software: aplikasi seperti PACS. Kolom izin edar, brand, dan marketplace disembunyikan; isi link demo."
                            />
                            <TextField
                                form={form}
                                name="name"
                                label="Nama produk"
                                required
                                maxLength={200}
                            />
                            <SimpleGrid cols={{ base: 1, md: 2 }}>
                                <TextField
                                    form={form}
                                    name="model"
                                    label="Tipe / model"
                                />
                                {!software && (
                                    <TextField
                                        form={form}
                                        name="akl_number"
                                        label="No. izin edar (AKL/AKD)"
                                    />
                                )}
                                <SelectField
                                    form={form}
                                    name="product_category_id"
                                    label="Kategori"
                                    options={options.categories}
                                    clearable
                                />
                                {!software && (
                                    <SelectField
                                        form={form}
                                        name="brand_id"
                                        label="Brand"
                                        options={options.brands}
                                        clearable
                                    />
                                )}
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
                                            name={`description.${l}`}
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
                                newLine={() => ({ label: "", value: "" })}
                                columns={[
                                    {
                                        key: "label",
                                        label: "Parameter",
                                        render: (c) => (
                                            <TextField
                                                form={form}
                                                name={c.path("label")}
                                                aria-label="Parameter"
                                                placeholder="Daya"
                                            />
                                        ),
                                    },
                                    {
                                        key: "value",
                                        label: "Nilai",
                                        render: (c) => (
                                            <TextField
                                                form={form}
                                                name={c.path("value")}
                                                aria-label="Nilai"
                                                placeholder="220V / 50Hz"
                                            />
                                        ),
                                    },
                                ]}
                            />
                        </Stack>
                    </Section>
                </div>
                <Section>
                    <Stack gap="md">
                        <PublicLink url={record?.public_url} />
                        <SwitchField
                            form={form}
                            name="is_published"
                            label="Tampilkan"
                        />
                        <SwitchField
                            form={form}
                            name="is_featured"
                            label="Unggulan di beranda"
                        />
                        {software && (
                            <TextField
                                form={form}
                                name="demo_url"
                                label="Link demo"
                                type="url"
                                placeholder="https://demo.contoh.com"
                                description='Tombol "Coba demo" di halaman produk.'
                            />
                        )}
                        <ImagesField
                            form={form}
                            existing={record?.images ?? []}
                            label={software ? "Gambar / screenshot" : "Foto"}
                        />
                        {!software && (
                            <>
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
                            </>
                        )}
                    </Stack>
                </Section>
            </SimpleGrid>
            <SeoSection form={form} />
        </FormPage>
    );
}
