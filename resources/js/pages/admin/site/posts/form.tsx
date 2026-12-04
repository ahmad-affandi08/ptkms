import { useForm } from "@inertiajs/react";
import { SimpleGrid, Stack } from "@mantine/core";
import {
    DateField,
    RichTextField,
    Section,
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

type PostRecord = {
    title: Loc;
    excerpt: Loc;
    body: Loc;
    seo: SeoValue;
    published_at: string;
    public_url: string | null;
    images: ExistingImage[];
};

/** "YYYY-MM-DD HH:mm:00" waktu setempat, format DateField. */
function nowStamp(): string {
    const d = new Date();
    const p = (n: number) => String(n).padStart(2, "0");

    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:00`;
}

export default function Form({
    record,
    urls,
}: {
    record: PostRecord | null;
    urls: FormUrls;
}) {
    const form = useForm({
        title: record?.title ?? emptyLoc(),
        excerpt: record?.excerpt ?? emptyLoc(),
        body: record?.body ?? emptyLoc(),
        seo: record?.seo ?? emptySeo(),
        published_at: record ? record.published_at : nowStamp(),
        images: [] as File[],
        keep_images: (record?.images ?? []).map((i) => i.id),
    });

    return (
        <FormPage
            form={form}
            urls={urls}
            label="Artikel"
            noun="artikel"
            isNew={!record}
        >
            <SimpleGrid
                cols={{ base: 1, lg: 3 }}
                spacing={0}
                className="gap-x-4"
            >
                <div className="lg:col-span-2">
                    <Section>
                        <LocalizedTabs
                            form={form}
                            render={(l, primary) => (
                                <>
                                    <TextField
                                        form={form}
                                        name={`title.${l}`}
                                        label="Judul"
                                        required={primary}
                                        maxLength={200}
                                    />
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
                                        name={`body.${l}`}
                                        label="Isi artikel"
                                        required={primary}
                                        minHeight={260}
                                    />
                                </>
                            )}
                        />
                    </Section>
                </div>
                <Section>
                    <Stack gap="md">
                        <PublicLink url={record?.public_url} />
                        <DateField
                            form={form}
                            name="published_at"
                            label="Tanggal terbit"
                            time
                            description="Otomatis hari ini. Kosongkan untuk menyimpan sebagai draf, atau isi tanggal nanti untuk terbit terjadwal."
                        />
                        <ImagesField
                            form={form}
                            existing={record?.images ?? []}
                            label="Foto sampul"
                            max={1}
                        />
                    </Stack>
                </Section>
            </SimpleGrid>
            <SeoSection form={form} />
        </FormPage>
    );
}
