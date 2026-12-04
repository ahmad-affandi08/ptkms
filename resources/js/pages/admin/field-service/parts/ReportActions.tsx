import { Button, Group, Menu, Modal, Stack, Text } from "@mantine/core";
import { useDisclosure } from "@mantine/hooks";
import { ActionButton, Icon } from "@/admin/components";
import type { ReportDetail } from "./types";

/** Tombol aksi laporan: cetak/unduh PDF, bagikan ke pelanggan, tugaskan, update status, buka kembali, hapus. */
export function ReportActions({
    report,
    technicians,
}: {
    report: ReportDetail;
    technicians: Record<string, string>;
}) {
    const [qr, { open, close }] = useDisclosure(false);
    const s = report.share;
    const links = [
        {
            label: "Laporan via WhatsApp",
            href: s.report_whatsapp,
            icon: "message",
        },
        { label: "Laporan via Email", href: s.report_email, icon: "mail" },
        {
            label: "Survei via WhatsApp",
            href: s.survey_whatsapp,
            icon: "messages",
        },
        { label: "Survei via Email", href: s.survey_email, icon: "mail" },
    ].filter((l) => l.href);

    return (
        <Group gap="xs">
            <ActionButton
                label="Cetak PDF"
                url={report.urls.pdf}
                method="get"
                newTab
                icon="printer"
            />
            <ActionButton
                label="Unduh PDF"
                url={report.urls.pdf_download}
                method="get"
                newTab
                icon="download"
            />
            <Menu position="bottom-end" withinPortal>
                <Menu.Target>
                    <Button
                        variant="default"
                        size="sm"
                        leftSection={<Icon name="share" size={16} />}
                    >
                        Bagikan
                    </Button>
                </Menu.Target>
                <Menu.Dropdown>
                    {links.map((l) => (
                        <Menu.Item
                            key={l.label}
                            component="a"
                            href={l.href ?? undefined}
                            target="_blank"
                            rel="noreferrer"
                            leftSection={<Icon name={l.icon} size={16} />}
                        >
                            {l.label}
                        </Menu.Item>
                    ))}
                    <Menu.Item
                        leftSection={<Icon name="qrcode" size={16} />}
                        onClick={open}
                    >
                        Tampilkan QR survei
                    </Menu.Item>
                </Menu.Dropdown>
            </Menu>
            {report.can.assign && (
                <ActionButton
                    label="Tugaskan"
                    icon="user-plus"
                    url={report.urls.assign}
                    fields={[
                        {
                            name: "technician_id",
                            label: "Teknisi",
                            type: "select",
                            options: technicians,
                            required: true,
                        },
                    ]}
                />
            )}
            {report.can.progress && (
                <ActionButton
                    label="Update status"
                    icon="refresh"
                    url={report.urls.progress}
                    fields={[
                        {
                            name: "status",
                            label: "Status",
                            type: "select",
                            options: {
                                progress: "Dikerjakan",
                                done: "Selesai",
                            },
                            required: true,
                        },
                        {
                            name: "job_summary",
                            label: "Ringkasan pekerjaan",
                            type: "textarea",
                            required: true,
                        },
                        {
                            name: "action_taken",
                            label: "Tindakan",
                            type: "textarea",
                            required: true,
                            defaultValue: report.action_taken ?? "",
                        },
                    ]}
                />
            )}
            {report.can.reopen && (
                <ActionButton
                    label="Buka kembali"
                    icon="lock-open"
                    color="orange"
                    url={report.urls.reopen}
                    modalTitle="Buka kembali laporan"
                    confirm="Laporan akan kembali ke status Dikerjakan dan bisa diubah lagi. Alasannya dicatat di riwayat."
                    fields={[
                        {
                            name: "note",
                            label: "Alasan membuka kembali",
                            type: "textarea",
                            required: true,
                        },
                    ]}
                />
            )}
            {report.can.delete && (
                <ActionButton
                    label="Hapus"
                    icon="trash"
                    method="delete"
                    url={report.urls.destroy}
                    confirm="Hapus laporan servis ini beserta foto dan lampirannya?"
                />
            )}
            <Modal
                opened={qr}
                onClose={close}
                title="QR survei kepuasan pelanggan"
                centered
            >
                <Stack align="center" gap="xs">
                    <img
                        src={s.survey_qr}
                        alt="QR survei kepuasan pelanggan"
                        width={220}
                        height={220}
                    />
                    <Text size="sm" c="dimmed" ta="center">
                        Minta pelanggan memindai kode ini untuk mengisi survei.
                    </Text>
                    <Text
                        size="xs"
                        c="dimmed"
                        className="break-all"
                        ta="center"
                    >
                        {s.survey_url}
                    </Text>
                </Stack>
            </Modal>
        </Group>
    );
}
