import { Head, useForm } from '@inertiajs/react';
import { Badge, Button, Checkbox, Input, SimpleGrid } from '@mantine/core';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    NumberField,
    PageHeader,
    SwitchField,
    TextField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { MasterModal } from '../_parts/MasterModal';
import { TimeField } from '../_parts/TimeField';

type Row = {
    id: number;
    name: string;
    work_days: number[];
    days_label: string;
    start_time: string;
    end_time: string;
    break_minutes: number;
    late_tolerance_minutes: number;
    is_default: boolean;
    weekly_hours: number;
    update_url: string;
    destroy_url: string | null;
};

function ScheduleModal({
    row,
    storeUrl,
    days,
    onClose,
}: {
    row: Row | null;
    storeUrl: string;
    days: Record<string, string>;
    onClose: () => void;
}) {
    const form = useForm({
        name: row?.name ?? '',
        work_days: (row?.work_days ?? [1, 2, 3, 4, 5]).map(String),
        start_time: row?.start_time ?? '08:00',
        end_time: row?.end_time ?? '17:00',
        break_minutes: (row?.break_minutes ?? 60) as number | '',
        late_tolerance_minutes: (row?.late_tolerance_minutes ?? 0) as
            | number
            | '',
        is_default: row?.is_default ?? false,
    });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <MasterModal
            title={row ? 'Ubah jadwal kerja' : 'Tambah jadwal kerja'}
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                row
                    ? form.put(row.update_url, done)
                    : form.post(storeUrl, done)
            }
        >
            <TextField
                form={form}
                name="name"
                label="Nama jadwal"
                required
                maxLength={100}
            />
            <Checkbox.Group
                label="Hari kerja"
                required
                description="Batas hukum: 40 jam seminggu (UU 13/2003 Pasal 77). Contoh: 5 hari x 8 jam kerja, atau 6 hari x 7 jam."
                value={form.data.work_days}
                onChange={(v) => {
                    form.setData('work_days', v);
                    form.clearErrors('work_days');
                }}
                error={form.errors.work_days}
            >
                <SimpleGrid cols={{ base: 2, sm: 4 }} mt="xs">
                    {Object.entries(days).map(([value, label]) => (
                        <Checkbox key={value} value={value} label={label} />
                    ))}
                </SimpleGrid>
            </Checkbox.Group>
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                <TimeField
                    form={form}
                    name="start_time"
                    label="Jam masuk"
                    required
                />
                <TimeField
                    form={form}
                    name="end_time"
                    label="Jam pulang"
                    required
                />
                <NumberField
                    form={form}
                    name="break_minutes"
                    label="Istirahat (menit)"
                    required
                    min={0}
                    max={240}
                    decimalScale={0}
                    description="Dikurangkan dari jam kerja; paling sedikit 30 menit setelah 4 jam kerja berturut-turut."
                />
                <NumberField
                    form={form}
                    name="late_tolerance_minutes"
                    label="Toleransi terlambat (menit)"
                    required
                    min={0}
                    max={120}
                    decimalScale={0}
                />
            </SimpleGrid>
            <Input.Wrapper>
                <SwitchField
                    form={form}
                    name="is_default"
                    label="Jadwal bawaan karyawan baru"
                />
            </Input.Wrapper>
        </MasterModal>
    );
}

const columns: Column<Row>[] = [
    { key: 'name', label: 'Jadwal', sortable: true },
    { key: 'days_label', label: 'Hari' },
    {
        key: 'start_time',
        label: 'Jam',
        render: (r) => `${r.start_time} – ${r.end_time}`,
    },
    {
        key: 'weekly_hours',
        label: 'Jam/minggu',
        align: 'right',
        hideOnMobile: true,
    },
    {
        key: 'is_default',
        label: 'Bawaan',
        render: (r) =>
            r.is_default ? (
                <Badge color="green" variant="light">
                    Bawaan
                </Badge>
            ) : (
                '-'
            ),
    },
];

export default function WorkSchedules({
    table,
    options,
    urls,
}: {
    table: Paginated<Row>;
    options: { days: Record<string, string> };
    urls: { store: string };
}) {
    const [editing, setEditing] = useState<Row | 'new' | null>(null);

    return (
        <>
            <Head title="Jadwal Kerja" />
            <PageHeader
                title="Jadwal Kerja"
                description="Hari dan jam kerja karyawan."
                breadcrumbs={[
                    { label: 'Pengaturan SDM' },
                    { label: 'Jadwal Kerja' },
                ]}
                actions={
                    <Button onClick={() => setEditing('new')}>Tambah</Button>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari jadwal…"
                emptyText="Belum ada jadwal kerja."
                rowActions={(r) => (
                    <>
                        <Button
                            size="xs"
                            variant="default"
                            onClick={() => setEditing(r)}
                        >
                            Ubah
                        </Button>
                        {r.destroy_url && (
                            <ActionButton
                                label="Hapus"
                                url={r.destroy_url}
                                method="delete"
                                iconOnly
                                icon="trash"
                                confirm={`Hapus jadwal ${r.name}?`}
                            />
                        )}
                    </>
                )}
            />
            {editing && (
                <ScheduleModal
                    key={editing === 'new' ? 'new' : editing.id}
                    row={editing === 'new' ? null : editing}
                    storeUrl={urls.store}
                    days={options.days}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
