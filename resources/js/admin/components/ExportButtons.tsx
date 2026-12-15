import { ActionButton } from './ActionButton';

/** Tombol unduh laporan: Excel (.xlsx) dan PDF berkop. `url` = alamat laporan lengkap dengan filter yang sedang dipakai. */
export function ExportButtons({ url }: { url: string }) {
    const to = (format: string) =>
        `${url}${url.includes('?') ? '&' : '?'}format=${format}`;

    return (
        <div className="flex flex-wrap gap-2">
            <ActionButton
                label="Excel"
                url={to('xlsx')}
                method="get"
                newTab
                icon="download"
            />
            <ActionButton
                label="PDF"
                url={to('pdf')}
                method="get"
                newTab
                icon="file-text"
            />
        </div>
    );
}
