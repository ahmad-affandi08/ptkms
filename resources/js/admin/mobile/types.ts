export type MobileTab = {
    /** home, servis, absen, ajuan, atau saya */
    key: string;
    label: string;
    url: string;
};

/** Props bersama semua layar `/m` (App\Domain\Mobile\Support\Shell::props). */
export type MobileProps = {
    tabs: MobileTab[];
    unread: number;
    push: { key: string; subscribe: string; unsubscribe: string };
    urls: {
        notifications: string;
        notifications_read: string;
        desktop: string;
        logout: string;
        profile: string;
        help: string;
    };
};
