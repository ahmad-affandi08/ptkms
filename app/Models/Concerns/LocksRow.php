<?php

namespace App\Models\Concerns;

/**
 * Cek status dan sisa yang menentukan sebuah aksi harus memakai data terbaru: klik ganda atau dua pengguna bersamaan membaca baris yang sama,
 * dan tanpa kunci keduanya lolos. Panggil `lockFresh()` di awal `DB::transaction`, lalu cek ulang status dan jumlah.
 */
trait LocksRow
{
    /** Baca ulang atribut baris ini dengan kunci tulis (hanya di dalam transaksi), supaya keputusan memakai data terbaru. */
    protected function lockFresh(): void
    {
        $this->setRawAttributes(static::lockForUpdate()->whereKey($this->getKey())->firstOrFail()->getAttributes(), true);
    }
}
