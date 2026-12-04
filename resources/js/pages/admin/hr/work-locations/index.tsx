import { Head, useForm } from '@inertiajs/react';
import { Badge, Button, Group, SimpleGrid, Text } from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { useState } from 'react';
import {
    ActionButton,
    DataTable,
    NumberField,
    PageHeader,
    SelectField,
    SwitchField,
    TextField,
} from '@/admin/components';
import type { Column } from '@/admin/components';
import type { Paginated } from '@/admin/lib/types';
import { MasterModal } from '../_parts/MasterModal';

type Row = {
    id: number;
    name: string;
    address: string | null;
    latitude: number;
    longitude: number;
    radius_m: number;
    timezone: string;
    timezone_label: string;
    is_active: boolean;
    update_url: string;
    destroy_url: string | null;
};

/** `row` untuk ubah; `{latitude, longitude}` untuk tambah dari lokasi saya; `null` untuk tambah kosong. */
type Editing = { row?: Row; here?: { latitude: number; longitude: number } };

function LocationModal({
    editing,
    storeUrl,
    timezones,
    onClose,
}: {
    editing: Editing;
    storeUrl: string;
    timezones: Record<string, string>;
    onClose: () => void;
}) {
    const row = editing.row;
    const form = useForm({
        name: row?.name ?? '',
        address: row?.address ?? '',
        latitude: (row?.latitude ?? editing.here?.latitude ?? '') as
            | number
            | '',
        longitude: (row?.longitude ?? editing.here?.longitude ?? '') as
            | number
            | '',
        radius_m: (row?.radius_m ?? 100) as number | '',
        timezone: row?.timezone ?? 'Asia/Jakarta',
        is_active: row?.is_active ?? true,
    });
    const done = { preserveScroll: true, onSuccess: onClose };

    return (
        <MasterModal
            title={row ? 'Ubah lokasi kerja' : 'Tambah lokasi kerja'}
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                row
                    ? form.put(row.update_url, done)
                    : form.post(storeUrl, done)
            }
        >
            <TextField
                form={form}
                name="name"
                label="Nama lokasi"
                required
                maxLength={100}
            />
            <TextField
                form={form}
                name="address"
                label="Alamat"
                maxLength={255}
            />
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                <NumberField
                    form={form}
                    name="latitude"
                    label="Lintang (latitude)"
                    required
                    decimalScale={7}
                    thousandSeparator=""
                    decimalSeparator="."
                    allowNegative
                    description="Salin dari Google Maps: klik kanan titik lokasi, angka pertama."
                />
                <NumberField
                    form={form}
                    name="longitude"
                    label="Bujur (longitude)"
                    required
                    decimalScale={7}
                    thousandSeparator=""
                    decimalSeparator="."
                    description="Angka kedua dari Google Maps."
                />
                <NumberField
                    form={form}
                    name="radius_m"
                    label="Radius absen (meter)"
                    required
                    min={20}
                    max={5000}
                    decimalScale={0}
                    rightSection={<Text size="xs">m</Text>}
                    description="Karyawan tipe Kantor hanya bisa absen di dalam radius ini."
                />
                <SelectField
                    form={form}
                    name="timezone"
                    label="Zona waktu"
                    required
                    options={timezones}
                    allowDeselect={false}
                />
            </SimpleGrid>
            <SwitchField form={form} name="is_active" label="Aktif" />
        </MasterModal>
    );
}

const columns: Column<Row>[] = [
    {
        key: 'name',
        label: 'Lokasi',
        sortable: true,
        render: (r) => (
            <div>
                <Text size="sm" fw={600}>
                    {r.name}
                </Text>
                {r.address && (
                    <Text size="xs" c="dimmed">
                        {r.address}
                    </Text>
                )}
            </div>
        ),
    },
    {
        key: 'radius_m',
        label: 'Radius',
        sortable: true,
        render: (r) => `${r.radius_m} m`,
    },
    { key: 'timezone_label', label: 'Zona', hideOnMobile: true },
    {
        key: 'is_active',
        label: 'Aktif',
        render: (r) => (
            <Badge color={r.is_active ? 'green' : 'gray'} variant="light">
                {r.is_active ? 'Aktif' : 'Nonaktif'}
            </Badge>
        ),
    },
];

export default function WorkLocations({
    table,
    options,
    urls,
}: {
    table: Paginated<Row>;
    options: { timezones: Record<string, string> };
    urls: { store: string };
}) {
    const [editing, setEditing] = useState<Editing | null>(null);
    const [locating, setLocating] = useState(false);

    // Titik diambil dari GPS peramban, lalu formulir tambah dibuka dengan koordinat terisi.
    const useHere = () => {
        if (!navigator.geolocation) {
            notifications.show({
                color: 'red',
                message: 'Peramban tidak mendukung lokasi.',
            });

            return;
        }

        setLocating(true);
        navigator.geolocation.getCurrentPosition(
            (p) => {
                setLocating(false);
                setEditing({
                    here: {
                        latitude: Number(p.coords.latitude.toFixed(7)),
                        longitude: Number(p.coords.longitude.toFixed(7)),
                    },
                });
            },
            (e) => {
                setLocating(false);
                notifications.show({
                    color: 'red',
                    message: `Lokasi tidak bisa dibaca: ${e.message}`,
                });
            },
            { enableHighAccuracy: true, timeout: 20000 },
        );
    };

    return (
        <>
            <Head title="Lokasi Kerja" />
            <PageHeader
                title="Lokasi Kerja"
                description="Titik dan radius absen karyawan tipe Kantor."
                breadcrumbs={[
                    { label: 'Pengaturan SDM' },
                    { label: 'Lokasi Kerja' },
                ]}
                actions={
                    <Group gap="xs">
                        <Button
                            variant="default"
                            loading={locating}
                            onClick={useHere}
                        >
                            Tambah dari lokasi saya
                        </Button>
                        <Button onClick={() => setEditing({})}>Tambah</Button>
                    </Group>
                }
            />
            <DataTable
                table={table}
                columns={columns}
                searchPlaceholder="Cari lokasi…"
                emptyText="Belum ada lokasi kerja."
                rowActions={(r) => (
                    <>
                        <Button
                            size="xs"
                            variant="default"
                            onClick={() => setEditing({ row: r })}
                        >
                            Ubah
                        </Button>
                        {r.destroy_url && (
                            <ActionButton
                                label="Hapus"
                                url={r.destroy_url}
                                method="delete"
                                iconOnly
                                icon="trash"
                                confirm={`Hapus lokasi ${r.name}?`}
                            />
                        )}
                    </>
                )}
            />
            {editing && (
                <LocationModal
                    key={editing.row?.id ?? JSON.stringify(editing.here ?? 'new')}
                    editing={editing}
                    storeUrl={urls.store}
                    timezones={options.timezones}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
