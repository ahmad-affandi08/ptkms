import type { StatusMap } from '@/admin/lib/types';

/** Status dokumen stok (penerimaan dan penyesuaian): draf atau diposting. */
export const DOC_STATUS: StatusMap = {
    draft: { label: 'Draf', color: 'gray' },
    posted: { label: 'Diposting', color: 'green' },
};
