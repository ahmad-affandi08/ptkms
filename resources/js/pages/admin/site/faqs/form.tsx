import { useForm } from "@inertiajs/react";
import { Stack } from "@mantine/core";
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

type FaqRecord = {
    question: Loc;
    answer: Loc;
    is_published: boolean;
};

export default function Form({
    record,
    urls,
}: {
    record: FaqRecord | null;
    urls: FormUrls;
}) {
    const form = useForm({
        question: record?.question ?? emptyLoc(),
        answer: record?.answer ?? emptyLoc(),
        is_published: record?.is_published ?? true,
    });

    return (
        <FormPage
            form={form}
            urls={urls}
            label="FAQ"
            noun="FAQ"
            isNew={!record}
        >
            <Section>
                <Stack gap="md" className="max-w-3xl">
                    <LocalizedTabs
                        form={form}
                        render={(l, primary) => (
                            <>
                                <TextField
                                    form={form}
                                    name={`question.${l}`}
                                    label="Pertanyaan"
                                    required={primary}
                                />
                                <TextareaField
                                    form={form}
                                    name={`answer.${l}`}
                                    label="Jawaban"
                                    required={primary}
                                    minRows={4}
                                />
                            </>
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
