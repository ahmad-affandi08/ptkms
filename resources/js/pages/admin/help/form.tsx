import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    ActionButton,
    DateField,
    MultiSelectField,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    SwitchField,
    TextareaField,
    TextField,
} from '@/admin/components';

type Article = {
    title: string;
    summary: string;
    category: string;
    platform: string;
    permissions: string[];
    needs_employee: boolean;
    steps: string;
    tip: string;
    pages: string;
    starter: boolean;
    common: boolean;
    problem: boolean;
    announced_on: string;
    is_published: boolean;
    sort: number | '';
};

export default function HelpForm({
    article,
    options,
    urls,
}: {
    article: Article;
    options: {
        categories: Record<string, string>;
        platforms: Record<string, string>;
        permissions: { value: string; label: string }[];
    };
    urls: { index: string; save: string; destroy: string | null };
}) {
    const form = useForm(article);
    const editing = urls.destroy !== null;
    const title = editing ? 'Ubah artikel' : 'Tambah artikel';

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[
                    { label: 'Pusat Bantuan' },
                    { label: 'Kelola', url: urls.index },
                ]}
                actions={
                    urls.destroy && (
                        <ActionButton
                            label="Hapus"
                            url={urls.destroy}
                            method="delete"
                            confirm="Hapus artikel ini beserta penilaiannya?"
                        />
                    )
                }
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (editing) {
                        form.put(urls.save);
                    } else {
                        form.post(urls.save);
                    }
                }}
            >
                <Section title="Isi">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <TextField
                            form={form}
                            name="title"
                            label="Judul"
                            required
                            maxLength={150}
                            className="md:col-span-2"
                        />
                        <TextField
                            form={form}
                            name="summary"
                            label="Ringkasan satu kalimat"
                            maxLength={255}
                            className="md:col-span-2"
                        />
                        <TextareaField
                            form={form}
                            name="steps"
                            label="Langkah, satu per baris"
                            description="Nomor ditambahkan otomatis. Tulis **tebal** untuk nama tombol atau menu."
                            required
                            autosize
                            minRows={5}
                            className="md:col-span-2"
                        />
                        <TextareaField
                            form={form}
                            name="tip"
                            label="Catatan atau hal yang sering salah"
                            autosize
                            minRows={2}
                            className="md:col-span-2"
                        />
                    </SimpleGrid>
                </Section>
                <Section title="Siapa melihat dan di mana">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SelectField
                            form={form}
                            name="category"
                            label="Kategori"
                            options={options.categories}
                            required
                            allowDeselect={false}
                        />
                        <SelectField
                            form={form}
                            name="platform"
                            label="Tampil di"
                            options={options.platforms}
                            required
                            allowDeselect={false}
                        />
                        <MultiSelectField
                            form={form}
                            name="permissions"
                            label="Hanya untuk pemegang izin"
                            description="Kosong: semua pengguna. Salah satu izin sudah cukup."
                            options={options.permissions}
                            className="md:col-span-2"
                        />
                        <SwitchField
                            form={form}
                            name="needs_employee"
                            label="Hanya untuk akun yang terhubung data karyawan"
                        />
                        <TextareaField
                            form={form}
                            name="pages"
                            label="Halaman untuk tombol “?” (satu per baris)"
                            description="Awalan nama halaman, mis. admin/sales/invoices"
                            autosize
                            minRows={2}
                        />
                    </SimpleGrid>
                </Section>
                <Section title="Penempatan">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <SwitchField
                            form={form}
                            name="starter"
                            label="Tampil di “Mulai dari sini”"
                        />
                        <SwitchField
                            form={form}
                            name="common"
                            label="Tampil di “Paling sering dicari”"
                        />
                        <SwitchField
                            form={form}
                            name="problem"
                            label="Tampil di “Masalah yang sering”"
                        />
                        <SwitchField
                            form={form}
                            name="is_published"
                            label="Terbit (bisa dibaca pengguna)"
                        />
                        <DateField
                            form={form}
                            name="announced_on"
                            label="Umumkan di “Yang baru” sejak"
                            clearable
                        />
                        <NumberField
                            form={form}
                            name="sort"
                            label="Urutan"
                            min={0}
                            description="Angka kecil tampil lebih dulu."
                        />
                    </SimpleGrid>
                </Section>
                <Group justify="flex-end">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
