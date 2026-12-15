import { Head, Link, useForm } from '@inertiajs/react';
import { Anchor, Button, Group, SimpleGrid } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    PageHeader,
    Section,
    SelectField,
    StatusBadge,
    TextareaField,
    useCan,
} from '@/admin/components';
import { STATUS } from '@/pages/admin/site/_shared/parts';

type Inquiry = {
    id: number;
    created_at: string;
    name: string;
    institution: string | null;
    email: string;
    phone: string | null;
    wa_url: string | null;
    topic: string;
    product: string | null;
    message: string;
    status: string;
    notes: string;
};

type Urls = {
    index: string;
    update: string;
    destroy: string;
    done: string;
    lead: string;
    service: string;
};

export default function Show({
    inquiry,
    statuses,
    opportunity_url,
    report_url,
    can_service,
    can_lead,
    urls,
}: {
    inquiry: Inquiry;
    statuses: Record<string, string>;
    opportunity_url: string | null;
    report_url: string | null;
    can_service: boolean;
    can_lead: boolean;
    urls: Urls;
}) {
    const { can } = useCan();
    const form = useForm({ status: inquiry.status, notes: inquiry.notes });

    return (
        <>
            <Head title={`Pesan dari ${inquiry.name}`} />
            <PageHeader
                title={`Pesan dari ${inquiry.name}`}
                breadcrumbs={[
                    { label: 'Pesan Masuk', url: urls.index },
                    { label: inquiry.name },
                ]}
                actions={
                    <>
                        {can_lead && can('penjualan.kelola') && (
                            <ActionButton
                                label="Jadikan prospek"
                                url={urls.lead}
                                icon="user-plus"
                                confirm="Membuat pelanggan (bila belum terdaftar) dan prospek atas nama Anda."
                            />
                        )}
                        {can_service && (
                            <ActionButton
                                label="Buat laporan servis"
                                url={urls.service}
                                icon="tool"
                                confirm="Membuat laporan servis baru dari permintaan ini, lalu Anda tinggal menugaskannya ke teknisi."
                            />
                        )}
                        {report_url && (
                            <Button
                                component={Link}
                                href={report_url}
                                variant="default"
                            >
                                Buka laporan servis
                            </Button>
                        )}
                        {opportunity_url && (
                            <Button
                                component={Link}
                                href={opportunity_url}
                                variant="default"
                            >
                                Buka prospek
                            </Button>
                        )}
                        {inquiry.status !== 'done' && (
                            <ActionButton
                                label="Tandai selesai"
                                url={urls.done}
                                icon="check"
                                color="green"
                            />
                        )}
                        <ActionButton
                            label="Hapus"
                            url={urls.destroy}
                            method="delete"
                            icon="trash"
                            confirm="Hapus pesan ini?"
                        />
                    </>
                }
            />
            <Section title="Pesan">
                <KeyValue
                    columns={2}
                    items={[
                        { label: 'Nama', value: inquiry.name },
                        { label: 'Instansi', value: inquiry.institution },
                        {
                            label: 'Email',
                            value: (
                                <Anchor href={`mailto:${inquiry.email}`}>
                                    {inquiry.email}
                                </Anchor>
                            ),
                        },
                        {
                            label: 'Telepon / WA',
                            value: inquiry.wa_url ? (
                                <Anchor
                                    href={inquiry.wa_url}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    {inquiry.phone}
                                </Anchor>
                            ) : null,
                        },
                        { label: 'Keperluan', value: inquiry.topic },
                        { label: 'Produk', value: inquiry.product },
                        {
                            label: 'Masuk',
                            value: <DateText value={inquiry.created_at} time />,
                        },
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={inquiry.status}
                                    map={STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Pesan',
                            value: (
                                <div className="whitespace-pre-wrap">
                                    {inquiry.message}
                                </div>
                            ),
                            wide: true,
                        },
                    ]}
                />
            </Section>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(urls.update, { preserveScroll: true });
                }}
            >
                <Section title="Tindak lanjut">
                    <SimpleGrid cols={1}>
                        <SelectField
                            form={form}
                            name="status"
                            label="Status"
                            required
                            options={statuses}
                            allowDeselect={false}
                        />
                        <TextareaField
                            form={form}
                            name="notes"
                            label="Catatan internal"
                            minRows={3}
                        />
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
