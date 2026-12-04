import { useForm } from "@inertiajs/react";
import { Stack } from "@mantine/core";
import { Section, SwitchField, TextField } from "@/admin/components";
import {
    emptyLoc,
    FormPage,
    ImagesField,
    LocalizedTabs,
} from "@/pages/admin/site/_shared/parts";
import type {
    ExistingImage,
    FormUrls,
    Loc,
} from "@/pages/admin/site/_shared/parts";

type GalleryRecord = {
    caption: Loc;
    is_published: boolean;
    images: ExistingImage[];
};

export default function Form({
    record,
    urls,
}: {
    record: GalleryRecord | null;
    urls: FormUrls;
}) {
    const form = useForm({
        images: [] as File[],
        keep_images: (record?.images ?? []).map((i) => i.id),
        caption: record?.caption ?? emptyLoc(),
        is_published: record?.is_published ?? true,
    });

    return (
        <FormPage
            form={form}
            urls={urls}
            label="Galeri"
            noun="foto"
            isNew={!record}
        >
            <Section>
                <Stack gap="md" className="max-w-3xl">
                    <ImagesField
                        form={form}
                        existing={record?.images ?? []}
                        max={1}
                    />
                    <LocalizedTabs
                        form={form}
                        render={(l) => (
                            <TextField
                                form={form}
                                name={`caption.${l}`}
                                label="Keterangan"
                                maxLength={300}
                            />
                        )}
                    />
                    <SwitchField
                        form={form}
                        name="is_published"
                        label="Tampilkan"
                    />
                </Stack>
            </Section>
        </FormPage>
    );
}
