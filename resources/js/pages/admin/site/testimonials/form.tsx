import { useForm } from "@inertiajs/react";
import { SimpleGrid, Stack } from "@mantine/core";
import {
    Section,
    SwitchField,
    TextareaField,
    TextField,
} from "@/admin/components";
import {
    emptyLoc,
    FormPage,
    LocalizedTabs,
} from "@/pages/admin/site/_shared/parts";
import type { FormUrls, Loc } from "@/pages/admin/site/_shared/parts";

type TestimonialRecord = {
    name: string;
    position: string;
    institution: string;
    quote: Loc;
    is_published: boolean;
};

export default function Form({
    record,
    urls,
}: {
    record: TestimonialRecord | null;
    urls: FormUrls;
}) {
    const form = useForm({
        name: record?.name ?? "",
        position: record?.position ?? "",
        institution: record?.institution ?? "",
        quote: record?.quote ?? emptyLoc(),
        is_published: record?.is_published ?? true,
    });

    return (
        <FormPage
            form={form}
            urls={urls}
            label="Testimoni"
            noun="testimoni"
            isNew={!record}
        >
            <Section>
                <Stack gap="md" className="max-w-3xl">
                    <SimpleGrid cols={{ base: 1, md: 3 }}>
                        <TextField
                            form={form}
                            name="name"
                            label="Nama"
                            required
                        />
                        <TextField
                            form={form}
                            name="position"
                            label="Jabatan"
                        />
                        <TextField
                            form={form}
                            name="institution"
                            label="Instansi / RS"
                        />
                    </SimpleGrid>
                    <LocalizedTabs
                        form={form}
                        render={(l, primary) => (
                            <TextareaField
                                form={form}
                                name={`quote.${l}`}
                                label="Testimoni"
                                required={primary}
                                minRows={4}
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
