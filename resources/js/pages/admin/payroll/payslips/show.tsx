import { Head, Link } from '@inertiajs/react';
import { Alert, Button, SimpleGrid, Table, Text } from '@mantine/core';
import {
    ActionButton,
    KeyValue,
    Money,
    PageHeader,
    Section,
} from '@/admin/components';

type Line = { label: string; amount: number };

type Tax =
    | {
          method: 'ter';
          category: string | null;
          taxable_gross: number;
          rate: number | null;
          pph21: number;
      }
    | {
          method: 'final';
          gross: number;
          job_cost: number;
          deductions: number;
          net: number;
          ptkp: number;
          taxable: number;
          annual_tax: number;
          withheld: number;
          due: number;
      };

type Props = {
    slip: {
        id: number;
        period: string;
        employee_no: string | null;
        employee_name: string;
        department: string | null;
        job_title: string | null;
        tax_status: string;
        tax_category: string | null;
        tax_borne_by: string;
        workdays: number;
        absent_days: number;
        earnings: Line[];
        deductions: Line[];
        employer: Line[];
        total_earnings: number;
        total_deductions: number;
        rounding: number;
        gross_cash: number;
        net_pay: number;
        net_words: string | null;
        tax: Tax;
    };
    warnings: string[];
    urls: { back: string; pdf: string };
};

function LineTable({
    lines,
    total,
    totalLabel,
    empty,
}: {
    lines: Line[];
    total?: number;
    totalLabel?: string;
    empty: string;
}) {
    return (
        <Table fz="sm" horizontalSpacing="md">
            <Table.Tbody>
                {lines.length === 0 && (
                    <Table.Tr>
                        <Table.Td>
                            <Text size="sm" c="dimmed">
                                {empty}
                            </Text>
                        </Table.Td>
                    </Table.Tr>
                )}
                {lines.map((l, i) => (
                    <Table.Tr key={i}>
                        <Table.Td>{l.label}</Table.Td>
                        <Table.Td ta="right">
                            <Money value={l.amount} />
                        </Table.Td>
                    </Table.Tr>
                ))}
            </Table.Tbody>
            {total !== undefined && (
                <Table.Tfoot>
                    <Table.Tr>
                        <Table.Th>{totalLabel}</Table.Th>
                        <Table.Th ta="right">
                            <Money value={total} />
                        </Table.Th>
                    </Table.Tr>
                </Table.Tfoot>
            )}
        </Table>
    );
}

function TaxBlock({ tax }: { tax: Tax }) {
    if (tax.method === 'ter') {
        return (
            <KeyValue
                columns={4}
                items={[
                    { label: 'Metode', value: 'Tarif efektif rata-rata (TER)' },
                    { label: 'Kategori TER', value: tax.category },
                    {
                        label: 'Penghasilan bruto kena pajak',
                        value: <Money value={tax.taxable_gross} />,
                    },
                    {
                        label: 'Tarif',
                        value:
                            tax.rate === null
                                ? null
                                : `${String(tax.rate).replace('.', ',')}%`,
                    },
                    {
                        label: 'PPh 21 bulan ini',
                        value: <Money value={tax.pph21} colorize />,
                    },
                ]}
            />
        );
    }
    const rows: [string, number][] = [
        ['Penghasilan bruto setahun', tax.gross],
        ['Biaya jabatan', -tax.job_cost],
        ['Iuran pensiun (JHT dan JP pegawai)', -tax.deductions],
        ['Penghasilan neto', tax.net],
        ['PTKP', -tax.ptkp],
        ['Penghasilan kena pajak (PKP)', tax.taxable],
        ['PPh 21 setahun', tax.annual_tax],
        ['Sudah dipotong bulan sebelumnya', -tax.withheld],
        ['PPh 21 dipotong bulan ini', tax.due],
    ];
    const bold = new Set([
        'Penghasilan neto',
        'Penghasilan kena pajak (PKP)',
        'PPh 21 dipotong bulan ini',
    ]);

    return (
        <>
            <Text size="sm" c="dimmed" mb="xs">
                Masa pajak terakhir: PPh 21 dihitung ulang untuk setahun dengan
                tarif Pasal 17, lalu dikurangi yang sudah dipotong.
            </Text>
            <Table fz="sm" horizontalSpacing="md" maw={520}>
                <Table.Tbody>
                    {rows.map(([label, value]) => (
                        <Table.Tr
                            key={label}
                            fw={bold.has(label) ? 700 : undefined}
                        >
                            <Table.Td>{label}</Table.Td>
                            <Table.Td ta="right">
                                <Money value={value} />
                            </Table.Td>
                        </Table.Tr>
                    ))}
                </Table.Tbody>
            </Table>
        </>
    );
}

