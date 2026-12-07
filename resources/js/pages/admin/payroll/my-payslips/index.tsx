import { Head, Link } from '@inertiajs/react';
import { Badge, Table } from '@mantine/core';
import {
    DateText,
    EmptyState,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';

type Row = {
    id: number;
    period: string;
    net_pay: number;
    pay_date: string | null;
    paid: boolean;
    url: string;
};

export default function MyPayslips({
    name,
    rows,
}: {
    name: string;
    rows: Row[];
}) {
    return (
        <>
            <Head title="Slip Gaji Saya" />
            <PageHeader
                title="Slip Gaji Saya"
                description={name}
                breadcrumbs={[
                    { label: 'Penggajian' },
                    { label: 'Slip Gaji Saya' },
                ]}
            />
            {rows.length === 0 ? (
                <Section>
                    <EmptyState
                        title="Belum ada slip gaji"
                        description="Slip muncul di sini setelah gaji bulan itu disetujui. Kalau Anda merasa seharusnya sudah ada, hubungi SDM."
                        size="sm"
                    />
                </Section>
            ) : (
                <Section flush>
                    <Table.ScrollContainer minWidth={420}>
                        <Table fz="sm" horizontalSpacing="md" highlightOnHover>
                            <Table.Thead bg="gray.0">
                                <Table.Tr>
                                    <Table.Th>Periode</Table.Th>
                                    <Table.Th ta="right">Gaji bersih</Table.Th>
                                    <Table.Th>Tanggal bayar</Table.Th>
                                    <Table.Th />
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {rows.map((r) => (
                                    <Table.Tr key={r.id}>
                                        <Table.Td>
                                            <Link
                                                href={r.url}
                                                className="font-semibold"
                                            >
                                                {r.period}
                                            </Link>
                                        </Table.Td>
                                        <Table.Td ta="right">
                                            <Money value={r.net_pay} />
                                        </Table.Td>
                                        <Table.Td>
                                            {r.pay_date ? (
                                                <DateText value={r.pay_date} />
                                            ) : (
                                                '-'
                                            )}{' '}
                                            {r.paid && (
                                                <Badge color="green" size="sm">
                                                    Dibayar
                                                </Badge>
                                            )}
                                        </Table.Td>
                                        <Table.Td ta="right">
                                            <Link href={r.url}>Buka</Link>
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </Table.ScrollContainer>
                </Section>
            )}
        </>
    );
}
