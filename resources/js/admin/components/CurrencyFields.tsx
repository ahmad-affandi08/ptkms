import { NumberField, SelectField } from './fields';
import type { FormLike } from './field-utils';

/**
 * Mata uang dokumen dan kurs ke rupiah. Rupiah tidak butuh kurs; valuta asing menampilkan isian kurs (kosong = kurs tanggal dokumen).
 * `rates` adalah kurs terbaru per mata uang untuk petunjuk. `lockCurrency` mengunci pilihan (mis. tagihan dari pesanan).
 */
export function CurrencyFields({
    form,
    currencies,
    rates,
    lockCurrency,
    currencyName = 'currency',
    rateName = 'exchange_rate',
}: {
    form: FormLike;
    currencies: Record<string, string>;
    rates: Record<string, number>;
    lockCurrency?: boolean;
    currencyName?: string;
    rateName?: string;
}) {
    const current = String(
        (form.data as Record<string, string | undefined>)[currencyName] ??
            'IDR',
    );
    const foreign = current !== 'IDR';

    return (
        <>
            <SelectField
                form={form}
                name={currencyName}
                label="Mata uang"
                options={currencies}
                allowDeselect={false}
                disabled={lockCurrency}
                description={
                    lockCurrency
                        ? 'Mengikuti pesanan.'
                        : 'Angka dokumen dalam mata uang ini; jurnal tetap dalam rupiah.'
                }
            />
            {foreign ? (
                <NumberField
                    form={form}
                    name={rateName}
                    label={`Kurs (Rp per 1 ${current})`}
                    min={0}
                    decimalScale={6}
                    description={
                        rates[current]
                            ? `Kosongkan untuk memakai kurs tanggal dokumen (terbaru Rp ${rates[current].toLocaleString('id-ID')}).`
                            : 'Kurs belum diisi di Mata Uang & Kurs; isi di sini.'
                    }
                />
            ) : (
                <div />
            )}
        </>
    );
}
