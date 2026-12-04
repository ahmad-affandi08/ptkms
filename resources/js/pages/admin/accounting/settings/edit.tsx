import { Head, useForm } from "@inertiajs/react";
import { Button, Group, SimpleGrid } from "@mantine/core";
import {
    DateField,
    PageHeader,
    Section,
    SelectField,
} from "@/admin/components";
import type { SelectOption } from "@/admin/lib/types";

type Props = {
    values: Record<string, string>;
    accountFields: Record<string, string>;
    accounts: SelectOption[];
    urls: { update: string };
};

export default function AccountingSettings({
    values,
    accountFields,
    accounts,
    urls,
}: Props) {
    const form = useForm<Record<string, string>>(values);

    return (
        <>
            <Head title="Aturan Akuntansi" />
            <PageHeader
                title="Aturan Akuntansi"
                description="Periode pencatatan dan akun untuk jurnal otomatis."
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(urls.update, { preserveScroll: true });
                }}
            >
                <Section title="Periode">
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        <DateField
                            form={form}
                            name="start_date"
                            label="Mulai dicatat di sistem ini"
                            description="Dokumen bertanggal sebelum ini tidak dijurnalkan; saldonya dimasukkan sebagai jurnal saldo awal. Kosong = semua dokumen dijurnalkan."
                        />
                        <DateField
                            form={form}
                            name="locked_until"
                            label="Buku ditutup sampai"
                            description="Jurnal bertanggal sampai tanggal ini ditolak, termasuk dari dokumen. Isi akhir bulan yang sudah dikunci."
                        />
                    </SimpleGrid>
                </Section>
                <Section
                    title="Akun untuk jurnal otomatis"
                    description="Akun yang dipakai tiap jurnal yang dibuat dari faktur, tagihan, pembayaran, stok, dan voucher. Bagan akun diubah di Akuntansi › Bagan Akun."
                >
                    <SimpleGrid cols={{ base: 1, md: 2 }}>
                        {Object.entries(accountFields).map(([key, label]) => (
                            <SelectField
                                key={key}
                                form={form}
                                name={key}
                                label={label}
                                options={accounts}
                                required
                            />
                        ))}
                    </SimpleGrid>
                </Section>
                <Group justify="flex-end">
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
