import type { StatusMap } from '@/admin/lib/types';

export const RUN_STATUS: StatusMap = {
    draft: { label: 'Draf', color: 'gray' },
    calculated: { label: 'Sudah dihitung', color: 'blue' },
    approved: { label: 'Disetujui', color: 'teal' },
    paid: { label: 'Dibayar', color: 'green' },
};
