import { Head, router } from '@inertiajs/react';
import {
    IconBoxSeam,
    IconPackageImport,
    IconSearch,
    IconTruckDelivery,
} from '@tabler/icons-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Title, mobileLayout } from '@/admin/mobile';
import { Door, ScanButton } from './_parts';

type Props = {
    doors: {
        terima: { count: number; url: string } | null;
        kirim: { count: number; url: string } | null;
        stok: { low: number; url: string } | null;
    };
    search_url: string | null;
};

export default function GudangIndex({ doors, search_url }: Props) {
    const [q, setQ] = useState('');

    const search = (value: string) => {
        const term = value.trim();

        if (search_url && term !== '') {
            router.get(search_url, { q: term });
        }
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        search(q);
    };

    return (
        <>
            <Head title="Gudang" />
            <Title title="Gudang" subtitle="Terima, kirim, dan cek stok" />
            {search_url && (
                <form
                    className="m-row m-gap10 m-mt16"
                    onSubmit={submit}
                    role="search"
                >
                    <label
                        className="m-field m-grow m-row m-gap10"
                        style={{
                            display: 'flex',
                            minHeight: 56,
                            alignItems: 'center',
                        }}
                    >
                        <IconSearch size={22} color="var(--s5)" />
                        <input
                            type="search"
                            enterKeyHint="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari nama, SKU, atau nomor seri"
                            aria-label="Cari barang"
                            autoComplete="off"
                            style={{ marginTop: 0 }}
                        />
                    </label>
                    <ScanButton onScan={search} />
                </form>
            )}
            <div className="m-list m-mt16">
                {doors.terima && (
                    <Door
                        href={doors.terima.url}
                        icon={IconPackageImport}
                        tone="green"
                        title="Penerimaan barang"
                        text={
                            doors.terima.count > 0
                                ? 'Draf menunggu diterima'
                                : 'Tidak ada draf menunggu'
                        }
                        count={doors.terima.count}
                    />
                )}
                {doors.kirim && (
                    <Door
                        href={doors.kirim.url}
                        icon={IconTruckDelivery}
                        tone="blue"
                        title="Pengiriman"
                        text={
                            doors.kirim.count > 0
                                ? 'Surat jalan menunggu dikirim'
                                : 'Tidak ada yang menunggu'
                        }
                        count={doors.kirim.count}
                    />
                )}
                {doors.stok && (
                    <Door
                        href={doors.stok.url}
                        icon={IconBoxSeam}
                        tone="amber"
                        title="Cek stok"
                        text={
                            doors.stok.low > 0
                                ? 'Barang di bawah stok minimum'
                                : 'Cari barang dan nomor seri'
                        }
                        count={doors.stok.low}
                        countTone="red"
                    />
                )}
            </div>
        </>
    );
}

GudangIndex.layout = mobileLayout({ nav: true });
