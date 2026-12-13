import { Head, router } from '@inertiajs/react';
import { IconPackageImport } from '@tabler/icons-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    Btn,
    Card,
    Chip,
    DateField,
    Dock,
    Header,
    Note,
    Section,
    Sheet,
    TextArea,
    TextField,
    Tile,
    hariTanggal,
    mobileLayout,
} from '@/admin/mobile';
import { DesktopLink, ScanButton, SerialList, qty } from '../_parts';

type Line = {
    id: number;
    item: {
        name: string;
        sku: string;
        unit: string;
        tracking: 'none' | 'serial' | 'batch';
    };
    qty: number;
    max: number | null;
    batch_no: string;
    expiry_date: string;
    serials: string[];
};

type Props = {
    receipt: {
        id: number;
        number: string;
        status: string;
        status_label: string;
        received_on: string;
        warehouse: string;
        purchase_order: string | null;
        supplier_name: string | null;
        supplier_doc_no: string;
        notes: string;
        lines: Line[];
    };
    editable: boolean;
    urls: {
        index: string;
        save: string | null;
        post: string | null;
        desktop: string;
    };
};

type LineState = {
    id: number;
    skip: boolean;
    qty: string;
    batch_no: string;
    expiry_date: string;
    serials: string[];
    input: string;
    note: string | null;
};

const dateLong = (iso: string) =>
    hariTanggal(iso, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="m-line">
            <div className="m-grow">
                <div className="m-xs">{label}</div>
                <div
                    style={{
                        fontWeight: 600,
                        overflowWrap: 'anywhere',
                        whiteSpace: 'pre-line',
                    }}
                >
                    {children}
                </div>
            </div>
        </div>
    );
}

