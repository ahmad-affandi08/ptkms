import { IconBrandWhatsapp } from '@tabler/icons-react';
import { useState } from 'react';
import { waLink } from '../help/rich';
import { Sheet, TextArea } from './ui';

export type Contact = {
    whatsapp: string | null;
    name: string;
    role: string | null;
};

/** "Android 14, Chrome 126" dari user agent; cukup untuk membantu admin, tidak perlu tepat. */
export function deviceLabel(ua: string = navigator.userAgent): string {
    const os =
        /Android ([\d.]+)/.exec(ua)?.[0] ??
        (/iPhone|iPad/.test(ua)
            ? `iOS ${/OS (\d+)[_.]/.exec(ua)?.[1] ?? ''}`.trim()
            : /Windows/.test(ua)
              ? 'Windows'
              : /Linux/.test(ua)
                ? 'Linux'
                : /Mac/.test(ua)
                  ? 'macOS'
                  : 'perangkat lain');
    const browser =
        /(Edg|SamsungBrowser|CriOS|FxiOS|Chrome|Firefox|Version)\/(\d+)/.exec(
            ua,
        );
    const names: Record<string, string> = {
        Edg: 'Edge',
        SamsungBrowser: 'Samsung Internet',
        CriOS: 'Chrome',
        FxiOS: 'Firefox',
        Version: 'Safari',
    };

    return browser
        ? `${os}, ${names[browser[1]] ?? browser[1]} ${browser[2]}`
        : os;
}

/** Lembar "Tanya admin": pengguna menulis masalahnya, data pendukung ikut terisi, lalu WhatsApp dibuka (ia sendiri yang menekan kirim). */
export function AskAdmin({
    open,
    onClose,
    contact,
    context,
}: {
    open: boolean;
    onClose: () => void;
    contact: Contact;
    context: string;
}) {
    const [text, setText] = useState('');

    if (!contact.whatsapp) {
        return null;
    }

    const message = [
        `Halo admin, saya ${contact.name}${contact.role ? ` (${contact.role})` : ''} butuh bantuan.`,
        ...(text.trim() ? [text.trim()] : []),
        context,
        `Perangkat: ${deviceLabel()}`,
    ].join('\n');

    return (
        <Sheet open={open} onClose={onClose} title="Tanya admin">
            <div className="m-s">
                Pesan dikirim lewat WhatsApp Anda. Data di bawah ikut terisi
                supaya cepat dibantu.
            </div>
            <div className="m-mt12">
                <TextArea
                    label="Tulis masalah Anda"
                    value={text}
                    onChange={setText}
                    maxLength={500}
                    placeholder="Contoh: tombol Absen tidak bisa ditekan."
                />
            </div>
            <div className="m-xs m-mt12" style={{ fontWeight: 600 }}>
                Isi pesan
            </div>
            <div className="m-bub m-mt6">{message}</div>
            <a
                className="m-btn m-wa m-mt16"
                href={waLink(contact.whatsapp, message)}
                target="_blank"
                rel="noopener"
                onClick={onClose}
            >
                <IconBrandWhatsapp size={22} />
                Kirim lewat WhatsApp
            </a>
        </Sheet>
    );
}
