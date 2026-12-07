import { Table } from '@mantine/core';
import { DateText, EmptyState, Section, StatusBadge } from '@/admin/components';
import { REPORT_STATUS } from './types';
import type { ReportDetail } from './types';

export function LogsSection({ logs }: { logs: ReportDetail['logs'] }) {
    return (
        <Section title="Riwayat status" flush>
            {logs.length === 0 ? (
                <EmptyState icon="clock" title="Belum ada riwayat" />
            ) : (
                <Table.ScrollContainer minWidth={420}>
                    <Table verticalSpacing="xs">
                        <Table.Thead>
                            <Table.Tr>
                                <Table.Th>Waktu</Table.Th>
                                <Table.Th>Oleh</Table.Th>
                                <Table.Th>Status</Table.Th>
                                <Table.Th>Catatan</Table.Th>
                            </Table.Tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {logs.map((l) => (
                                <Table.Tr key={l.id}>
                                    <Table.Td>
                                        <DateText value={l.at} time />
                                    </Table.Td>
                                    <Table.Td>{l.by ?? '-'}</Table.Td>
                                    <Table.Td>
                                        <StatusBadge
                                            value={l.to_status}
                                            map={REPORT_STATUS}
                                        />
                                    </Table.Td>
                                    <Table.Td className="whitespace-pre-line">
                                        {l.note ?? '-'}
                                    </Table.Td>
                                </Table.Tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Table.ScrollContainer>
            )}
        </Section>
    );
}
