import { Head, useForm } from "@inertiajs/react";
import {
    Accordion,
    Button,
    Group,
    SimpleGrid,
    Stack,
    Text,
} from "@mantine/core";
import {
    FileField,
    LinesField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    SwitchField,
    TextareaField,
    TextField,
} from "@/admin/components";

type Pair = { id: string; en: string };
type Stat = { value: string; label: Pair };
type Office = {
    name: string;
    hours: string;
    address: string;
    maps_query: string;
    maps_url: string;
};
type Seo = Record<
    string,
    {
        id: { title: string; description: string };
        en: { title: string; description: string };
    }
>;

type Settings = {
    pdf_template: string;
    company_name: string;
    short_name: string;
    company_npwp: string;
    founded_year: number | "";
    hero_title: Pair;
    hero_subtitle: Pair;
    about_short: Pair;
    about: Pair;
    stats: Stat[];
    email: string;
    phone: string;
    whatsapp: string;
    office_hours: string;
    address: string;
    maps_query: string;
    maps_url: string;
    extra_offices: Office[];
    social: Record<string, string>;
    seo: Seo;
};

const IMAGES = ["logo", "og_image", "hero_image"] as const;

export default function SiteSettingsForm({
    settings,
    images,
    pdfTemplates,
    seoPages,
    socialLabels,
    urls,
}: {
    settings: Settings;
    images: Record<(typeof IMAGES)[number], string | null>;
    pdfTemplates: Record<string, string>;
    seoPages: Record<string, string>;
    socialLabels: Record<string, string>;
    urls: { update: string };
}) {
    const form = useForm({
        ...settings,
        logo: null as File | null,
        og_image: null as File | null,
        hero_image: null as File | null,
        remove_logo: false,
        remove_og_image: false,
        remove_hero_image: false,
    });

    const image = (
        name: (typeof IMAGES)[number],
        label: string,
        hint?: string,
    ) => (
        <Stack gap={6}>
            <FileField
                form={form}
                name={name}
                label={label}
                description={hint}
                accept="image/png,image/jpeg,image/webp,image/gif"
                current={images[name]}
            />
            {images[name] && !form.data[name] && (
                <SwitchField
                    form={form}
                    name={`remove_${name}`}
                    label="Hapus berkas saat ini"
                />
            )}
        </Stack>
    );

    // Dua bahasa berdampingan; bahasa Inggris boleh kosong (otomatis memakai teks Indonesia).
    const pair = (
        name: "hero_title" | "hero_subtitle" | "about_short" | "about",
        label: string,
        opts: {
            textarea?: number;
            required?: boolean;
            maxLength?: number;
        } = {},
    ) => (
        <SimpleGrid cols={{ base: 1, md: 2 }}>
            {(["id", "en"] as const).map((l) =>
                opts.textarea ? (
                    <TextareaField
                        key={l}
                        form={form}
                        name={`${name}.${l}`}
                        label={`${label} (${l === "id" ? "Indonesia" : "English"})`}
                        minRows={opts.textarea}
                        maxLength={opts.maxLength}
                    />
                ) : (
                    <TextField
                        key={l}
                        form={form}
                        name={`${name}.${l}`}
                        label={`${label} (${l === "id" ? "Indonesia" : "English"})`}
                        required={opts.required && l === "id"}
                        maxLength={opts.maxLength}
                    />
                ),
            )}
        </SimpleGrid>
    );

    return (
        <>
            <Head title="Pengaturan Situs" />
            <PageHeader
                title="Pengaturan Situs"
                description="Data perusahaan dan konten umum yang tampil di situs publik."
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    // PHP tidak membaca multipart lewat PUT, jadi dikirim sebagai POST dengan _method.
                    form.transform((d) => ({ ...d, _method: "put" }) as never);
                    form.post(urls.update, {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () =>
                            form.reset(
                                "logo",
                                "og_image",
                                "hero_image",
                                "remove_logo",
                                "remove_og_image",
                                "remove_hero_image",
                            ),
                    });
                }}
                className="max-w-5xl"
            >
                <Section title="Identitas perusahaan">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField
                            form={form}
                            name="company_name"
                            label="Nama perusahaan"
                            required
                        />
                        <TextField
                            form={form}
                            name="short_name"
                            label="Nama singkat"
                            placeholder="PT KMS Indonesia"
                        />
                        <TextField
                            form={form}
                            name="company_npwp"
                            label="NPWP perusahaan"
                            description="Dicetak di bukti potong PPh 21. 15 atau 16 angka."
                            placeholder="01.234.567.8-901.000"
                        />
                        {image("logo", "Logo", "Maksimal 2 MB.")}
                        {image(
                            "og_image",
                            "Gambar share (WhatsApp/Facebook, 1200×630)",
                            "Maksimal 4 MB.",
                        )}
                        <NumberField
                            form={form}
                            name="founded_year"
                            label="Tahun berdiri"
                            min={1950}
                            max={2100}
                            allowDecimal={false}
                            thousandSeparator={false}
                        />
                    </SimpleGrid>
                </Section>

                <Section
                    title="Dokumen cetak"
                    description="Kop yang sama dipakai di penawaran, faktur, surat jalan, pesanan pembelian, laporan servis, dan slip gaji. Semuanya hitam putih."
                >
                    <SelectField
                        form={form}
                        name="pdf_template"
                        label="Tata letak kop dokumen"
                        options={pdfTemplates}
                        allowDeselect={false}
                    />
                </Section>

                <Section title="Hero beranda">
                    <Stack>
                        {image("hero_image", "Foto hero", "Maksimal 6 MB.")}
                        {pair("hero_title", "Judul", {
                            required: true,
                            maxLength: 120,
                        })}
                        {pair("hero_subtitle", "Sub judul", {
                            textarea: 2,
                            maxLength: 300,
                        })}
                        <Text size="xs" c="dimmed">
                            Teks English boleh dikosongkan; bagian yang kosong
                            otomatis memakai teks bahasa Indonesia.
                        </Text>
                    </Stack>
                </Section>

                <Section title="Tentang perusahaan">
                    <Stack>
                        {pair("about_short", "Ringkasan (beranda & footer)", {
                            textarea: 3,
                        })}
                        {pair("about", "Profil lengkap (halaman Tentang)", {
                            textarea: 8,
                        })}
                        <LinesField<Stat>
                            form={form}
                            name="stats"
                            label="Angka pencapaian"
                            max={4}
                            addLabel="Tambah angka"
                            newLine={() => ({
                                value: "",
                                label: { id: "", en: "" },
                            })}
                            columns={[
                                {
                                    key: "value",
                                    label: "Angka",
                                    width: 140,
                                    render: (c) => (
                                        <TextField
                                            form={form}
                                            name={c.path("value")}
                                            aria-label="Angka"
                                            placeholder="18+"
                                        />
                                    ),
                                },
                                {
                                    key: "label_id",
                                    label: "Keterangan (ID)",
                                    render: (c) => (
                                        <TextField
                                            form={form}
                                            name={c.path("label.id")}
                                            aria-label="Keterangan (ID)"
                                            placeholder="Tahun pengalaman"
                                        />
                                    ),
                                },
                                {
                                    key: "label_en",
                                    label: "Keterangan (EN)",
                                    render: (c) => (
                                        <TextField
                                            form={form}
                                            name={c.path("label.en")}
                                            aria-label="Keterangan (EN)"
                                        />
                                    ),
                                },
                            ]}
                        />
                    </Stack>
                </Section>

                <Section title="Kontak">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField
                            form={form}
                            name="email"
                            label="Email"
                            type="email"
                            required
                        />
                        <TextField
                            form={form}
                            name="phone"
                            label="Telepon"
                            type="tel"
                        />
                        <TextField
                            form={form}
                            name="whatsapp"
                            label="WhatsApp (format 62…)"
                            placeholder="6281319442002"
                        />
                        <TextField
                            form={form}
                            name="office_hours"
                            label="Jam operasional"
                            placeholder="Senin–Jumat, 09.00–17.00"
                        />
                    </SimpleGrid>
                    <Stack mt="md">
                        <TextareaField
                            form={form}
                            name="address"
                            label="Alamat"
                            minRows={3}
                        />
                        <TextField
                            form={form}
                            name="maps_query"
                            label="Nama tempat di Google Maps"
                            description={
                                'Teks yang dicari Google Maps untuk peta lokasi, misalnya "PT KMS Indonesia Serpong". Kosongkan untuk menyembunyikan peta.'
                            }
                        />
                        <TextField
                            form={form}
                            name="maps_url"
                            label="Link Google Maps"
                            type="url"
                            description={
                                'Opsional. Jika kosong, tombol "Buka di Google Maps" memakai nama tempat di atas.'
                            }
                        />
                    </Stack>
                </Section>

                <Section
                    title="Kantor lain (workshop, cabang)"
                    description={
                        'Tiap kantor tampil dengan petanya sendiri di bagian "Lokasi kami".'
                    }
                >
                    <LinesField<Office>
                        form={form}
                        name="extra_offices"
                        addLabel="Tambah kantor"
                        newLine={() => ({
                            name: "",
                            hours: "",
                            address: "",
                            maps_query: "",
                            maps_url: "",
                        })}
                        columns={[
                            {
                                key: "name",
                                label: "Nama kantor",
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path("name")}
                                        aria-label="Nama kantor"
                                        placeholder="Workshop"
                                    />
                                ),
                            },
                            {
                                key: "hours",
                                label: "Jam operasional",
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path("hours")}
                                        aria-label="Jam operasional"
                                        placeholder="Kosongkan bila sama"
                                    />
                                ),
                            },
                            {
                                key: "address",
                                label: "Alamat",
                                render: (c) => (
                                    <TextareaField
                                        form={form}
                                        name={c.path("address")}
                                        aria-label="Alamat"
                                        minRows={2}
                                    />
                                ),
                            },
                            {
                                key: "maps_query",
                                label: "Nama tempat di Google Maps",
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path("maps_query")}
                                        aria-label="Nama tempat di Google Maps"
                                    />
                                ),
                            },
                            {
                                key: "maps_url",
                                label: "Link Google Maps",
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path("maps_url")}
                                        aria-label="Link Google Maps"
                                        type="url"
                                    />
                                ),
                            },
                        ]}
                    />
                </Section>

                <Section title="Media sosial & marketplace">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        {Object.entries(socialLabels).map(([key, label]) => (
                            <TextField
                                key={key}
                                form={form}
                                name={`social.${key}`}
                                label={label}
                                type="url"
                                placeholder="https://"
                            />
                        ))}
                    </SimpleGrid>
                </Section>

                <Section
                    title="SEO halaman"
                    description="Judul & deskripsi yang tampil di Google. Kosongkan untuk memakai default."
                >
                    <Accordion variant="separated" multiple>
                        {Object.entries(seoPages).map(([page, label]) => (
                            <Accordion.Item key={page} value={page}>
                                <Accordion.Control>{label}</Accordion.Control>
                                <Accordion.Panel>
                                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                                        {(["id", "en"] as const).map((l) => (
                                            <Stack key={l} gap="xs">
                                                <TextField
                                                    form={form}
                                                    name={`seo.${page}.${l}.title`}
                                                    label={`Judul (${l === "id" ? "Indonesia" : "English"})`}
                                                    maxLength={70}
                                                />
                                                <TextareaField
                                                    form={form}
                                                    name={`seo.${page}.${l}.description`}
                                                    label={`Deskripsi (${l === "id" ? "Indonesia" : "English"})`}
                                                    minRows={2}
                                                    maxLength={160}
                                                />
                                            </Stack>
                                        ))}
                                    </SimpleGrid>
                                </Accordion.Panel>
                            </Accordion.Item>
                        ))}
                    </Accordion>
                </Section>

                <Group
                    justify="flex-end"
                    className="sticky bottom-0 bg-(--mantine-color-body) py-2"
                >
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