export default function PayslipShow({ slip, warnings, urls }: Props) {
    return (
        <>
            <Head title={`Slip Gaji ${slip.employee_name} ${slip.period}`} />
            <PageHeader
                title={`Slip Gaji ${slip.period}`}
                description={slip.employee_name}
                breadcrumbs={[{ label: 'Penggajian' }, { label: 'Slip Gaji' }]}
                actions={
                    <>
                        <Button
                            component={Link}
                            href={urls.back}
                            variant="default"
                        >
                            Kembali
                        </Button>
                        <ActionButton
                            label="Unduh PDF"
                            url={urls.pdf}
                            method="get"
                            newTab
                            icon="download"
                        />
                    </>
                }
            />
            {warnings.length > 0 && (
                <Alert color="orange" title="Perlu diperiksa" mb="md">
                    <ul className="m-0 pl-4">
                        {warnings.map((w) => (
                            <li key={w}>{w}</li>
                        ))}
                    </ul>
                </Alert>
            )}
            <Section>
                <KeyValue
                    columns={3}
                    items={[
                        { label: 'Periode', value: slip.period },
                        { label: 'Nama', value: slip.employee_name },
                        { label: 'No. induk', value: slip.employee_no },
                        { label: 'Departemen', value: slip.department },
                        { label: 'Jabatan', value: slip.job_title },
                        {
                            label: 'Status PTKP',
                            value: slip.tax_category
                                ? `${slip.tax_status} (TER kategori ${slip.tax_category})`
                                : slip.tax_status,
                        },
                    ]}
                />
            </Section>
            <SimpleGrid cols={{ base: 1, md: 2 }} spacing="md">
                <Section title="Penghasilan" flush>
                    <LineTable
                        lines={slip.earnings}
                        total={slip.total_earnings}
                        totalLabel="Total penghasilan"
                        empty="Tidak ada penghasilan."
                    />
                </Section>
                <Section title="Potongan" flush>
                    <LineTable
                        lines={slip.deductions}
                        total={slip.total_deductions}
                        totalLabel="Total potongan"
                        empty="Tidak ada potongan."
                    />
                </Section>
            </SimpleGrid>
            <Section title="Ringkasan">
                <KeyValue
                    columns={4}
                    items={[
                        {
                            label: 'Penghasilan tunai',
                            value: <Money value={slip.gross_cash} />,
                        },
                        {
                            label: 'Total potongan',
                            value: <Money value={slip.total_deductions} />,
                        },
                        ...(slip.rounding !== 0
                            ? [
                                  {
                                      label: 'Pembulatan',
                                      value: (
                                          <Money
                                              value={-slip.rounding}
                                              colorize
                                          />
                                      ),
                                  },
                              ]
                            : []),
                        {
                            label: 'Gaji bersih',
                            value: (
                                <strong className="text-lg">
                                    <Money value={slip.net_pay} colorize />
                                </strong>
                            ),
                        },
                        ...(slip.net_words
                            ? [
                                  {
                                      label: 'Terbilang',
                                      value: slip.net_words,
                                      wide: true,
                                  },
                              ]
                            : []),
                    ]}
                />
            </Section>
            {slip.employer.length > 0 && (
                <Section
                    title="Iuran perusahaan (bukan potongan)"
                    description="Dibayar perusahaan di luar gaji; tidak mengurangi gaji bersih."
                >
                    <LineTable lines={slip.employer} empty="" />
                </Section>
            )}
            <Section title="Perhitungan PPh 21">
                <TaxBlock tax={slip.tax} />
            </Section>
        </>
    );
}
