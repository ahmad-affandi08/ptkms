<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\Currency;
use App\Domain\Accounting\Models\ExchangeRate;
use App\Support\Biz;
use Carbon\CarbonInterface;
use DomainException;

/** Mata uang dasar rupiah, pencarian kurs, dan konversi ke rupiah. Semua jurnal dalam rupiah; dokumen valuta asing dikonversi dengan kursnya. */
final class Fx
{
    public const BASE = 'IDR';

    public static function isBase(?string $currency): bool
    {
        return $currency === null || $currency === self::BASE;
    }

    /** Kurs rupiah per 1 satuan pada tanggal itu (kurs terakhir sampai tanggal itu); 1 untuk rupiah. Gagal bila mata uangnya tidak aktif atau belum punya kurs. */
    public static function rate(string $currency, CarbonInterface $date): float
    {
        if (self::isBase($currency)) {
            return 1.0;
        }
        Currency::query()->whereKey($currency)->where('is_active', true)->exists() || throw new DomainException("Mata uang {$currency} tidak dikenal atau tidak aktif.");

        $rate = ExchangeRate::query()->where('currency_code', $currency)->whereDate('rate_date', '<=', $date->toDateString())->orderByDesc('rate_date')->value('rate');

        return $rate !== null ? (float) $rate : throw new DomainException("Kurs {$currency} belum diisi sampai ".$date->format('d/m/Y').'. Isi di Keuangan › Mata Uang & Kurs.');
    }

    /** Kurs pada tanggal itu, atau null bila belum diisi. */
    public static function rateOrNull(string $currency, CarbonInterface $date): ?float
    {
        try {
            return self::rate($currency, $date);
        } catch (DomainException) {
            return null;
        }
    }

    /** Kurs dokumen baru: isian pengguna bila ada (harus positif), selain itu kurs tanggal dokumen. */
    public static function resolve(string $currency, CarbonInterface $date, float|int|string|null $override = null): float
    {
        if (self::isBase($currency)) {
            return 1.0;
        }
        if ($override !== null && $override !== '') {
            (float) $override > 0 || throw new DomainException('Kurs harus lebih dari nol.');
            Currency::query()->whereKey($currency)->where('is_active', true)->exists() || throw new DomainException("Mata uang {$currency} tidak dikenal atau tidak aktif.");

            return round((float) $override, 6);
        }

        return self::rate($currency, $date);
    }

    /**
     * Kurs terbaru tiap mata uang aktif sampai hari ini (untuk mengisi kurs awal di formulir).
     *
     * @return array<string, float>
     */
    public static function latest(): array
    {
        $rates = [];
        foreach (Currency::query()->where('is_active', true)->where('code', '!=', self::BASE)->pluck('code') as $code) {
            $rate = self::rateOrNull((string) $code, Biz::today());
            $rate !== null && $rates[(string) $code] = $rate;
        }

        return $rates;
    }

    /** Konversi ke rupiah, dibulatkan ke sen. */
    public static function base(float $amount, float $rate): float
    {
        return round($amount * $rate, 2);
    }

    /**
     * Mata uang yang bisa dipilih di dokumen: kode => "USD · Dolar Amerika Serikat". Rupiah selalu pertama.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return Currency::query()->where('is_active', true)->orderByRaw("code = 'IDR' desc")->orderBy('code')->get()->mapWithKeys(fn (Currency $c) => [$c->code => "{$c->code} · {$c->name}"])->all();
    }
}
