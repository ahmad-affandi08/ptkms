import { Head, Link, useForm } from '@inertiajs/react';
import {
    Button,
    Group,
    NativeSelect,
    ScrollArea,
    Table,
    Text,
} from '@mantine/core';
import { PageHeader } from '@/admin/components';

type Employee = {
    id: number;
    name: string;
    department: string | null;
    default: string | null;
    cells: Record<string, string>;
};

type Props = {
    week: string;
    range: string;
    days: { date: string; label: string }[];
    employees: Employee[];
    schedules: { value: string; label: string }[];
    urls: { save: string; prev: string; next: string; this: string };
};

function Roster({ week, range, days, employees, schedules, urls }: Props) {
    const form = useForm({
        week,
        cells: Object.fromEntries(
            employees.map((e) => [e.id, { ...e.cells }]),
        ) as Record<string, Record<string, string>>,
    });
    const options = [
        { value: '', label: 'Jadwal tetap' },
        { value: 'off', label: 'Libur' },
        ...schedules,
    ];
    const set = (id: number, date: string, value: string) =>
        form.setData('cells', {
            ...form.data.cells,
            [id]: { ...form.data.cells[id], [date]: value },
        });

    return (
        <>
            <Head title="Jadwal Shift" />
            <PageHeader
                title="Jadwal Shift"
                description="Pilih shift atau libur per karyawan per hari. Kosong (Jadwal tetap) berarti mengikuti jadwal kerja tetap karyawan. Karyawan yang jadwalnya berubah diberi tahu."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Jadwal Shift' }]}
                actions={
                    <Button
                        loading={form.processing}
                        onClick={() =>
                            form.put(urls.save, { preserveScroll: true })
                        }
                    >
                        Simpan jadwal
                    </Button>
                }
            />
            <Group justify="space-between" mb="sm">
                <Group gap="xs">
                    <Button
                        component={Link}
                        href={urls.prev}
                        variant="default"
                        size="xs"
                    >
                        Pekan lalu
                    </Button>
                    <Button
                        component={Link}
                        href={urls.this}
                        variant="default"
                        size="xs"
                    >
                        Pekan ini
                    </Button>
                    <Button
                        component={Link}
                        href={urls.next}
                        variant="default"
                        size="xs"
                    >
                        Pekan depan
                    </Button>
                </Group>
                <Text fw={600} size="sm">
                    {range}
                </Text>
            </Group>
            <ScrollArea>
                <Table withTableBorder withColumnBorders miw={980}>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th miw={170}>Karyawan</Table.Th>
                            {days.map((d) => (
                                <Table.Th key={d.date} miw={130}>
                                    {d.label}
                                </Table.Th>
                            ))}
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {employees.length === 0 && (
                            <Table.Tr>
                                <Table.Td colSpan={8}>
                                    <Text size="sm" c="dimmed">
                                        Belum ada karyawan aktif.
                                    </Text>
                                </Table.Td>
                            </Table.Tr>
                        )}
                        {employees.map((e) => (
                            <Table.Tr key={e.id}>
                                <Table.Td>
                                    <Text size="sm">{e.name}</Text>
                                    <Text size="xs" c="dimmed">
                                        {[e.department, e.default]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </Text>
                                </Table.Td>
                                {days.map((d) => (
                                    <Table.Td key={d.date}>
                                        <NativeSelect
                                            size="xs"
                                            aria-label={`${e.name} ${d.label}`}
                                            data={options}
                                            value={
                                                form.data.cells[e.id]?.[
                                                    d.date
                                                ] ?? ''
                                            }
                                            onChange={(ev) =>
                                                set(
                                                    e.id,
                                                    d.date,
                                                    ev.currentTarget.value,
                                                )
                                            }
                                        />
                                    </Table.Td>
                                ))}
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </ScrollArea>
        </>
    );
}

export default function ShiftRoster(props: Props) {
    return <Roster key={props.week} {...props} />;
}
