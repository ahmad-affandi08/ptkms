import { Head, useForm } from '@inertiajs/react';
import { IconCheck } from '@tabler/icons-react';
import {
    Btn,
    DateField,
    Dock,
    Header,
    Seg,
    SelectField,
    TextField,
    mobileLayout,
    rupiah,
} from '@/admin/mobile';

type Option = { value: string; label: string };

const toOptions = (map: Record<string, string>): Option[] =>
    Object.entries(map).map(([value, label]) => ({ value, label }));

export default function ProspekForm({
    customers,
    can_add_customer,
    types,
    sources,
    urls,
}: {
    customers: Option[];
    can_add_customer: boolean;
    types: Record<string, string>;
    sources: Record<string, string>;
    urls: { index: string; store: string };
}) {
    const form = useForm({
        new_customer: can_add_customer && customers.length === 0,
        customer_id: '',
        customer_name: '',
        customer_type: 'hospital',
        title: '',
        amount: '',
        expected_close: '',
        source: '',
    });
    const { data, setData, errors } = form;

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(urls.store);
            }}
        >
            <Head title="Prospek baru" />
            <Header title="Prospek baru" back={urls.index} />
            <div className="m-col m-gap12 m-mt16">
                {can_add_customer && (
                    <Seg
                        options={[
                            { value: 'lama', label: 'Pelanggan terdaftar' },
                            { value: 'baru', label: 'Pelanggan baru' },
                        ]}
                        value={data.new_customer ? 'baru' : 'lama'}
                        onChange={(v) => setData('new_customer', v === 'baru')}
                    />
                )}
                {data.new_customer ? (
                    <>
                        <TextField
                            label="Nama pelanggan"
                            value={data.customer_name}
                            onChange={(v) => setData('customer_name', v)}
                            error={errors.customer_name}
                            placeholder="RS Sehat Sentosa"
                            maxLength={160}
                        />
                        <SelectField
                            label="Jenis"
                            value={data.customer_type}
                            onChange={(v) => setData('customer_type', v)}
                            options={toOptions(types)}
                            error={errors.customer_type}
                        />
                    </>
                ) : (
                    <SelectField
                        label="Pelanggan"
                        value={data.customer_id}
                        onChange={(v) => setData('customer_id', v)}
                        options={customers}
                        placeholder="Pilih pelanggan"
                        error={errors.customer_id}
                    />
                )}
                <TextField
                    label="Kebutuhan"
                    value={data.title}
                    onChange={(v) => setData('title', v)}
                    error={errors.title}
                    placeholder="Pengadaan 2 ventilator"
                    maxLength={160}
                />
                <TextField
                    label={`Perkiraan nilai${data.amount ? ` (${rupiah(data.amount)})` : ''}`}
                    value={data.amount}
                    onChange={(v) => setData('amount', v.replace(/\D/g, ''))}
                    error={errors.amount}
                    inputMode="numeric"
                />
                <DateField
                    label="Target jadi beli"
                    value={data.expected_close}
                    onChange={(v) => setData('expected_close', v)}
                    error={errors.expected_close}
                />
                <SelectField
                    label="Sumber"
                    value={data.source}
                    onChange={(v) => setData('source', v)}
                    options={toOptions(sources)}
                    placeholder="Tidak diisi"
                    error={errors.source}
                />
            </div>
            <Dock>
                <Btn type="submit" icon={IconCheck} loading={form.processing}>
                    Simpan prospek
                </Btn>
            </Dock>
        </form>
    );
}

ProspekForm.layout = mobileLayout({ nav: false, dock: true });
