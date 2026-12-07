import { useForm } from '@inertiajs/react';
import { SimpleGrid, Stack } from '@mantine/core';
import {
    NumberField,
    RichTextField,
    Section,
    SelectField,
    SwitchField,
    TextareaField,
    TextField,
} from '@/admin/components';
import {
    emptyLoc,
    FormPage,
    ImagesField,
    LocalizedTabs,
    PublicLink,
} from '@/pages/admin/site/_shared/parts';
import type {
    ExistingImage,
    FormUrls,
    Loc,
} from '@/pages/admin/site/_shared/parts';

type ProjectRecord = {
    title: Loc;
    excerpt: Loc;
    body: Loc;
    client: string;
    customer_id: string;
    location: string;
    year: number | '';
    is_published: boolean;
    public_url: string | null;
    images: ExistingImage[];
};

export default function Form({
    record,
    options,
    urls,
}: {
    record: ProjectRecord | null;
    options: { customers: Record<string, string> | null };
    urls: FormUrls;
}) {
    const form = useForm({
        title: record?.title ?? emptyLoc(),
        excerpt: record?.excerpt ?? emptyLoc(),
        body: record?.body ?? emptyLoc(),
        customer_id: record?.customer_id ?? '',
        client: record?.client ?? '',
        location: record?.location ?? '',
        year: (record?.year ?? new Date().getFullYear()) as number | '',
        is_published: record?.is_published ?? true,
        images: [] as File[],
        keep_images: (record?.images ?? []).map((i) => i.id),
    });

    return (
        <FormPage
            form={form}
            urls={urls}
            label="Proyek"
            noun="proyek"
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
                                        label="Cerita proyek"
                                    />
                                </>
                            )}
                        />
                    </Section>
                </div>
                <Section>
                    <Stack gap="md">
                        <PublicLink url={record?.public_url} />
                        {options.customers && (
                            <SelectField
                                form={form}
                                name="customer_id"
                                label="Pelanggan"
                                options={options.customers}
                                clearable
                                description="Pilih dari data pelanggan bila ada."
                            />
                        )}
                        <TextField
                            form={form}
                            name="client"
                            label="Klien / RS"
                            description="Kosongkan untuk memakai nama pelanggan di atas."
                        />
                        <TextField form={form} name="location" label="Lokasi" />
                        <NumberField
                            form={form}
                            name="year"
                            label="Tahun"
                            min={1990}
                            max={2100}
                            allowDecimal={false}
                            thousandSeparator=""
                        />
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
        </FormPage>
    );
}
