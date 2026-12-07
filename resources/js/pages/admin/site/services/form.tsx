import { useForm } from '@inertiajs/react';
import { SimpleGrid, Stack } from '@mantine/core';
import {
    RichTextField,
    Section,
    SwitchField,
    TextareaField,
    TextField,
} from '@/admin/components';
import {
    emptyLoc,
    emptySeo,
    FormPage,
    ImagesField,
    LocalizedTabs,
    PublicLink,
    SeoSection,
} from '@/pages/admin/site/_shared/parts';
import type {
    ExistingImage,
    FormUrls,
    Loc,
    SeoValue,
} from '@/pages/admin/site/_shared/parts';

type ServiceRecord = {
    title: Loc;
    excerpt: Loc;
    body: Loc;
    seo: SeoValue;
    is_published: boolean;
    public_url: string | null;
    images: ExistingImage[];
};

export default function Form({
    record,
    urls,
}: {
    record: ServiceRecord | null;
    urls: FormUrls;
}) {
    const form = useForm({
        title: record?.title ?? emptyLoc(),
        excerpt: record?.excerpt ?? emptyLoc(),
        body: record?.body ?? emptyLoc(),
        seo: record?.seo ?? emptySeo(),
        is_published: record?.is_published ?? true,
        images: [] as File[],
        keep_images: (record?.images ?? []).map((i) => i.id),
    });

    return (
        <FormPage
            form={form}
            urls={urls}
            label="Layanan"
            noun="layanan"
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
                                        label="Isi"
                                    />
                                </>
                            )}
                        />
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
                        <ImagesField
                            form={form}
                            existing={record?.images ?? []}
                        />
                    </Stack>
                </Section>
            </SimpleGrid>
            <SeoSection form={form} />
        </FormPage>
    );
}
