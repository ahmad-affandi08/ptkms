import { Head, Link, router } from "@inertiajs/react";
import {
    ActionIcon,
    Badge,
    Button,
    Group,
    Image,
    Stack,
    Switch,
    Tabs,
    Text,
    Tooltip,
} from "@mantine/core";
import {
    IconArrowDown,
    IconArrowLeft,
    IconArrowRight,
    IconArrowUp,
    IconX,
} from "@tabler/icons-react";
import type { ReactNode } from "react";
import {
    ActionButton,
    FileField,
    PageHeader,
    Section,
    TextareaField,
    TextField,
} from "@/admin/components";
import type { FormLike } from "@/admin/components";
import type { StatusMap } from "@/admin/lib/types";

export type Loc = { id: string; en: string };
export type SeoValue = Record<
    "id" | "en",
    { title: string; description: string }
>;
export type ExistingImage = { id: number; url: string };

/** Status Pesan Masuk. */
export const STATUS: StatusMap = {
    new: { label: "Baru", color: "red" },
    in_progress: { label: "Diproses", color: "orange" },
    done: { label: "Selesai", color: "green" },
};

export const LOCALES: Record<"id" | "en", string> = {
    id: "Indonesia",
    en: "English",
};

export const emptyLoc = (): Loc => ({ id: "", en: "" });
export const emptySeo = (): SeoValue => ({
    id: { title: "", description: "" },
    en: { title: "", description: "" },
});

/** Tab bahasa: tab dengan galat validasi diberi tanda. `render(locale, primary)` menghasilkan field bahasa itu. */
export function LocalizedTabs({
    form,
    render,
}: {
    form: FormLike;
    render: (locale: "id" | "en", primary: boolean) => ReactNode;
}) {
    const bad = (l: string) =>
        Object.keys(form.errors).some((k) =>
            new RegExp(`(^|\\.)${l}(\\.|$)`).test(k),
        );

    return (
        <Tabs defaultValue="id" keepMounted>
            <Tabs.List>
                {(Object.keys(LOCALES) as ("id" | "en")[]).map((l) => (
                    <Tabs.Tab
                        key={l}
                        value={l}
                        rightSection={
                            bad(l) ? (
                                <Badge color="red" size="xs" circle>
                                    !
                                </Badge>
                            ) : undefined
                        }
                    >
                        {LOCALES[l]}
                    </Tabs.Tab>
                ))}
            </Tabs.List>
            {(Object.keys(LOCALES) as ("id" | "en")[]).map((l) => (
                <Tabs.Panel key={l} value={l} pt="sm">
                    <Stack gap="md">
                        {l !== "id" && (
                            <Text size="xs" c="dimmed">
                                Boleh dikosongkan. Bagian yang kosong otomatis
                                memakai teks bahasa Indonesia.
                            </Text>
                        )}
                        {render(l, l === "id")}
                    </Stack>
                </Tabs.Panel>
            ))}
        </Tabs>
    );
}

/** Saklar tampil/sembunyi di baris daftar (server membalik nilainya). */
export function RowSwitch({
    checked,
    url,
    label,
}: {
    checked: boolean;
    url?: string;
    label: string;
}) {
    return (
        <Switch
            aria-label={label}
            checked={checked}
            disabled={!url}
            onChange={() =>
                url && router.patch(url, {}, { preserveScroll: true })
            }
        />
    );
}

