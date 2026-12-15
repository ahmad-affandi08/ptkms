import type { StatusMap } from '@/admin/lib/types';

export const REPORT_STATUS: StatusMap = {
    open: { label: 'Baru', color: 'red' },
    progress: { label: 'Dikerjakan', color: 'orange' },
    done: { label: 'Selesai', color: 'green' },
};

export type MediaItem = {
    id: number;
    name: string;
    mime: string | null;
    size: number;
    url: string | null;
    delete_url: string;
};

export type MediaCollection = 'before' | 'after' | 'problem' | 'attachments';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type Details = Record<string, any>;

export type ReportDetail = {
    id: number;
    dispatch_no: string;
    status: string;
    opened_at: string;
    completed_at: string | null;
    customer_name: string;
    customer_phone: string | null;
    customer_address: string | null;
    device_name: string;
    serial_number: string | null;
    device_location: string | null;
    complaint: string;
    action_taken: string | null;
    technician: string | null;
    creator: string | null;
    details: Details;
    media: Record<MediaCollection, MediaItem[]>;
    logs: {
        id: number;
        at: string | null;
        by: string | null;
        to_status: string;
        note: string | null;
    }[];
    share: {
        report_whatsapp: string | null;
        report_email: string | null;
        survey_whatsapp: string | null;
        survey_email: string | null;
        survey_url: string;
        survey_qr: string;
    };
    can: {
        manage: boolean;
        edit: boolean;
        delete: boolean;
        assign: boolean;
        progress: boolean;
        reopen: boolean;
    };
    urls: {
        index: string;
        show: string;
        edit: string;
        update: string;
        destroy: string;
        assign: string;
        progress: string;
        reopen: string;
        media: string;
        pdf: string;
        pdf_download: string;
    };
    inquiry_url: string | null;
    quotation_url: string | null;
};

export type ReportOptions = {
    job_types: Record<string, string>;
    equipment_status: Record<string, string>;
    statuses: Record<string, string>;
};

export const MEDIA_SECTIONS: {
    key: MediaCollection;
    label: string;
    max: number | null;
    photo: boolean;
}[] = [
    { key: 'before', label: 'Foto sebelum', max: 6, photo: true },
    { key: 'after', label: 'Foto sesudah', max: 6, photo: true },
    { key: 'problem', label: 'Foto masalah', max: 4, photo: true },
    {
        key: 'attachments',
        label: 'Lampiran (PDF/dokumen)',
        max: null,
        photo: false,
    },
];
