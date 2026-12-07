import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid } from '@mantine/core';
import {
    DateField,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';
import { TimeField } from '../_parts/TimeField';

export default function CreateCorrection({
    employees,
    defaults,
    limit,
    urls,
}: {
    employees: Record<string, string> | null;
    defaults: { employee_id: string; date: string };
    limit: { days: number; min: string | null; max: string };
    urls: { index: string; store: string };
}) {
    const form = useForm({
        employee_id: defaults.employee_id,
        date: defaults.date,
        reason: '',
        clock_in: '',
        clock_out: '',
    });

    return (
        <>
            <Head title="Ajukan koreksi absen" />
            <PageHeader
                title="Ajukan koreksi absen"
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Koreksi Absen', url: urls.index },
                    { label: 'Ajukan' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.store);
                }}
            >
                <Section title="Koreksi absen">
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        {employees && (
                            <div className="sm:col-span-2">
                                <SelectField
                                    form={form}
                                    name="employee_id"
                                    label="Karyawan"
                                    options={employees}
                                    description="SDM bisa mengajukan atas nama karyawan."
                                    required={!defaults.employee_id}
                                />
                            </div>
                        )}
                        <DateField
                            form={form}
                            name="date"
                            label="Tanggal"
                            required
                            minDate={limit.min ?? undefined}
                            maxDate={limit.max}
                            description={
                                limit.min
                                    ? `Koreksi paling lama ${limit.days} hari setelah kejadian.`
                                    : undefined
                            }
                        />
                        <TextField
                            form={form}
                            name="reason"
                            label="Alasan"
                            required
                            maxLength={200}
                            placeholder="Mis. lupa absen pulang, HP mati"
                        />
                        <TimeField
                            form={form}
                            name="clock_in"
                            label="Jam masuk seharusnya"
                        />
                        <TimeField
                            form={form}
                            name="clock_out"
                            label="Jam pulang seharusnya"
                        />
                    </SimpleGrid>
                </Section>
                <Group justify="flex-end">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Ajukan
                    </Button>
                </Group>
            </form>
        </>
    );
}
