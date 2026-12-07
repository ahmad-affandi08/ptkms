import { ActionButton } from '@/admin/components';
import type { ActionFieldDef } from '@/admin/components';
import type { StatusMap } from '@/admin/lib/types';

/** Warna status pengajuan (cuti, lembur, koreksi absen). */
export const REQUEST_STATUS: StatusMap = {
    pending: { label: 'Menunggu', color: 'orange' },
    pending_manager: { label: 'Menunggu atasan', color: 'orange' },
    pending_hr: { label: 'Menunggu SDM', color: 'yellow' },
    approved: { label: 'Disetujui', color: 'green' },
    rejected: { label: 'Ditolak', color: 'red' },
    cancelled: { label: 'Dibatalkan', color: 'gray' },
};

/** Warna status perjalanan dinas. */
export const TRIP_STATUS: StatusMap = {
    draft: { label: 'Draft', color: 'gray' },
    pending_1: { label: 'Menunggu atasan', color: 'orange' },
    pending_2: { label: 'Menunggu persetujuan akhir', color: 'yellow' },
    approved: { label: 'Disetujui', color: 'green' },
    rejected: { label: 'Ditolak', color: 'red' },
    cancelled: { label: 'Dibatalkan', color: 'gray' },
};

export type Decidable = {
    approve_url?: string | null;
    reject_url?: string | null;
    cancel_url?: string | null;
};

/** Tombol Setujui / Tolak / Batalkan sesuai yang boleh dilakukan pengguna (URL kosong = tidak tampil). */
export function Decisions({
    row,
    approveFields,
    approveConfirm,
    iconOnly = true,
}: {
    row: Decidable;
    approveFields?: ActionFieldDef[];
    approveConfirm?: string;
    iconOnly?: boolean;
}) {
    return (
        <>
            {row.approve_url && (
                <ActionButton
                    label="Setujui"
                    url={row.approve_url}
                    icon="check"
                    color="green"
                    iconOnly={iconOnly}
                    variant={iconOnly ? 'filled' : 'filled'}
                    fields={approveFields}
                    confirm={approveFields ? undefined : approveConfirm}
                />
            )}
            {row.reject_url && (
                <ActionButton
                    label="Tolak"
                    url={row.reject_url}
                    icon="x"
                    color="red"
                    iconOnly={iconOnly}
                    variant={iconOnly ? 'filled' : 'light'}
                    fields={[
                        {
                            name: 'note',
                            label: 'Alasan penolakan',
                            type: 'textarea',
                            required: true,
                        },
                    ]}
                />
            )}
            {row.cancel_url && (
                <ActionButton
                    label="Batalkan"
                    url={row.cancel_url}
                    icon="arrow-back-up"
                    color="gray"
                    iconOnly={iconOnly}
                    confirm="Batalkan pengajuan ini?"
                />
            )}
        </>
    );
}
