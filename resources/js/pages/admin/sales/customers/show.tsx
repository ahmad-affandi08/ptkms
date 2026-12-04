import { Head, Link } from '@inertiajs/react';
import { Badge, Button } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { CUSTOMER_STATUS, DocTable } from '../shared';

type Contact = {
    id: number;
    name: string;
    position: string | null;
    phone: string | null;
    email: string | null;
    is_primary: boolean;
    update_url: string | null;
    delete_url: string | null;
};

type Activity = {
    id: number;
    happened_at: string;
    type: string;
    summary: string;
    user: string | null;
    next_follow_up: string | null;
    follow_up_done: boolean;
};

type Props = {
    customer: {
        id: number;
        code: string;
        name: string;
        type: string;
        status: string;
        address: string | null;
        city: string | null;
        province: string | null;
        phone: string | null;
        email: string | null;
        npwp: string | null;
        payment_terms_days: number;
        credit_limit: number | null;
        owner: string | null;
        billing_address: string | null;
        notes: string | null;
        outstanding: number | null;
    };
    contacts: Contact[];
    activities: Activity[];
    activityTypes: Record<string, string>;
    urls: {
        index: string;
        edit: string | null;
        contacts_store: string | null;
        activities_store: string | null;
        quote: string | null;
    };
};

const contactFields = (c?: Contact) => [
    {
        name: 'name',
        label: 'Nama',
        required: true,
        defaultValue: c?.name ?? '',
    },
    { name: 'position', label: 'Jabatan', defaultValue: c?.position ?? '' },
    {
        name: 'phone',
        label: 'Telepon / WhatsApp',
        defaultValue: c?.phone ?? '',
    },
    { name: 'email', label: 'Email', defaultValue: c?.email ?? '' },
    {
        name: 'is_primary',
        label: 'Kontak utama',
        type: 'switch' as const,
        defaultValue: c?.is_primary ?? false,
    },
];

export default function CustomerShow({
    customer: c,
    contacts,
    activities,
    activityTypes,
    urls,
}: Props) {
    return (
        <>
            <Head title={c.name} />
            <PageHeader
                title={c.name}
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Pelanggan', url: urls.index },
                    { label: c.code },
                ]}
                actions={
                    <>
                        {urls.quote && (
                            <Button
                                component={Link}
                                href={urls.quote}
                                variant="default"
                            >
                                Buat penawaran
                            </Button>
                        )}
                        {urls.edit && (
                            <Button component={Link} href={urls.edit}>
                                Ubah
                            </Button>
                        )}
                    </>
                }
            />
            <Section title="Data pelanggan">
                <KeyValue
                    columns={3}
                    items={[
                        { label: 'Kode', value: c.code },
                        { label: 'Jenis', value: c.type },
                        {
                            label: 'Status',
                            value: (
                                <StatusBadge
                                    value={c.status}
                                    map={CUSTOMER_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Alamat',
                            value: [c.address, c.city, c.province]
                                .filter(Boolean)
                                .join(', '),
                            wide: true,
                        },
                        { label: 'Telepon', value: c.phone },
                        { label: 'Email', value: c.email },
                        { label: 'NPWP', value: c.npwp },
                        {
                            label: 'Termin pembayaran',
                            value: `${c.payment_terms_days} hari`,
                        },
                        ...(c.credit_limit !== null
                            ? [
                                  {
                                      label: 'Batas kredit',
                                      value: <Money value={c.credit_limit} />,
                                  },
                              ]
                            : []),
                        { label: 'Sales penanggung jawab', value: c.owner },
                        ...(c.outstanding !== null
                            ? [
                                  {
                                      label: 'Piutang berjalan',
                                      value: <Money value={c.outstanding} />,
                                  },
                              ]
                            : []),
                        {
                            label: 'Alamat penagihan',
                            value: c.billing_address,
                            wide: true,
                        },
                        { label: 'Catatan', value: c.notes, wide: true },
                    ]}
                />
            </Section>
            <Section
                title="Kontak"
                flush
                actions={
                    urls.contacts_store && (
                        <ActionButton
                            label="Tambah kontak"
                            url={urls.contacts_store}
                            icon="plus"
                            size="xs"
                            fields={contactFields()}
                        />
                    )
                }
            >
                <DocTable
                    rows={contacts}
                    empty="Belum ada kontak."
                    columns={[
                        {
                            label: 'Nama',
                            render: (r) => (
                                <div>
                                    {r.name}
                                    {r.position && (
                                        <div className="text-xs text-stone-500">
                                            {r.position}
                                        </div>
                                    )}
                                </div>
                            ),
                        },
                        { label: 'Telepon', render: (r) => r.phone ?? '—' },
                        { label: 'Email', render: (r) => r.email ?? '—' },
                        {
                            label: 'Utama',
                            render: (r) =>
                                r.is_primary ? (
                                    <Badge variant="light" color="green">
                                        Utama
                                    </Badge>
                                ) : (
                                    ''
                                ),
                        },
                        {
                            label: '',
                            align: 'right',
                            render: (r) =>
                                r.update_url &&
                                r.delete_url && (
                                    <span className="inline-flex gap-1">
                                        <ActionButton
                                            label="Ubah"
                                            url={r.update_url}
                                            method="put"
                                            icon="pencil"
                                            iconOnly
                                            size="xs"
                                            fields={contactFields(r)}
                                            modalTitle="Ubah kontak"
                                        />
                                        <ActionButton
                                            label="Hapus"
                                            url={r.delete_url}
                                            method="delete"
                                            icon="trash"
                                            iconOnly
                                            size="xs"
                                            confirm={`Hapus kontak ${r.name}?`}
                                        />
                                    </span>
                                ),
                        },
                    ]}
                />
            </Section>
            <Section
                title="Aktivitas & tindak lanjut"
                flush
                actions={
                    urls.activities_store && (
                        <ActionButton
                            label="Catat aktivitas"
                            url={urls.activities_store}
                            icon="plus"
                            size="xs"
                            fields={[
                                {
                                    name: 'type',
                                    label: 'Jenis',
                                    type: 'select',
                                    options: activityTypes,
                                    required: true,
                                    defaultValue: 'call',
                                },
                                {
                                    name: 'summary',
                                    label: 'Ringkasan',
                                    required: true,
                                },
                                {
                                    name: 'next_follow_up',
                                    label: 'Tindak lanjut berikutnya',
                                    type: 'date',
                                    description:
                                        'Anda diingatkan pada tanggal ini.',
                                },
                            ]}
                        />
                    )
                }
            >
                <DocTable
                    rows={activities}
                    empty="Belum ada aktivitas."
                    columns={[
                        {
                            label: 'Waktu',
                            render: (r) => (
                                <DateText value={r.happened_at} time />
                            ),
                        },
                        {
                            label: 'Jenis',
                            render: (r) => (
                                <Badge variant="light" color="gray">
                                    {activityTypes[r.type] ?? r.type}
                                </Badge>
                            ),
                        },
                        { label: 'Ringkasan', render: (r) => r.summary },
                        { label: 'Oleh', render: (r) => r.user ?? '—' },
                        {
                            label: 'Tindak lanjut',
                            render: (r) =>
                                r.next_follow_up ? (
                                    <>
                                        <DateText value={r.next_follow_up} />
                                        {r.follow_up_done && (
                                            <span className="text-xs text-stone-500">
                                                {' '}
                                                (selesai)
                                            </span>
                                        )}
                                    </>
                                ) : (
                                    '—'
                                ),
                        },
                    ]}
                />
            </Section>
        </>
    );
}
