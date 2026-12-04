import { useForm } from "@inertiajs/react";
import { SimpleGrid, Stack } from "@mantine/core";
import {
    DateField,
    FileField,
    Section,
    SwitchField,
    TextField,
} from "@/admin/components";
import {
    emptyLoc,
    FormPage,
    LocalizedTabs,
} from "@/pages/admin/site/_shared/parts";
import type { FormUrls, Loc } from "@/pages/admin/site/_shared/parts";

type CertificateRecord = {
    title: Loc;
    number: string;
    issuer: string;
    valid_until: string;
    is_published: boolean;
    file_url: string | null;
};

export default function Form({
    record,
    urls,
}: {
    record: CertificateRecord | null;
    urls: FormUrls;
}) {
    const form = useForm({
        title: record?.title ?? emptyLoc(),
        number: record?.number ?? "",
        issuer: record?.issuer ?? "",
        valid_until: record?.valid_until ?? "",
        file: null as File | null,
        remove_file: false,
        is_published: record?.is_published ?? true,
    });

    return (
        <FormPage
            form={form}
            urls={urls}
            label="Legalitas & Sertifikat"
            noun="dokumen"
            isNew={!record}
        >
            <Section>
                <Stack gap="md" className="max-w-3xl">
                    <LocalizedTabs
                        form={form}
                        render={(l, primary) => (
                            <TextField
                                form={form}
                                name={`title.${l}`}
                                label="Nama dokumen"
                                required={primary}
                                maxLength={200}
                                placeholder="Izin Distribusi Alat Kesehatan (IDAK)"
                            />
                        )}
                    />
                    <SimpleGrid cols={{ base: 1, md: 3 }}>
                        <TextField form={form} name="number" label="Nomor" />
                        <TextField
                            form={form}
                            name="issuer"
                            label="Penerbit"
                            placeholder="Kementerian Kesehatan RI"
                        />
                        <DateField
                            form={form}
                            name="valid_until"
                            label="Berlaku sampai"
                            clearable
                        />
                    </SimpleGrid>
                    <FileField
                        form={form}
                        name="file"
                        label="File (PDF/gambar, opsional)"
                        accept="application/pdf,image/png,image/jpeg,image/webp"
                        current={
                            form.data.remove_file ? null : record?.file_url
                        }
                        description="Maksimal 10 MB."
                    />
                    {record?.file_url && (
                        <SwitchField
                            form={form}
                            name="remove_file"
                            label="Hapus berkas tersimpan"
                        />
                    )}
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
