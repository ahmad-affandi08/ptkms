import { useForm } from '@inertiajs/react';
import { Button, Group, Text } from '@mantine/core';
import { ActionButton, FileField, Section } from '@/admin/components';
import { MEDIA_SECTIONS } from './types';
import type { MediaItem, ReportDetail } from './types';

/** Kamera HP menghasilkan 5-12 MB per foto; dikecilkan di browser sebelum diunggah supaya cepat di sinyal lapangan. */
async function shrink(file: File, max = 1600): Promise<File> {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;

    try {
        const bmp = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(1, max / Math.max(bmp.width, bmp.height));

        if (scale === 1 && file.size < 1_500_000) return file;

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bmp.width * scale);
        canvas.height = Math.round(bmp.height * scale);
        canvas
            .getContext('2d')
            ?.drawImage(bmp, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise<Blob | null>((ok) =>
            canvas.toBlob(ok, 'image/jpeg', 0.85),
        );

        return blob
            ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', {
                  type: 'image/jpeg',
              })
            : file;
    } catch {
        return file;
    }
}

function Thumb({ item }: { item: MediaItem }) {
    const image = item.mime?.startsWith('image/');

    return (
        <div className="flex w-28 flex-col gap-1">
            <a
                href={item.url ?? undefined}
                target="_blank"
                rel="noreferrer"
                className="block overflow-hidden rounded border border-stone-200 bg-stone-50"
            >
                {image && item.url ? (
                    <img
                        src={item.url}
                        alt={item.name}
                        loading="lazy"
                        className="h-24 w-28 object-cover"
                    />
                ) : (
                    <span className="flex h-24 w-28 items-center justify-center p-1 text-center text-xs break-all text-stone-600">
                        {item.name}
                    </span>
                )}
            </a>
            <ActionButton
                label="Hapus"
                url={item.delete_url}
                method="delete"
                icon="trash"
                size="xs"
                confirm={`Hapus ${item.name}?`}
            />
        </div>
    );
}

function Collection({
    report,
    section,
}: {
    report: ReportDetail;
    section: (typeof MEDIA_SECTIONS)[number];
}) {
    const form = useForm<{ collection: string; files: File[] }>({
        collection: section.key,
        files: [],
    });
    const items = report.media[section.key];
    const accept = section.photo
        ? 'image/jpeg,image/png,image/webp'
        : 'application/pdf,.doc,.docx';
    const errors = Object.entries(form.errors).filter(([k]) =>
        k.startsWith('files'),
    );

    return (
        <div className="mb-5 last:mb-0">
            <Text fw={600} size="sm" mb={6}>
                {section.label}
                {section.max ? ` (maks. ${section.max})` : ''}
            </Text>
            {items.length > 0 ? (
                <Group gap="sm" align="flex-start" mb="sm">
                    {items.map((m) => (
                        <Thumb key={m.id} item={m} />
                    ))}
                </Group>
            ) : (
                <Text size="sm" c="dimmed" mb="xs">
                    Belum ada berkas.
                </Text>
            )}
            {(section.max === null || items.length < section.max) && (
                <Group align="flex-end" gap="xs" wrap="wrap">
                    <div className="min-w-0 flex-1 basis-60">
                        <FileField
                            form={form}
                            name="files"
                            multiple
                            accept={accept}
                            placeholder={
                                section.photo
                                    ? 'Pilih foto'
                                    : 'Pilih PDF/dokumen'
                            }
                            onValueChange={(files: File[] | null) => {
                                if (section.photo && files) {
                                    void Promise.all(
                                        files.map((f) => shrink(f)),
                                    ).then((r) => form.setData('files', r));
                                }
                            }}
                        />
                    </div>
                    <Button
                        variant="default"
                        disabled={form.data.files.length === 0}
                        loading={form.processing}
                        onClick={() =>
                            form.post(report.urls.media, {
                                preserveScroll: true,
                                forceFormData: true,
                                onSuccess: () => form.reset('files'),
                            })
                        }
                    >
                        Unggah
                    </Button>
                </Group>
            )}
            {errors.map(([k, v]) => (
                <Text key={k} size="xs" c="red" mt={4}>
                    {v}
                </Text>
            ))}
        </div>
    );
}

/** Foto dan lampiran laporan; tiap koleksi punya unggahan sendiri sehingga isian formulir utama tidak ikut terkirim ulang. */
export function MediaSection({ report }: { report: ReportDetail }) {
    return (
        <Section
            title="Foto & lampiran"
            description="Disimpan di penyimpanan privat; hanya pengguna yang berhak yang bisa membukanya."
        >
            {MEDIA_SECTIONS.map((s) => (
                <Collection key={s.key} report={report} section={s} />
            ))}
        </Section>
    );
}
