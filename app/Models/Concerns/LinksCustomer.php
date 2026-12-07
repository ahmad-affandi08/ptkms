<?php

namespace App\Models\Concerns;

use App\Domain\Sales\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Menautkan data (laporan servis, mitra RS, proyek, testimoni) ke Pelanggan lewat `customer_id`.
 * Model mendefinisikan CUSTOMER_NAME_FIELD, kolom nama teks bebasnya. Saat disimpan: tanpa tautan, nama yang cocok dengan tepat satu
 * pelanggan menautkannya otomatis; dengan tautan tapi nama kosong, nama diisi dari pelanggan.
 */
trait LinksCustomer
{
    public static function bootLinksCustomer(): void
    {
        static::saving(function (self $model) {
            $field = constant(static::class.'::CUSTOMER_NAME_FIELD');
            $id = $model->getAttribute('customer_id');

            if ($id === null) {
                filled($model->getAttribute($field)) && $model->setAttribute('customer_id', Customer::matchingName((string) $model->getAttribute($field)));
            } elseif (blank($model->getAttribute($field))) {
                $model->setAttribute($field, Customer::query()->whereKey($id)->value('name'));
            }
        });
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
