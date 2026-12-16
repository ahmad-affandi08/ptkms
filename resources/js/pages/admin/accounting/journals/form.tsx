import { Head, useForm } from '@inertiajs/react';
import { Button, Group, SimpleGrid, Text } from '@mantine/core';
import {
    DateField,
    LinesField,
    Money,
    MoneyField,
    PageHeader,
    Section,
    SelectField,
    TextField,
} from '@/admin/components';
import type { SelectOption } from '@/admin/lib/types';

type Line = {
    account_id: string;
    debit: number | '';
    credit: number | '';
    memo: string;
};

const blank = (): Line => ({ account_id: '', debit: '', credit: '', memo: '' });

export default function JournalForm({
    accounts,
    defaults,
    urls,
}: {
    accounts: SelectOption[];
    defaults: { date: string };
    urls: { index: string; store: string };
}) {
    const form = useForm({
        date: defaults.date,
        description: '',
        lines: [blank(), blank()] as Line[],
    });

    return (
        <>
            <Head title="Jurnal manual" />
            <PageHeader
                title="Jurnal manual"
                description="Saldo awal, penyesuaian, atau koreksi. Total debit harus sama dengan total kredit."
                breadcrumbs={[
                    { label: 'Keuangan & Akuntansi' },
                    { label: 'Jurnal', url: urls.index },
                    { label: 'Jurnal manual' },
                ]}
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.store);
                }}
            >
                <Section title="Jurnal">
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <DateField
                            form={form}
                            name="date"
                            label="Tanggal"
                            required
                        />
                        <TextField
                            form={form}
                            name="description"
                            label="Keterangan"
                            required
                            maxLength={200}
                        />
                    </SimpleGrid>
                </Section>
                <Section title="Baris jurnal">
                    <LinesField<Line>
                        form={form}
                        min={2}
                        newLine={blank}
                        columns={[
                            {
                                key: 'account',
                                label: 'Akun',
                                render: (c) => (
                                    <SelectField
                                        form={form}
                                        name={c.path('account_id')}
                                        options={accounts}
                                        aria-label="Akun"
                                        placeholder="Pilih akun"
                                    />
                                ),
                            },
                            {
                                key: 'debit',
                                label: 'Debit (Rp)',
                                width: 170,
                                render: (c) => (
                                    <MoneyField
                                        form={form}
                                        name={c.path('debit')}
                                        aria-label="Debit"
                                    />
                                ),
                            },
                            {
                                key: 'credit',
                                label: 'Kredit (Rp)',
                                width: 170,
                                render: (c) => (
                                    <MoneyField
                                        form={form}
                                        name={c.path('credit')}
                                        aria-label="Kredit"
                                    />
                                ),
                            },
                            {
                                key: 'memo',
                                label: 'Catatan',
                                render: (c) => (
                                    <TextField
                                        form={form}
                                        name={c.path('memo')}
                                        aria-label="Catatan"
                                    />
                                ),
                            },
                        ]}
                        footer={(lines) => <Balance lines={lines} />}
                    />
                </Section>
                <Group justify="flex-end">
                    <Button variant="default" component="a" href={urls.index}>
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Catat jurnal
                    </Button>
                </Group>
            </form>
        </>
    );
}

/** Keseimbangan hidup: debit, kredit, dan selisihnya. */
function Balance({ lines }: { lines: Line[] }) {
    const debit = lines.reduce((s, l) => s + (Number(l.debit) || 0), 0);
    const credit = lines.reduce((s, l) => s + (Number(l.credit) || 0), 0);
    const diff = Math.round((debit - credit) * 100) / 100;
    const balanced = diff === 0 && debit > 0;

    return (
        <Text size="sm" mt="xs">
            Debit <Money value={debit} /> · Kredit <Money value={credit} /> ·{' '}
            <Text span fw={600} c={balanced ? 'green.8' : 'orange.8'}>
                {balanced ? (
                    'seimbang'
                ) : (
                    <>
                        selisih <Money value={Math.abs(diff)} />
                    </>
                )}
            </Text>
        </Text>
    );
}
