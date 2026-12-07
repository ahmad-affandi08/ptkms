<?php

namespace App\Domain\Accounting\Support;

use Carbon\CarbonImmutable;
use DomainException;
use Throwable;

/**
 * Membaca CSV mutasi rekening koran. Kolom dikenali dari judulnya: tanggal, keterangan, lalu jumlah bertanda (+ masuk, − keluar)
 * atau pasangan Debit (uang keluar) dan Kredit (uang masuk) seperti di rekening koran. Pemisah titik koma, koma, atau tab.
 */
final class StatementCsv
{
    private const DATE = ['tanggal', 'tgl', 'date', 'tanggal transaksi'];

    private const TEXT = ['keterangan', 'uraian', 'deskripsi', 'description', 'remark', 'berita'];

    private const AMOUNT = ['jumlah', 'amount', 'nominal', 'mutasi'];

    private const OUT = ['debit', 'keluar', 'uang keluar', 'db'];

    private const IN = ['kredit', 'masuk', 'uang masuk', 'cr', 'credit'];

    /** @return list<array{date: string, description: string, amount: float}> */
    public static function parse(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $raw = ltrim(str_replace("\r\n", "\n", str_replace("\r", "\n", $raw)), "\xEF\xBB\xBF");
        $lines = array_values(array_filter(explode("\n", $raw), fn ($l) => trim($l) !== ''));
        $lines || throw new DomainException('Berkas kosong.');

        $delimiter = collect([';', ',', "\t"])->sortByDesc(fn ($d) => substr_count($lines[0], $d))->first();
        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), str_getcsv($lines[0], $delimiter, '"', ''));
        $find = fn (array $names) => collect($header)->search(fn ($h) => in_array($h, $names, true));

        $date = $find(self::DATE);
        $text = $find(self::TEXT);
        $amount = $find(self::AMOUNT);
        $out = $find(self::OUT);
        $in = $find(self::IN);
        $date === false && throw new DomainException('Kolom tanggal tidak ditemukan (judul: Tanggal).');
        ($amount !== false || ($out !== false && $in !== false)) || throw new DomainException('Kolom jumlah tidak ditemukan (judul: Jumlah, atau Debit dan Kredit).');

        $rows = [];
        foreach (array_slice($lines, 1) as $n => $line) {
            $cells = str_getcsv($line, $delimiter, '"', '');
            $label = 'Baris '.($n + 2);
            $value = $amount !== false
                ? self::number((string) ($cells[$amount] ?? ''), $label)
                : self::number((string) ($cells[$in] ?? ''), $label, true) - self::number((string) ($cells[$out] ?? ''), $label, true);
            if (abs($value) >= 0.005) {
                $rows[] = ['date' => self::date((string) ($cells[$date] ?? ''), $label), 'description' => trim((string) ($text !== false ? ($cells[$text] ?? '') : '')), 'amount' => round($value, 2)];
            }
        }
        $rows || throw new DomainException('Tidak ada mutasi bernilai di berkas ini.');

        return $rows;
    }

    private static function date(string $value, string $label): string
    {
        $value = trim($value);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'd-m-y', 'd.m.Y'] as $format) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!'.$format, $value);
            } catch (Throwable) {
                continue;
            }
            if ($parsed && $parsed->format($format) === $value) {
                return $parsed->toDateString();
            }
        }

        throw new DomainException("{$label}: tanggal \"{$value}\" tidak dikenali (pakai 31/12/2026 atau 2026-12-31).");
    }

    /** Angka gaya Indonesia (1.250.000,50) atau internasional (1,250,000.50), boleh bertanda minus, kurung, atau akhiran DB/CR. */
    private static function number(string $value, string $label, bool $emptyIsZero = false): float
    {
        $v = trim(str_ireplace(['rp', ' '], '', $value));
        if ($v === '') {
            $emptyIsZero || throw new DomainException("{$label}: jumlah kosong.");

            return 0.0;
        }
        $negative = str_starts_with($v, '-') || (str_starts_with($v, '(') && str_ends_with($v, ')')) || str_ends_with($v, '-') || (bool) preg_match('/db$/i', $v);
        $v = preg_replace('/[^\d.,]/', '', $v) ?? '';
        $comma = strrpos($v, ',');
        $dot = strrpos($v, '.');
        if ($comma !== false && $dot !== false) {
            $v = $comma > $dot ? str_replace(',', '.', str_replace('.', '', $v)) : str_replace(',', '', $v);
        } elseif ($comma !== false) {
            $v = preg_match('/,\d{1,2}$/', $v) === 1 ? str_replace(',', '.', $v) : str_replace(',', '', $v);
        } elseif ($dot !== false && preg_match('/\.\d{3}(\.|$)/', $v) === 1 && preg_match('/\.\d{1,2}$/', $v) !== 1) {
            $v = str_replace('.', '', $v);
        }
        is_numeric($v) || throw new DomainException("{$label}: jumlah \"{$value}\" tidak dikenali.");

        return $negative ? -(float) $v : (float) $v;
    }
}
