/**
 * Ilustrasi keadaan kosong, warna mengikuti merek (merah logo, oranye, hijau daun) di atas abu hangat.
 * `empty`: kertas kosong dengan percikan; `search`: kaca pembesar di atas kertas (tidak ada hasil).
 */
export function EmptyIllustration({
    variant = 'empty',
    width = 168,
}: {
    variant?: 'empty' | 'search';
    width?: number;
}) {
    return (
        <svg
            viewBox="0 0 200 150"
            width={width}
            role="img"
            aria-hidden
            className="shrink-0"
        >
            {/* alas dan bayangan */}
            <ellipse cx="100" cy="132" rx="62" ry="7" fill="#e7e5e4" />
            <circle cx="100" cy="72" r="58" fill="#f5f5f4" />

            {/* kartu belakang */}
            <g transform="rotate(-7 100 76)">
                <rect
                    x="56"
                    y="30"
                    width="84"
                    height="92"
                    rx="9"
                    fill="#fff"
                    stroke="#d6d3d1"
                />
                <rect
                    x="68"
                    y="46"
                    width="34"
                    height="5"
                    rx="2.5"
                    fill="#ecebe8"
                />
                <rect
                    x="68"
                    y="58"
                    width="52"
                    height="5"
                    rx="2.5"
                    fill="#ecebe8"
                />
            </g>

            {/* kartu depan */}
            <rect
                x="64"
                y="24"
                width="86"
                height="96"
                rx="9"
                fill="#fff"
                stroke="#a8a29e"
                strokeWidth="1.5"
            />
            <path
                d="M64 33a9 9 0 0 1 9-9h68a9 9 0 0 1 9 9v7H64z"
                fill="#b83336"
            />
            <circle cx="75" cy="32" r="2.4" fill="#fff" opacity=".85" />
            <circle cx="84" cy="32" r="2.4" fill="#fff" opacity=".55" />
            <circle cx="93" cy="32" r="2.4" fill="#fff" opacity=".3" />

            {/* baris kosong bergaris putus */}
            {[54, 68, 82, 96].map((y, i) => (
                <g key={y}>
                    <rect
                        x="76"
                        y={y}
                        width="10"
                        height="7"
                        rx="2"
                        fill="#f1efec"
                    />
                    <rect
                        x="92"
                        y={y + 1}
                        width={[46, 38, 52, 30][i]}
                        height="5"
                        rx="2.5"
                        fill="#ecebe8"
                    />
                </g>
            ))}

            {variant === 'search' ? (
                <g>
                    <circle
                        cx="136"
                        cy="94"
                        r="21"
                        fill="#fff"
                        fillOpacity=".78"
                        stroke="#b83336"
                        strokeWidth="5"
                    />
                    <path
                        d="M151 109l17 17"
                        stroke="#932629"
                        strokeWidth="7"
                        strokeLinecap="round"
                    />
                    <path
                        d="M127 94h18"
                        stroke="#e06a1a"
                        strokeWidth="4"
                        strokeLinecap="round"
                    />
                </g>
            ) : (
                <g>
                    <circle cx="146" cy="106" r="17" fill="#e06a1a" />
                    <path
                        d="M146 98v16M138 106h16"
                        stroke="#fff"
                        strokeWidth="4"
                        strokeLinecap="round"
                    />
                </g>
            )}

            {/* percikan */}
            <path
                d="M42 44v10M37 49h10"
                stroke="#367a2f"
                strokeWidth="2.6"
                strokeLinecap="round"
            />
            <path
                d="M164 36v8M160 40h8"
                stroke="#e06a1a"
                strokeWidth="2.4"
                strokeLinecap="round"
            />
            <circle cx="48" cy="96" r="3.2" fill="#e06a1a" opacity=".75" />
            <circle cx="170" cy="70" r="2.6" fill="#367a2f" opacity=".7" />
        </svg>
    );
}
