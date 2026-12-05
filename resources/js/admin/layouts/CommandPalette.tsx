import { router } from "@inertiajs/react";
import { Kbd, UnstyledButton } from "@mantine/core";
import { Spotlight, spotlight } from "@mantine/spotlight";
import type { SpotlightActionGroupData } from "@mantine/spotlight";
import { IconSearch } from "@tabler/icons-react";
import { Icon } from "../components/icon";
import type { NavGroup } from "../lib/types";

/** Tombol pembuka di header: kolom pura-pura di layar lebar, ikon saja di ponsel. */
export function CommandPaletteTrigger() {
    return (
        <>
            <UnstyledButton
                visibleFrom="sm"
                onClick={() => spotlight.open()}
                aria-label="Cari menu (Ctrl K)"
                className="flex h-9 w-64 items-center gap-2 rounded-md border border-(--color-line) bg-(--color-paper) px-3 text-sm text-(--color-steel) hover:border-(--color-steel)"
            >
                <IconSearch size={15} />
                <span className="flex-1 text-left">Cari menu…</span>
                <Kbd size="xs">Ctrl K</Kbd>
            </UnstyledButton>
            <UnstyledButton
                hiddenFrom="sm"
                onClick={() => spotlight.open()}
                aria-label="Cari menu"
                className="flex size-9 items-center justify-center rounded-md text-(--color-steel)"
            >
                <IconSearch size={20} />
            </UnstyledButton>
        </>
    );
}

/** Palet pencarian menu (Ctrl+K atau Cmd+K): menu yang boleh dibuka pengguna ini, dicari lewat nama menu atau kelompoknya. */
export function CommandPalette({
    nav,
    dashboardUrl,
    profileUrl,
}: {
    nav: NavGroup[];
    dashboardUrl: string;
    profileUrl: string;
}) {
    const go = (url: string) => router.visit(url);
    const action = (
        id: string,
        label: string,
        url: string,
        icon: string | null | undefined,
        description?: string,
    ) => ({
        id,
        label,
        description,
        leftSection: <Icon name={icon} size={18} />,
        onClick: () => go(url),
    });
    const actions: SpotlightActionGroupData[] = [
        {
            group: "Umum",
            actions: [
                action("dashboard", "Dasbor", dashboardUrl, "layout-dashboard"),
                action("profile", "Profil saya", profileUrl, "user-circle"),
            ],
        },
        ...nav.map((g) => ({
            group: g.group,
            actions: g.items.map((it) =>
                action(
                    `${g.group}:${it.url}`,
                    it.label,
                    it.url,
                    it.icon,
                    g.group,
                ),
            ),
        })),
    ];

    return (
        <Spotlight
            actions={actions}
            shortcut="mod + K"
            highlightQuery
            scrollable
            maxHeight={420}
            nothingFound="Menu tidak ditemukan"
            searchProps={{
                leftSection: <IconSearch size={18} />,
                placeholder: "Cari menu… mis. faktur, absensi, gaji",
            }}
        />
    );
}
