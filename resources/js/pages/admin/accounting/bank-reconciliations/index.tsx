import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, SimpleGrid } from '@mantine/core';
import {
    DataTable,
    DateField,
    DateText,
    Money,
    MoneyField,
    PageHeader,
    Section,
    SelectField,
    StatusBadge,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated, StatusMap } from '@/admin/lib/types';

type Row = {
    id: number;
    account: string;
    statement_date: string;
    statement_balance: number;
    status: string;
    difference: number;
    url: string;
};

type AccountOption = {
    value: string;
    label: string;
    opening_balance: number | null;
    last_date: string | null;
    has_draft: boolean;
};

const STATUS: StatusMap = {
    draft: { label: 'Berjalan', color: 'orange' },
    completed: { label: 'Selesai', color: 'green' },
};

const columns: Column<Row>[] = [
    {
        key: 'account',
        label: 'Akun bank',
        render: (r) => <Link href={r.url}>{r.account}</Link>,
    },
    {
        key: 'statement_date',
        label: 'Rekening koran per',
        sortable: true,
        render: (r) => <DateText value={r.statement_date} />,
    },
    {
        key: 'statement_balance',
        label: 'Saldo akhir',
        align: 'right',
        render: (r) => <Money value={r.statement_balance} />,
    },
    {
        key: 'difference',
        label: 'Selisih',
        align: 'right',
        render: (r) =>
            r.status === 'draft' ? <Money value={r.difference} /> : '-',
    },
    {
        key: 'status',
        label: 'Status',
        sortable: true,
        render: (r) => <StatusBadge value={r.status} map={STATUS} />,
    },
];

export default function BankReconciliations({
    table,
    filterOptions,
    accounts,
    can_manage,
    urls,
}: {
    table: Paginated<Row>;
    filterOptions: {
        status: Record<string, string>;
        account_id: Record<string, string>;
    };
    accounts: AccountOption[];
    can_manage: boolean;
    urls: { store: string };
}) {
    const form = useForm({
        account_id: '',
        statement_date: new Date().toISOString().slice(0, 10),
        statement_balance: '' as number | '',
        opening_balance: 0 as number | '',
    });
    const account = accounts.find((a) => a.value === form.data.account_id);

    return (
        <>
            <Head title="Rekonsiliasi Bank" />
            <PageHeader
                title="Rekonsiliasi Bank"
                description="Cocokkan mutasi rekening koran dengan akun bank di buku. Baris yang sudah muncul di rekening koran ditandai sampai selisihnya nol."
            />
            {can_manage && (
                <Section title="Mulai rekonsiliasi">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(urls.store);
                        }}
                    >
                        <SimpleGrid cols={{ base: 1, md: 2 }}>
                            <SelectField
                                form={form}
                                name="account_id"
                                label="Akun bank"
                                options={accounts.map((a) => ({
                                    value: a.value,
                                    label: a.label,
                                }))}
                                required
                            />
                            <DateField
                                form={form}
                                name="statement_date"
                                label="Rekening koran per tanggal"
                                required
                            />
                            <MoneyField
                                form={form}
                                name="statement_balance"
                                label="Saldo akhir menurut rekening koran"
                                required
                            />
                            {account &&
                                (account.opening_balance === null ? (
                                    <MoneyField
                                        form={form}
                                        name="opening_balance"
                                        label="Saldo awal rekening koran"
                                        description="Rekonsiliasi pertama: isi saldo rekening koran sebelum baris yang akan ditandai (0 bila semua transaksi ditandai)."
                                    />
                                ) : (
                                    <Alert color="blue">
                                        Saldo awal otomatis{' '}
                                        <Money
                                            value={account.opening_balance}
                                        />{' '}
                                        dari rekonsiliasi terakhir (
                                        {account.last_date}).
                                    </Alert>
                                ))}
                        </SimpleGrid>
                        {account?.has_draft && (
                            <Alert color="orange" mt="md">
                                Akun ini masih punya rekonsiliasi yang berjalan;
                                selesaikan atau hapus dulu.
                            </Alert>
                        )}
                        <div className="mt-3 flex justify-end">
                            <Button
                                type="submit"
                                loading={form.processing}
                                disabled={!account || account.has_draft}
                            >
                                Mulai
                            </Button>
                        </div>
                    </form>
                </Section>
            )}
            <DataTable
                table={table}
                columns={columns}
                filters={[
                    {
                        name: 'status',
                        label: 'Status',
                        type: 'select',
                        options: filterOptions.status,
                    },
                    {
                        name: 'account_id',
                        label: 'Akun',
                        type: 'select',
                        options: filterOptions.account_id,
                    },
                ]}
                emptyText="Belum ada rekonsiliasi."
                searchPlaceholder="Cari akun bank…"
            />
        </>
    );
}