function Info({ r }: { r: Props['receipt'] }) {
    return (
        <Card>
            <div className="m-row m-gap12">
                <Tile icon={IconPackageImport} tone="green" />
                <div className="m-grow">
                    <div className="m-h3">
                        {r.supplier_name ?? 'Tanpa pemasok'}
                    </div>
                    <div className="m-s m-mt4">
                        {[
                            r.purchase_order,
                            r.warehouse,
                            dateLong(r.received_on),
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </div>
                </div>
            </div>
        </Card>
    );
}

/** Pisahkan hasil pindai atau tempelan (beberapa nomor sekaligus) menjadi nomor-nomor seri. */
const split = (raw: string) => raw.split(/[\s,;]+/).filter(Boolean);

function Editor({ receipt: r, urls }: Pick<Props, 'receipt' | 'urls'>) {
    const [lines, setLines] = useState<LineState[]>(() =>
        r.lines.map((l) => ({
            id: l.id,
            skip: false,
            qty: String(l.qty),
            batch_no: l.batch_no,
            expiry_date: l.expiry_date,
            serials: l.serials,
            input: '',
            note: null,
        })),
    );
    const [docNo, setDocNo] = useState(r.supplier_doc_no);
    const [notes, setNotes] = useState(r.notes);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<'save' | 'post' | null>(null);
    const [confirm, setConfirm] = useState(false);

    const patch = (id: number, change: Partial<LineState>) =>
        setLines((cur) =>
            cur.map((l) => (l.id === id ? { ...l, ...change } : l)),
        );

    const addSerials = (id: number, raw: string) => {
        const current = lines.find((l) => l.id === id);

        if (!current) {
            return;
        }

        const incoming = split(raw);
        const fresh = incoming.filter(
            (s, i) => !current.serials.includes(s) && incoming.indexOf(s) === i,
        );
        patch(id, {
            serials: [...current.serials, ...fresh],
            input: '',
            note:
                fresh.length < incoming.length
                    ? 'Nomor seri yang sudah ada di daftar tidak ditambahkan lagi.'
                    : null,
        });
    };

    const active = lines.filter((l) => !l.skip);
    const meta = (id: number) => r.lines.find((l) => l.id === id) as Line;
    const payload = {
        supplier_doc_no: docNo,
        notes,
        lines: active.map((l) => {
            const tracking = meta(l.id).item.tracking;

            return {
                id: l.id,
                qty: l.qty.replace(',', '.'),
                batch_no: tracking === 'batch' ? l.batch_no : null,
                expiry_date:
                    tracking === 'batch' ? l.expiry_date || null : null,
                serials: tracking === 'serial' ? l.serials : null,
            };
        }),
    };
    // Galat server memakai nomor urut di `lines` yang dikirim (baris yang dilewati tidak ikut); petakan kembali ke id baris.
    const lineError = (id: number, field: string) => {
        const index = active.findIndex((l) => l.id === id);

        return index < 0 ? undefined : errors[`lines.${index}.${field}`];
    };
    const general = Object.entries(errors)
        .filter(
            ([k]) =>
                !/^lines\.\d+\.(qty|batch_no|expiry_date|serials)$/.test(k),
        )
        .map(([, v]) => v)[0];

    const submit = (kind: 'save' | 'post') => {
        const url = kind === 'save' ? urls.save : urls.post;

        if (!url) {
            return;
        }

        router.visit(url, {
            method: kind === 'save' ? 'put' : 'post',
            data: payload,
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setBusy(kind);
                setErrors({});
            },
            onError: (e) => {
                setErrors(e);
                setConfirm(false);
            },
            onFinish: () => {
                setBusy(null);
                setConfirm(false);
            },
        });
    };

    const totalQty = active.reduce(
        (sum, l) => sum + (Number(l.qty.replace(',', '.')) || 0),
        0,
    );

    return (
        <>
            <Info r={r} />
            {general && (
                <div className="m-mt12">
                    <Note tone="red">{general}</Note>
                </div>
            )}

            <Section title="Barang diterima" />
            <div className="m-list">
                {lines.map((l) => {
                    const m = meta(l.id);
                    const tracking = m.item.tracking;
                    const over =
                        m.max !== null &&
                        (Number(l.qty.replace(',', '.')) || 0) > m.max + 0.005;

                    return (
                        <Card key={l.id}>
                            <div
                                className="m-row m-between m-gap10"
                                style={{ alignItems: 'flex-start' }}
                            >
                                <div className="m-grow">
                                    <div className="m-xs">{m.item.sku}</div>
                                    <div
                                        className="m-h3"
                                        style={{
                                            marginTop: 2,
                                            opacity: l.skip ? 0.5 : 1,
                                        }}
                                    >
                                        {m.item.name}
                                    </div>
                                    {m.max !== null && (
                                        <div className="m-s m-mt4">
                                            Sisa pesanan {qty(m.max)}{' '}
                                            {m.item.unit}
                                        </div>
                                    )}
                                </div>
                                <Btn
                                    small
                                    auto
                                    variant={l.skip ? 'soft' : 'ghost'}
                                    onClick={() =>
                                        patch(l.id, { skip: !l.skip })
                                    }
                                >
                                    {l.skip ? 'Terima lagi' : 'Tidak datang'}
                                </Btn>
                            </div>

                            {l.skip ? (
                                <div className="m-s m-mt10">
                                    Tidak diterima: baris ini dihapus dari draf
                                    saat disimpan, sisanya tetap di pesanan.
                                </div>
                            ) : (
                                <div className="m-col m-gap10 m-mt12">
                                    <TextField
                                        label={`Jumlah diterima (${m.item.unit})`}
                                        value={l.qty}
                                        inputMode="decimal"
                                        onChange={(v) =>
                                            patch(l.id, { qty: v })
                                        }
                                        error={lineError(l.id, 'qty')}
                                    />
                                    {over && m.max !== null && (
                                        <Note tone="amber">
                                            Melebihi sisa pesanan ({qty(m.max)}
                                            ); posting akan ditolak.
                                        </Note>
                                    )}

                                    {tracking === 'batch' && (
                                        <>
                                            <TextField
                                                label="Nomor batch"
                                                value={l.batch_no}
                                                autoCapitalize="characters"
                                                onChange={(v) =>
                                                    patch(l.id, { batch_no: v })
                                                }
                                                error={lineError(
                                                    l.id,
                                                    'batch_no',
                                                )}
                                            />
                                            <DateField
                                                label="Kedaluwarsa"
                                                value={l.expiry_date}
                                                onChange={(v) =>
                                                    patch(l.id, {
                                                        expiry_date: v,
                                                    })
                                                }
                                                error={lineError(
                                                    l.id,
                                                    'expiry_date',
                                                )}
                                            />
                                        </>
                                    )}

                                    {tracking === 'serial' && (
                                        <div className="m-col m-gap10">
                                            <div className="m-row m-between">
                                                <span className="m-h3">
                                                    Nomor seri
                                                </span>
                                                <Chip
                                                    tone={
                                                        l.serials.length ===
                                                        (Number(
                                                            l.qty.replace(
                                                                ',',
                                                                '.',
                                                            ),
                                                        ) || 0)
                                                            ? 'green'
                                                            : 'amber'
                                                    }
                                                >
                                                    {l.serials.length} dari{' '}
                                                    {qty(
                                                        Number(
                                                            l.qty.replace(
                                                                ',',
                                                                '.',
                                                            ),
                                                        ) || 0,
                                                    )}
                                                </Chip>
                                            </div>
                                            <form
                                                className="m-row m-gap10"
                                                onSubmit={(e: FormEvent) => {
                                                    e.preventDefault();
                                                    addSerials(l.id, l.input);
                                                }}
                                            >
                                                <TextField
                                                    className="m-grow"
                                                    label="Ketik atau pindai"
                                                    value={l.input}
                                                    autoCapitalize="characters"
                                                    autoComplete="off"
                                                    enterKeyHint="done"
                                                    onChange={(v) =>
                                                        patch(l.id, {
                                                            input: v,
                                                        })
                                                    }
                                                />
                                                <ScanButton
                                                    onScan={(v) =>
                                                        addSerials(l.id, v)
                                                    }
                                                />
                                                <Btn
                                                    auto
                                                    type="submit"
                                                    variant="soft"
                                                    disabled={
                                                        l.input.trim() === ''
                                                    }
                                                >
                                                    Tambah
                                                </Btn>
                                            </form>
                                            {l.note && (
                                                <div className="m-s">
                                                    {l.note}
                                                </div>
                                            )}
                                            {lineError(l.id, 'serials') && (
                                                <div className="m-errtext">
                                                    {lineError(l.id, 'serials')}
                                                </div>
                                            )}
                                            <SerialList
                                                serials={l.serials}
                                                onRemove={(i) =>
                                                    patch(l.id, {
                                                        serials:
                                                            l.serials.filter(
                                                                (_, n) =>
                                                                    n !== i,
                                                            ),
                                                    })
                                                }
                                            />
                                        </div>
                                    )}
                                </div>
                            )}
                        </Card>
                    );
                })}
            </div>

            <Section title="Dokumen" />
            <div className="m-col m-gap10">
                <TextField
                    label="No. surat jalan pemasok"
                    value={docNo}
                    onChange={setDocNo}
                    error={errors.supplier_doc_no}
                />
                <TextArea
                    label="Catatan"
                    value={notes}
                    onChange={setNotes}
                    error={errors.notes}
                />
            </div>
            <div className="m-mt16">
                <DesktopLink href={urls.desktop} />
            </div>

            <Dock>
                <div className="m-row m-gap10">
                    <Btn
                        variant="line"
                        loading={busy === 'save'}
                        disabled={busy !== null || active.length === 0}
                        onClick={() => submit('save')}
                    >
                        Simpan draf
                    </Btn>
                    <Btn
                        disabled={busy !== null || active.length === 0}
                        onClick={() => setConfirm(true)}
                    >
                        Posting
                    </Btn>
                </div>
            </Dock>
            <Sheet
                open={confirm}
                onClose={() => busy === null && setConfirm(false)}
                title="Posting penerimaan?"
            >
                <div className="m-s">
                    {active.length} barang, total {qty(totalQty)} masuk ke stok{' '}
                    {r.warehouse}. Harga pokok dan jurnal otomatis ikut dibuat.
                    Setelah diposting dokumen terkunci; salah input dikoreksi
                    lewat penyesuaian stok.
                </div>
                <div className="m-col m-gap10 m-mt16">
                    <Btn
                        loading={busy === 'post'}
                        onClick={() => submit('post')}
                    >
                        Ya, posting {r.number}
                    </Btn>
                    <Btn
                        variant="line"
                        disabled={busy !== null}
                        onClick={() => setConfirm(false)}
                    >
                        Batal
                    </Btn>
                </div>
            </Sheet>
        </>
    );
}

function ReadOnly({ receipt: r, urls }: Pick<Props, 'receipt' | 'urls'>) {
    return (
        <>
            <Info r={r} />
            <Section title="Barang diterima" />
            <div className="m-list">
                {r.lines.map((l) => (
                    <Card key={l.id}>
                        <div
                            className="m-row m-between m-gap10"
                            style={{ alignItems: 'flex-start' }}
                        >
                            <div className="m-grow">
                                <div className="m-xs">{l.item.sku}</div>
                                <div className="m-h3" style={{ marginTop: 2 }}>
                                    {l.item.name}
                                </div>
                                {l.batch_no && (
                                    <div className="m-s m-mt4">
                                        Batch {l.batch_no}
                                        {l.expiry_date
                                            ? ` · kedaluwarsa ${hariTanggal(l.expiry_date, { day: 'numeric', month: 'short', year: 'numeric' })}`
                                            : ''}
                                    </div>
                                )}
                            </div>
                            <div style={{ textAlign: 'right', flex: 'none' }}>
                                <span
                                    className="m-num"
                                    style={{ fontSize: 30, lineHeight: 1 }}
                                >
                                    {qty(l.qty)}
                                </span>
                                <span className="m-xs"> {l.item.unit}</span>
                            </div>
                        </div>
                        {l.serials.length > 0 && (
                            <div className="m-mt10">
                                <SerialList serials={l.serials} />
                            </div>
                        )}
                    </Card>
                ))}
            </div>
            {(r.supplier_doc_no || r.notes) && (
                <>
                    <Section title="Dokumen" />
                    <div className="m-card m-flat">
                        {r.supplier_doc_no && (
                            <Fact label="No. surat jalan pemasok">
                                {r.supplier_doc_no}
                            </Fact>
                        )}
                        {r.notes && <Fact label="Catatan">{r.notes}</Fact>}
                    </div>
                </>
            )}
            {r.status === 'draft' && (
                <div className="m-mt16">
                    <Note tone="amber">
                        Draf ini hanya bisa dilihat; mengisi dan memposting
                        butuh izin mengelola stok.
                    </Note>
                </div>
            )}
            <div className="m-mt16">
                <DesktopLink href={urls.desktop} />
            </div>
        </>
    );
}

export default function TerimaShow({ receipt, editable, urls }: Props) {
    return (
        <>
            <Head title={receipt.number} />
            <Header
                title={receipt.number}
                subtitle={receipt.purchase_order}
                back={urls.index}
                right={
                    <Chip tone={receipt.status === 'draft' ? 'amber' : 'green'}>
                        {receipt.status_label}
                    </Chip>
                }
            />
            {editable ? (
                // Baris yang dibuang saat disimpan mengganti daftar id: isian dimuat ulang dari server.
                <Editor
                    key={receipt.lines.map((l) => l.id).join('-')}
                    receipt={receipt}
                    urls={urls}
                />
            ) : (
                <ReadOnly receipt={receipt} urls={urls} />
            )}
        </>
    );
}

TerimaShow.layout = mobileLayout({ nav: false, dock: true });
