import { Fragment } from 'react';

/** Teks artikel: hanya `**tebal**` yang diartikan (tanpa HTML, jadi isian admin tidak bisa menyisipkan apa pun). */
export function Rich({ text }: { text: string }) {
    return (
        <>
            {text
                .split(/\*\*(.+?)\*\*/g)
                .map((part, i) =>
                    i % 2 === 1 ? (
                        <strong key={i}>{part}</strong>
                    ) : (
                        <Fragment key={i}>{part}</Fragment>
                    ),
                )}
        </>
    );
}

/** Tautan WhatsApp ke admin dengan pesan yang sudah terisi. */
export function waLink(number: string, text: string): string {
    return `https://wa.me/${number}?text=${encodeURIComponent(text)}`;
}
