<?php

namespace App\Support;

use Minishlink\WebPush\VAPID;

/**
 * Kunci VAPID untuk notifikasi push. Dibuat sekali saat pertama dipakai dan disimpan di storage/app (di luar git dan di luar log audit);
 * mengganti kunci memutus semua langganan yang ada, jadi berkas ini jangan dihapus.
 */
final class WebPushKeys
{
    /** @var array{publicKey: string, privateKey: string}|null */
    private static ?array $keys = null;

    /** @return array{publicKey: string, privateKey: string} */
    public static function get(): array
    {
        if (self::$keys !== null) {
            return self::$keys;
        }
        $path = storage_path('app/vapid.json');
        $stored = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($stored) || ! isset($stored['publicKey'], $stored['privateKey'])) {
            $stored = VAPID::createVapidKeys();
            file_put_contents($path, json_encode($stored), LOCK_EX);
            @chmod($path, 0600);
        }

        return self::$keys = ['publicKey' => (string) $stored['publicKey'], 'privateKey' => (string) $stored['privateKey']];
    }

    public static function publicKey(): string
    {
        return self::get()['publicKey'];
    }
}
