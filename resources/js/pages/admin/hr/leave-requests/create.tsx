import { Head, Link, router, useForm } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid, Text } from '@mantine/core';
import { useEffect } from 'react';
import {
    DateField,
    FileField,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';

type Preview = {
    days: number;
    balance: number | null;
    problem: string | null;
    attachment_required: boolean;
} | null;

export default function CreateLeave({
    types,
    defaults,
    preview,
    urls,
}: {
    types: {
        value: string;
        label: string;
        basis: string | null;
        calendar: boolean;
    }[];
    defaults: { contact_phone: string };
    preview?: Preview;
    urls: { index: string; store: string; create: string };
}) {
    const form = useForm({
        leave_type_id: '',
        start_date: '',
        end_date: '',
        half_day: '',
        reason: '',
        contact_phone: defaults.contact_phone,
        attachments: [] as File[],
    });
    const d = form.data;
    const type = types.find((t) => t.value === d.leave_type_id);
    const single =
        d.start_date !== '' && d.start_date === d.end_date && !type?.calendar;

    // Hitungan hari dan saldo dimuat dari server (muat ulang sebagian) tiap kali isian berubah.
    useEffect(() => {
        if (!d.leave_type_id || !d.start_date || !d.end_date) {
            return;
        }

        const t = setTimeout(
            () =>
                router.get(
                    urls.create,
                    {
                        leave_type_id: d.leave_type_id,
                        start_date: d.start_date,
                        end_date: d.end_date,
                        half_day: single ? d.half_day : '',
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
    }, [
        d.leave_type_id,
        d.start_date,
        d.end_date,
        d.half_day,
        single,
        urls.create,
    ]);

    const ready = d.leave_type_id && d.start_date && d.end_date;

    return (
        <>
            <Head title="Ajukan cuti / izin" />
            <PageHeader
                title="Ajukan cuti / izin"
                breadcrumbs={[
                    { label: 'SDM' },
                    { label: 'Cuti & Izin', url: urls.index },
                    { label: 'Ajukan' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((data) => ({
                        ...data,
                        half_day: single ? data.half_day : '',
                    }));
                    form.post(urls.store, { forceFormData: true });
                }}
            >
                <Section title="Pengajuan">
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <div className="sm:col-span-2">
                            <SelectField
                                form={form}
                                name="leave_type_id"
                                label="Jenis"
                                required
                                options={types}
                                allowDeselect={false}
                                description={type?.basis ?? undefined}
                            />
                        </div>
                        <DateField
                            form={form}
                            name="start_date"
                            label="Mulai"
                            required
                        />
                        <DateField
                            form={form}
                            name="end_date"
                            label="Sampai"
                            required
                            minDate={d.start_date || undefined}
                        />
                        {single && (
                            <SelectField
                                form={form}
                                name="half_day"
                                label="Setengah hari"
                                placeholder="Tidak"
                                clearable
                                options={{
                                    am: 'Pagi (kerja siang)',
                                    pm: 'Siang (kerja pagi)',
                                }}
                            />
                        )}
                        <div className="sm:col-span-2">
                            <Text size="sm" fw={500}>
                                Perhitungan
                            </Text>
                            {!ready || !preview ? (
                                <Text size="sm" c="dimmed">
                                    Pilih jenis dan tanggal.
                                </Text>
                            ) : (
                                <>
                                    <Text size="sm">
                                        {preview.days} hari kerja
                                        {preview.balance !== null &&
                                            ` · sisa saldo ${preview.balance} hari`}
                                    </Text>
                                    {preview.problem && (
                                        <Alert color="red" mt={6} p="xs">
                                            {preview.problem}
                                        </Alert>
                                    )}
                                </>
                            )}
                        </div>
                        <div className="sm:col-span-2">
                            <TextField
                                form={form}
                                name="reason"
                                label="Alasan / keterangan"
                                maxLength={255}
                            />
                        </div>
                        <TextField
                            form={form}
                            name="contact_phone"
                            label="No. yang bisa dihubungi saat cuti"
                            type="tel"
                        />
                        <div className="sm:col-span-2">
                            <FileField
                                form={form}
                                name="attachments"
                                label="Lampiran (surat dokter, undangan, dsb.)"
                                multiple
                                maxSizeMb={5}
                                required={!!preview?.attachment_required}
                                accept="application/pdf,image/png,image/jpeg,image/webp"
                                description="Maksimal 3 berkas, 5 MB per berkas."
                            />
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
