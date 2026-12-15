import { Head, Link, router } from '@inertiajs/react';
import { Badge, Card, Checkbox, Group, Stack, Text } from '@mantine/core';
import { PageHeader } from '@/admin/components';

type Employee = {
    id: number;
    name: string;
    job_title: string | null;
    join_date: string | null;
    employee_url: string;
    done: number;
    total: number;
    tasks: { id: number; title: string; done: boolean; toggle_url: string }[];
};

export default function Onboarding({ employees }: { employees: Employee[] }) {
    return (
        <>
            <Head title="Onboarding" />
            <PageHeader
                title="Onboarding"
                description="Daftar yang harus beres untuk karyawan baru dari rekrutmen. Centang setiap butir saat selesai."
                breadcrumbs={[{ label: 'SDM' }, { label: 'Onboarding' }]}
            />
            {employees.length === 0 && (
                <Text c="dimmed" ta="center" mt="xl">
                    Belum ada karyawan baru. Daftar muncul saat kandidat
                    diterima di menu Rekrutmen.
                </Text>
            )}
            <Stack>
                {employees.map((e) => (
                    <Card key={e.id} withBorder>
                        <Group justify="space-between" mb="xs">
                            <div>
                                <Text
                                    fw={600}
                                    component={Link}
                                    href={e.employee_url}
                                >
                                    {e.name}
                                </Text>
                                <Text size="xs" c="dimmed">
                                    {[
                                        e.job_title,
                                        e.join_date &&
                                            `bergabung ${e.join_date}`,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </Text>
                            </div>
                            <Badge
                                color={e.done === e.total ? 'green' : 'orange'}
                            >
                                {e.done} dari {e.total}
                            </Badge>
                        </Group>
                        <Stack gap="xs">
                            {e.tasks.map((t) => (
                                <Checkbox
                                    key={t.id}
                                    label={t.title}
                                    checked={t.done}
                                    onChange={() =>
                                        router.post(
                                            t.toggle_url,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                />
                            ))}
                        </Stack>
                    </Card>
                ))}
            </Stack>
        </>
    );
}
