import { Head, router } from '@inertiajs/react';
import { Select, Table, Text } from '@mantine/core';
import { ActionButton, PageHeader, Section } from '@/admin/components';
import { ReportHeader } from '@/admin/components';

type Row = { id: number; name: string; department: string | null } & Record<
    string,
    string | number | null
>;

export default function AttendanceRecap({
    month,
    department,
    months,
    departments,
    columns,
    rows,
    urls,
}: {
    month: string;
    department: string;
    months: Record<string, string>;
    departments: Record<string, string>;
    columns: Record<string, string>;
    rows: Row[];
    urls: { index: string; export: string };
}) {
    const go = (next: { month?: string; department?: string }) =>
        router.get(
            urls.index,
            {
                month: next.month ?? month,
                department: (next.department ?? department) || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title="Rekap Absensi" />
            <PageHeader
                printable
                title="Rekap Absensi Bulanan"
                description="Angka ini yang dipakai penggajian (potongan alfa, lembur)."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Rekap Absensi' }]}
                actions={
                    <ActionButton
                        label="Unduh CSV"
                        url={urls.export}
                        method="get"
                        newTab
                        icon="download"
                    />
                }
            />
            <div className="mb-3 flex flex-wrap gap-2 print:hidden">
                <Select
                    aria-label="Bulan"
                    data={Object.entries(months).map(([value, label]) => ({
                        value,
                        label,
                    }))}
                    value={month}
                    allowDeselect={false}
                    onChange={(v) => v && go({ month: v })}
                    w={{ base: '100%', sm: 200 }}
                />
                <Select
                    aria-label="Departemen"
                    placeholder="Semua departemen"
                    searchable
                    nothingFoundMessage="Tidak ditemukan"
                    data={Object.entries(departments).map(([value, label]) => ({
                        value,
                        label,
                    }))}
                    value={department || null}
                    clearable
                    onChange={(v) => go({ department: v ?? '' })}
                    w={{ base: '100%', sm: 220 }}
                />
            </div>
            <ReportHeader
                title="Rekap Absensi"
                label={months[month] ?? month}
            />
            <Section flush>
                <Table.ScrollContainer minWidth={900}>
                    <Table fz="sm" horizontalSpacing="sm" stickyHeader>
                        <Table.Thead bg="gray.0">
                            <Table.Tr>
                                <Table.Th>Karyawan</Table.Th>
                                {Object.values(columns).map((label) => (
                                    <Table.Th
                                        key={label}
                                        ta="right"
                                        className="whitespace-nowrap"
                                    >
                                        {label}
                                    </Table.Th>
                                ))}
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {rows.length === 0 ? (
                                <Table.Tr>
                                    <Table.Td
                                        colSpan={
                                            Object.keys(columns).length + 1
                                        }
                                    >
                                        <Text size="sm" c="dimmed" p="sm">
                                            Belum ada karyawan.
                                        </Text>
                                    </Table.Td>
                                </Table.Tr>
                            ) : (
                                rows.map((r) => (
                                    <Table.Tr key={r.id}>
                                        <Table.Td className="whitespace-nowrap">
                                            <strong>{r.name}</strong>
                                            <br />
                                            <span className="text-stone-500">
                                                {r.department}
                                            </span>
                                        </Table.Td>
                                        {Object.keys(columns).map((key) => (
                                            <Table.Td
                                                key={key}
                                                ta="right"
                                                className={`tnum whitespace-nowrap ${key === 'absent' && r[key] ? 'font-semibold text-red-700' : ''}`}
                                            >
                                                {r[key] || '–'}
                                            </Table.Td>
                                        ))}
                                    </Table.Tr>
                                ))
                            )}
                        </Table.Tbody>
                    </Table>
                </Table.ScrollContainer>
            </Section>
            <Text size="xs" c="dimmed">
                Alfa dihitung untuk hari kerja yang sudah lewat tanpa absen dan
                tanpa cuti/izin disetujui. Hari ini belum dihitung. Lembur hanya
                yang sudah disetujui.
            </Text>
        </>
    );
}
