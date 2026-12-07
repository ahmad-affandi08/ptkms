/**
 * Ilustrasi dialog konfirmasi, warna mengikuti merek.
 * `danger`: tong sampah (hapus, tolak); `warning`: segitiga peringatan; `question`: dokumen dengan centang (setujui, proses).
 */
export type ConfirmTone = 'danger' | 'warning' | 'question';

export function ConfirmIllustration({
    tone = 'question',
    width = 120,
}: {
    tone?: ConfirmTone;
    width?: number;
}) {
    const bg = { danger: '#fbe6e6', warning: '#fdeede', question: '#e7f2e4' }[
        tone
    ];

    return (
        <svg
            viewBox="0 0 120 100"
            width={width}
            aria-hidden
            className="shrink-0"
        >
            <ellipse cx="60" cy="90" rx="34" ry="5" fill="#e7e5e4" />
            <circle cx="60" cy="48" r="40" fill={bg} />

            {tone === 'danger' && (
                <g>
                    <rect
                        x="38"
                        y="30"
                        width="44"
                        height="7"
                        rx="3.5"
                        fill="#932629"
                    />
                    <rect
                        x="52"
                        y="25"
                        width="16"
                        height="7"
                        rx="3"
                        fill="#b83336"
                    />
                    <path
                        d="M42 40h36l-3 38a6 6 0 0 1-6 5H51a6 6 0 0 1-6-5z"
                        fill="#fff"
                        stroke="#b83336"
                        strokeWidth="3"
                        strokeLinejoin="round"
                    />
                    <path
                        d="M53 49v26M60 49v26M67 49v26"
                        stroke="#e9b5b6"
                        strokeWidth="3"
                        strokeLinecap="round"
                    />
                    <circle cx="86" cy="30" r="9" fill="#e06a1a" />
                    <path
                        d="M86 25v6"
                        stroke="#fff"
                        strokeWidth="2.6"
                        strokeLinecap="round"
                    />
                    <circle cx="86" cy="35" r="1.5" fill="#fff" />
                </g>
            )}

            {tone === 'warning' && (
                <g>
                    <path
                        d="M60 24 90 76a5 5 0 0 1-4.3 7.5H34.3A5 5 0 0 1 30 76z"
                        fill="#fff"
                        stroke="#e06a1a"
                        strokeWidth="4"
                        strokeLinejoin="round"
                    />
                    <path
                        d="M60 44v18"
                        stroke="#c4500f"
                        strokeWidth="5"
                        strokeLinecap="round"
                    />
                    <circle cx="60" cy="71" r="3.2" fill="#c4500f" />
                </g>
            )}

            {tone === 'question' && (
                <g>
                    <rect
                        x="38"
                        y="24"
                        width="44"
                        height="56"
                        rx="7"
                        fill="#fff"
                        stroke="#a8a29e"
                        strokeWidth="2"
                    />
                    <path
                        d="M38 31a7 7 0 0 1 7-7h30a7 7 0 0 1 7 7v4H38z"
                        fill="#b83336"
                    />
                    <rect
                        x="47"
                        y="44"
                        width="26"
                        height="4"
                        rx="2"
                        fill="#e7e5e4"
                    />
                    <rect
                        x="47"
                        y="53"
                        width="18"
                        height="4"
                        rx="2"
                        fill="#e7e5e4"
                    />
                    <circle cx="76" cy="70" r="14" fill="#367a2f" />
                    <path
                        d="m69.5 70 5 5 8-9.5"
                        stroke="#fff"
                        strokeWidth="3.6"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        fill="none"
                    />
                </g>
            )}

            <path
                d="M22 34v8M18 38h8"
                stroke="#e06a1a"
                strokeWidth="2.2"
                strokeLinecap="round"
            />
            <circle cx="98" cy="62" r="2.6" fill="#367a2f" opacity=".7" />
        </svg>
    );
}
