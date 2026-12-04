import { Head, Link } from '@inertiajs/react';
import { Anchor, Button } from '@mantine/core';
import {
    ActionButton,
    DateText,
    KeyValue,
    Money,
    PageHeader,
    Section,
    StatusBadge,
} from '@/admin/components';
import { DocTable, QUOTATION_STATUS, STAGE_STATUS } from '../shared';

type Props = {
    opportunity: {
        id: number;
        title: string;
        stage: string;
        amount: number;
        expected_close: string | null;
        source: string | null;
        lost_reason: string | null;
        owner: string | null;
        open: boolean;
        customer: { name: string; url: string | null };
    };
    quotations: {
        id: number;
        number: string;
        status: string;
        total: number;
        url: string;
    }[];
    stages: Record<string, string>;
    urls: {
        index: string;
        quote_url: string | null;
        stage_url: string | null;
        edit_url: string | null;
    };
};

export default function OpportunityShow({
    opportunity: o,
    quotations,
    stages,
    urls,
}: Props) {
    return (
        <>
            <Head title={o.title} />
            <PageHeader
                title={o.title}
                breadcrumbs={[
                    { label: 'Penjualan' },
                    { label: 'Prospek & Pipeline', url: urls.index },
                    { label: o.title },
                ]}
                actions={
                    <>
                        {urls.quote_url && (
                            <ActionButton
                                label="Buat penawaran"
                                url={urls.quote_url}
                                method="get"
                                icon="file-text"
                            />
                        )}
                        {urls.stage_url && (
                            <ActionButton
                                label="Pindah tahap"
                                url={urls.stage_url}
                                icon="arrows-exchange"
                                fields={[
                                    {
                                        name: 'stage',
                                        label: 'Tahap baru',
                                        type: 'select',
                                        required: true,
                                        options: Object.fromEntries(
                                            Object.entries(stages).filter(
                                                ([k]) => k !== o.stage,
                                            ),
                                        ),
                                    },
                                    {
                                        name: 'lost_reason',
                                        label: 'Alasan kalah',
                                        description:
                                            'Wajib bila tahap barunya Kalah.',
                                    },
                                ]}
                            />
                        )}
                        {urls.edit_url && (
                            <Button component={Link} href={urls.edit_url}>
                                Ubah
                            </Button>
                        )}
                    </>
                }
            />
            <Section title="Ringkasan">
                <KeyValue
                    columns={3}
                    items={[
                        {
                            label: 'Pelanggan',
                            value: o.customer.url ? (
                                <Anchor component={Link} href={o.customer.url}>
                                    {o.customer.name}
                                </Anchor>
                            ) : (
                                o.customer.name
                            ),
                        },
                        {
                            label: 'Tahap',
                            value: (
                                <StatusBadge
                                    value={o.stage}
                                    map={STAGE_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Perkiraan nilai',
                            value: <Money value={o.amount} />,
                        },
                        {
                            label: 'Perkiraan closing',
                            value: o.expected_close ? (
                                <DateText value={o.expected_close} long />
                            ) : null,
                        },
                        { label: 'Sumber', value: o.source },
                        { label: 'Sales', value: o.owner },
                        ...(o.lost_reason
                            ? [
                                  {
                                      label: 'Alasan kalah',
                                      value: o.lost_reason,
                                      wide: true,
                                  },
                              ]
                            : []),
                    ]}
                />
            </Section>
            <Section title="Penawaran terkait" flush>
                <DocTable
                    rows={quotations}
                    empty="Belum ada penawaran untuk prospek ini."
                    columns={[
                        {
                            label: 'Nomor',
                            render: (r) => (
                                <Anchor component={Link} href={r.url}>
                                    {r.number}
                                </Anchor>
                            ),
                        },
                        {
                            label: 'Status',
                            render: (r) => (
                                <StatusBadge
                                    value={r.status}
                                    map={QUOTATION_STATUS}
                                />
                            ),
                        },
                        {
                            label: 'Total',
                            align: 'right',
                            render: (r) => <Money value={r.total} />,
                        },
                    ]}
                />
            </Section>
        </>
    );
}
