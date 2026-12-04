import { useForm } from "@inertiajs/react";
import { Stack } from "@mantine/core";
import { Section, TextField } from "@/admin/components";
import {
    emptyLoc,
    FormPage,
    LocalizedTabs,
} from "@/pages/admin/site/_shared/parts";
import type { FormUrls, Loc } from "@/pages/admin/site/_shared/parts";

export default function Form({
    record,
    urls,
}: {
    record: { name: Loc } | null;
    urls: FormUrls;
}) {
    const form = useForm({ name: record?.name ?? emptyLoc() });

    return (
        <FormPage
            form={form}
            urls={urls}
            label="Kategori Produk"
            noun="kategori"
            isNew={!record}
        >
            <Section>
                <Stack className="max-w-3xl">
                    <LocalizedTabs
                        form={form}
                        render={(l, primary) => (
                            <TextField
                                form={form}
                                name={`name.${l}`}
                                label="Nama"
                                required={primary}
                                maxLength={200}
                            />
                        )}
                    />
                </Stack>
            </Section>
        </FormPage>
    );
}
