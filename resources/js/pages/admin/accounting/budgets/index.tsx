import { Head, Link, useForm } from '@inertiajs/react';
import { Button, SimpleGrid, Table, Text } from '@mantine/core';
import {
    ActionButton,
    Money,
    NumberField,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';

type Row = {
    id: number;
    year: number;
    name: string;
    revenue: number;
    cost: number;
    url: string;
};

export default function BudgetsIndex({
    budgets,
    next_year,
    can_manage,
    urls,
}: {
    budgets: Row[];
    next_year: number;
    can_manage: boolean;
    urls: { store: string; report: string };
}) {
    const form = useForm({
        year: next_year as number | '',
        name: `Anggaran ${next_year}`,
        copy_from: '',
    });

    return (
        <>
            <Head title="Anggaran" />
            <PageHeader
                title="Anggaran"
                description="Anggaran tahunan per akun pendapatan, harga pokok, dan beban, dengan angka per bulan."
                actions={
                    <ActionButton
                        label="Realisasi anggaran"
                        url={urls.report}
                        method="get"
                        icon="chart-bar"
                    />
                }
            />
            {can_manage && (
                <Section title="Buat anggaran baru">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(urls.store);
                        }}
                    >
                        <SimpleGrid cols={{ base: 1, md: 3 }}>
                            <NumberField
                                form={form}
                                name="year"
                                label="Tahun"
                                min={2000}
                                max={2100}
                                decimalScale={0}
                                required
                            />
                            <TextField
                                form={form}
                                name="name"
                                label="Nama"
                                required
                                maxLength={120}
                            />
                            <SelectField
                                form={form}
                                name="copy_from"
                                label="Salin angka dari (opsional)"
                                options={budgets.map((b) => ({
                                    value: String(b.id),
                                    label: b.name,
                                }))}
                                clearable
                            />
                        </SimpleGrid>
                        <div className="mt-3 flex justify-end">
                            <Button type="submit" loading={form.processing}>
                                Buat anggaran
                            </Button>
                        </div>
                    </form>
                </Section>
            )}
            <Section title="Daftar anggaran" flush>
                <Table verticalSpacing="xs" horizontalSpacing="md" striped>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>Tahun</Table.Th>
                            <Table.Th>Nama</Table.Th>
                            <Table.Th ta="right">Pendapatan</Table.Th>
                            <Table.Th ta="right">Biaya (HPP + beban)</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {budgets.length === 0 && (
                            <Table.Tr>
                                <Table.Td colSpan={4}>
                                    <Text size="sm" c="dimmed">
                                        Belum ada anggaran.
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        )}
                        {budgets.map((b) => (
                            <Table.Tr key={b.id}>
                                <Table.Td>
                                    <Link href={b.url}>{b.year}</Link>
                                </Table.Td>
                                <Table.Td>{b.name}</Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={b.revenue} />
                                </Table.Td>
                                <Table.Td ta="right" className="tnum">
                                    <Money value={b.cost} />
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </Section>
        </>
    );
}
