import { Head, Link, router, useForm } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid, Text } from '@mantine/core';
import { useEffect } from 'react';
import { DateField, PageHeader, Section, TextField } from '@/admin/components';
import { TimeField } from '../_parts/TimeField';

type Preview = {
    hours: number;
    day_label: string;
    weighted: number;
    problem: string | null;
} | null;

export default function CreateOvertime({
    defaults,
    preview,
    urls,
}: {
    defaults: { date: string };
    preview?: Preview;
    urls: { index: string; store: string; create: string };
}) {
    const form = useForm({
        date: defaults.date,
        start_time: '',
        end_time: '',
        reason: '',
    });
    const d = form.data;

    // Perhitungan jam dan batas aturan dimuat dari server tiap kali isian berubah.
    useEffect(() => {
        if (!d.date || !d.start_time || !d.end_time) {
            return;
        }

        const t = setTimeout(
            () =>
                router.get(
                    urls.create,
                    {
                        date: d.date,
                        start_time: d.start_time,
                        end_time: d.end_time,
                    },
                    {
                        only: ['preview'],
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                    },
                ),
            300,
        );

        return () => clearTimeout(t);
    }, [d.date, d.start_time, d.end_time, urls.create]);

    return (
        <>
            <Head title="Ajukan lembur" />
            <PageHeader
                title="Ajukan lembur"
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Lembur', url: urls.index },
                    { label: 'Ajukan' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.store);
                }}
            >
                <Section title="Pengajuan lembur">
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <DateField
                            form={form}
                            name="date"
                            label="Tanggal lembur"
                            required
                        />
                        <TextField
                            form={form}
                            name="reason"
                            label="Pekerjaan yang dilakukan"
                            required
                            maxLength={255}
                        />
                        <TimeField
                            form={form}
                            name="start_time"
                            label="Mulai"
                            required
                        />
                        <TimeField
                            form={form}
                            name="end_time"
                            label="Selesai"
                            required
                        />
                        <div className="sm:col-span-2">
                            <Text size="sm" fw={500}>
                                Perhitungan
                            </Text>
                            {!preview || !d.start_time || !d.end_time ? (
                                <Text size="sm" c="dimmed">
                                    Isi tanggal dan jam.
                                </Text>
                            ) : (
                                <>
                                    <Text size="sm">
                                        {preview.hours} jam ·{' '}
                                        {preview.day_label} · setara{' '}
                                        {preview.weighted} jam upah
                                    </Text>
                                    {preview.problem && (
                                        <Alert color="red" mt={6} p="xs">
                                            {preview.problem}
                                        </Alert>
                                    )}
                                </>
                            )}
                        </div>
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
