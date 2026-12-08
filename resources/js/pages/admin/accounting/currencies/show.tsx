import { Head } from '@inertiajs/react';
import { Table, Text } from '@mantine/core';
import {
    ActionButton,
    DateText,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';

type Rate = { id: number; date: string; rate: number; delete_url: string };

export default function CurrencyShow({
    currency,
    rates,
    can_manage,
    today,
    urls,
}: {
    currency: {
        code: string;
        name: string;
        symbol: string;
        is_active: boolean;
    };
    rates: Rate[];
    can_manage: boolean;
    today: string;
    urls: { index: string; rate: string; update: string };
}) {
    return (
        <>
            <Head title={`Kurs ${currency.code}`} />
            <PageHeader
                title={`${currency.code} · ${currency.name}`}
                description={`Kurs harian ${currency.code} terhadap rupiah. Dokumen memakai kurs terbaru pada atau sebelum tanggalnya.`}
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Mata Uang & Kurs', url: urls.index },
                    { label: currency.code },
                ]}
                actions={
                    can_manage && (
                        <ActionButton
                            label="Isi kurs"
                            url={urls.rate}
                            icon="plus"
                            color="blue"
                            variant="filled"
                            modalTitle={`Kurs ${currency.code} (Rp per 1 ${currency.code})`}
                            fields={[
                                {
                                    name: 'rate_date',
                                    label: 'Tanggal',
                                    type: 'date',
                                    required: true,
                                    defaultValue: today,
                                    description:
                                        'Mengisi tanggal yang sama lagi mengganti kursnya.',
                                },
                                {
                                    name: 'rate',
                                    label: 'Kurs (Rp)',
                                    type: 'number',
                                    required: true,
                                },
                            ]}
                        />
                    )
                }
            />
            <Section flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Tanggal</Table.Th>
                            <Table.Th ta="right">Kurs (Rp)</Table.Th>
                            <Table.Th />
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {rates.length === 0 && (
                            <Table.Tr>
                                <Table.Td colSpan={3}>
                                    <Text size="sm" c="dimmed">
                                        Belum ada kurs. Dokumen dalam{' '}
                                        {currency.code} baru bisa dibuat setelah
                                        kursnya diisi (atau kursnya diketik di
                                        dokumen).
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        )}
                        {rates.map((r) => (
                            <Table.Tr key={r.id}>
                                <Table.Td>
                                    <DateText value={r.date} />
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={r.rate} decimals />
                                </Table.Td>
                                <Table.Td ta="right">
                                    {can_manage && (
                                        <ActionButton
                                            label="Hapus"
                                            url={r.delete_url}
                                            method="delete"
                                            icon="trash"
                                            color="red"
                                            size="xs"
                                            variant="subtle"
                                            iconOnly
                                            confirm="Hapus kurs tanggal ini? Dokumen yang sudah dibuat tetap memakai kursnya sendiri."
                                        />
                                    )}
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
        </>
    );
}