/** Tombol naik/turun urutan di baris daftar. */
export function MoveButtons({ url }: { url?: string }) {
    if (!url) {
        return null;
    }

    return (
        <>
            {(["up", "down"] as const).map((direction) => (
                <Tooltip
                    key={direction}
                    label={direction === "up" ? "Naikkan" : "Turunkan"}
                >
                    <ActionIcon
                        variant="filled"
                        size="sm"
                        color="gray"
                        aria-label={direction === "up" ? "Naikkan" : "Turunkan"}
                        onClick={() =>
                            router.post(
                                url,
                                { direction },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {direction === "up" ? (
                            <IconArrowUp size={16} />
                        ) : (
                            <IconArrowDown size={16} />
                        )}
                    </ActionIcon>
                </Tooltip>
            ))}
        </>
    );
}

/** Aksi baris standar: naik/turun (bila ada) dan hapus. */
export function RowActions({
    row,
    noun,
}: {
    row: { move_url?: string; delete_url: string };
    noun: string;
}) {
    return (
        <>
            <MoveButtons url={row.move_url} />
            <ActionButton
                label="Hapus"
                url={row.delete_url}
                method="delete"
                iconOnly
                icon="trash"
                confirm={`Hapus ${noun} ini?`}
            />
        </>
    );
}

export function Thumb({ src }: { src?: string | null }) {
    return src ? (
        <Image src={src} alt="" w={44} h={44} radius="sm" fit="cover" />
    ) : (
        <div className="size-11 rounded-sm bg-stone-100" />
    );
}

/**
 * Foto: yang sudah tersimpan (urut, hapus) dan unggahan baru. Form memegang `images` (File[]) dan `keep_images` (id yang dipertahankan, berurutan).
 * `max` = 1 berarti satu foto saja: unggahan baru menggantikan yang lama.
 */
export function ImagesField({
    form,
    existing,
    label = "Foto",
    max = 20,
}: {
    form: FormLike;
    existing: ExistingImage[];
    label?: string;
    max?: number;
}) {
    const keep: number[] = form.data.keep_images ?? [];
    const byId = new Map(existing.map((e) => [e.id, e]));
    const setKeep = (next: number[]) => form.setData("keep_images", next);
    const swap = (i: number, j: number) => {
        const next = [...keep];
        [next[i], next[j]] = [next[j], next[i]];
        setKeep(next);
    };

    return (
        <Stack gap="xs">
            {keep.length > 0 && (
                <Group gap="sm" align="flex-start">
                    {keep.map((id, i) => (
                        <Stack key={id} gap={4} align="center">
                            <Image
                                src={byId.get(id)?.url}
                                alt=""
                                w={84}
                                h={84}
                                radius="sm"
                                fit="cover"
                            />
                            <Group gap={2}>
                                {max > 1 && (
                                    <>
                                        <ActionIcon
                                            size="sm"
                                            variant="subtle"
                                            color="gray"
                                            aria-label="Geser ke kiri"
                                            disabled={i === 0}
                                            onClick={() => swap(i, i - 1)}
                                        >
                                            <IconArrowLeft size={14} />
                                        </ActionIcon>
                                        <ActionIcon
                                            size="sm"
                                            variant="subtle"
                                            color="gray"
                                            aria-label="Geser ke kanan"
                                            disabled={i === keep.length - 1}
                                            onClick={() => swap(i, i + 1)}
                                        >
                                            <IconArrowRight size={14} />
                                        </ActionIcon>
                                    </>
                                )}
                                <ActionIcon
                                    size="sm"
                                    variant="subtle"
                                    color="red"
                                    aria-label="Hapus foto"
                                    onClick={() =>
                                        setKeep(keep.filter((k) => k !== id))
                                    }
                                >
                                    <IconX size={14} />
                                </ActionIcon>
                            </Group>
                        </Stack>
                    ))}
                </Group>
            )}
            <FileField
                form={form}
                name="images"
                label={label}
                dropzone
                multiple
                accept="image/png,image/jpeg,image/webp,image/gif"
                maxSizeMb={6}
                description={
                    max === 1
                        ? "JPG, PNG, atau WebP, maksimal 6 MB. Foto baru menggantikan yang lama."
                        : `JPG, PNG, atau WebP, maksimal 6 MB per foto (hingga ${max}). Foto pertama jadi sampul.`
                }
            />
            {Object.entries(form.errors)
                .filter(([k]) => k.startsWith("images."))
                .slice(0, 1)
                .map(([k, v]) => (
                    <Text key={k} size="xs" c="red">
                        {v}
                    </Text>
                ))}
        </Stack>
    );
}

/** Bagian SEO (opsional) dengan tab bahasa. */
export function SeoSection({ form }: { form: FormLike }) {
    return (
        <Section
            title="Tampilan di Google (opsional)"
            description="Sudah terisi otomatis dari judul dan ringkasan. Isi hanya jika ingin teks berbeda di hasil pencarian Google."
        >
            <LocalizedTabs
                form={form}
                render={(l) => (
                    <>
                        <TextField
                            form={form}
                            name={`seo.${l}.title`}
                            label="Judul di Google"
                            maxLength={70}
                        />
                        <TextareaField
                            form={form}
                            name={`seo.${l}.description`}
                            label="Deskripsi di Google"
                            maxLength={160}
                            minRows={2}
                        />
                    </>
                )}
            />
        </Section>
    );
}

/** Tautan ke halaman publik data ini (hanya saat mengubah). */
export function PublicLink({ url }: { url?: string | null }) {
    if (!url) {
        return null;
    }

    return (
        <div>
            <Text size="sm" fw={500}>
                Alamat di situs
            </Text>
            <Text
                component="a"
                href={url}
                target="_blank"
                rel="noreferrer"
                size="sm"
                c="signal"
                className="break-all underline"
            >
                {url}
            </Text>
            <Text size="xs" c="dimmed">
                Dibuat otomatis dari judul. Bisa dibuka jika
                &quot;Tampilkan&quot; aktif.
            </Text>
        </div>
    );
}

export type FormUrls = {
    index: string;
    store?: string;
    update?: string;
    destroy?: string;
};

// Dilonggarkan: useForm<T> generik tidak cocok dengan tanda tangan sempit.
type InertiaForm = FormLike & {
    processing: boolean;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    transform: (...args: any[]) => unknown;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    post: (...args: any[]) => void;
};

/** Halaman form tambah/ubah: judul, tombol hapus, kirim (multipart + `_method=put` saat mengubah), dan baris Batal/Simpan. */
export function FormPage({
    form,
    urls,
    label,
    noun,
    isNew,
    children,
}: {
    form: InertiaForm;
    urls: FormUrls;
    /** Judul daftar, mis. "FAQ". */
    label: string;
    /** Kata benda untuk judul, mis. "FAQ" → "Tambah FAQ". */
    noun: string;
    isNew: boolean;
    children: ReactNode;
}) {
    const title = `${isNew ? "Tambah" : "Ubah"} ${noun}`;

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                breadcrumbs={[{ label, url: urls.index }, { label: title }]}
                actions={
                    urls.destroy && (
                        <ActionButton
                            label="Hapus"
                            url={urls.destroy}
                            method="delete"
                            icon="trash"
                            confirm={`Hapus ${noun} ini?`}
                        />
                    )
                }
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();

                    if (urls.update) {
                        // PHP tidak membaca multipart lewat PUT; kirim POST dengan _method=put.
                        form.transform(
                            (d: object) => ({ ...d, _method: "put" }) as never,
                        );
                        form.post(urls.update, { forceFormData: true });
                    } else {
                        form.post(urls.store as string, {
                            forceFormData: true,
                        });
                    }
                }}
            >
                {children}
                <Group justify="flex-end" mt="md">
                    <Button
                        component={Link}
                        href={urls.index}
                        variant="default"
                    >
                        Batal
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        Simpan
                    </Button>
                </Group>
            </form>
        </>
    );
}
