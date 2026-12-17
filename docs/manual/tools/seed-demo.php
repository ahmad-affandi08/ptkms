<?php

/**
 * Mengisi database demo `manual` dengan data fiktif untuk tangkapan layar buku panduan.
 *
 *   DB_HOST=127.0.0.1 DB_PORT=3308 DB_DATABASE=manual DB_USERNAME=root DB_PASSWORD= php docs/manual/tools/seed-demo.php [--fresh]
 *
 * Bawaan: mengosongkan semua tabel data (cepat). --fresh: drop semua tabel lalu migrate ulang (lambat, 2-3 menit di MySQL bersama).
 * Menolak jalan bila DB_DATABASE bukan `manual`. Semua data dibuat lewat model domain (jurnal, stok, nomor, status konsisten).
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

chdir(dirname(__DIR__, 3));
$db = getenv('DB_DATABASE') ?: ($_SERVER['DB_DATABASE'] ?? null) ?: ($_ENV['DB_DATABASE'] ?? null);
if ($db !== 'manual') {
    fwrite(STDERR, "Menolak jalan: DB_DATABASE harus 'manual' (sekarang: ".var_export($db, true).").\n");
    exit(1);
}
foreach (['DB_HOST' => '127.0.0.1', 'DB_PORT' => '3308'] as $k => $v) {
    if ((getenv($k) ?: '') !== $v) {
        fwrite(STDERR, "Menolak jalan: $k harus $v.\n");
        exit(1);
    }
}
// Berkas yang dibuat (foto, tanda tangan, PDF sementara) tidak boleh masuk storage/ proyek.
$store = getenv('LARAVEL_STORAGE_PATH') ?: '/tmp/claude-1000/s/430550739262/scratchpad/manual-storage';
foreach (['framework/cache', 'framework/sessions', 'framework/views', 'logs', 'app/private', 'app/public'] as $d) {
    is_dir("$store/$d") || mkdir("$store/$d", 0775, true);
}
putenv("LARAVEL_STORAGE_PATH=$store");
$_ENV['LARAVEL_STORAGE_PATH'] = $_SERVER['LARAVEL_STORAGE_PATH'] = $store;
putenv('MAIL_MAILER=log');
$_ENV['MAIL_MAILER'] = $_SERVER['MAIL_MAILER'] = 'log';

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'manual' || DB::connection()->getConfig('port') != 3308) {
    fwrite(STDERR, "Menolak jalan: koneksi bukan ke manual@3308.\n");
    exit(1);
}

$t0 = microtime(true);
echo "Mengosongkan database...\n";
if (in_array('--fresh', $argv, true)) {
    Schema::dropAllTables();
    Artisan::call('migrate', ['--force' => true]);
} else {
    $keep = ['migrations', 'currencies', 'help_articles', 'leave_types', 'permissions', 'roles', 'role_has_permissions', 'work_schedules'];
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    DB::statement('SET SESSION information_schema_stats_expiry = 0');
    $counters = DB::table('information_schema.tables')->where('table_schema', 'manual')->selectRaw('table_name as t, auto_increment as a')->get()->pluck('a', 't')->all();
    foreach (Schema::getTableListing() as $table) {
        $table = preg_replace('/^[^.]+\./', '', $table);
        // Hanya tabel yang berisi atau yang penghitung id-nya sudah maju: TRUNCATE (DDL) lambat di MySQL bersama, tetapi mengembalikan id ke 1.
        in_array($table, $keep, true) || (! DB::table($table)->exists() && (int) ($counters[$table] ?? 1) <= 1) || DB::table($table)->truncate();
    }
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    // Tabel bawaan yang bisa berubah karena demo sebelumnya dikembalikan ke keadaan migrasi.
    foreach (['model_has_roles', 'model_has_permissions', 'help_feedback'] as $table) {
        DB::table($table)->exists() && DB::table($table)->truncate();
    }
}
Cache::flush();
app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
App\Support\Access::sync();

require __DIR__.'/seed/00-helpers.php';

DB::beginTransaction();
try {
    foreach (['01-base', '02-inventory', '03-purchasing', '04-sales', '05-accounting', '06-hr', '07-payroll', '08-service-site', '09-finish'] as $part) {
        echo "== $part\n";
        require __DIR__."/seed/$part.php";
    }
    DB::commit();
} catch (Throwable $e) {
    DB::rollBack();
    Carbon\Carbon::setTestNow();
    fwrite(STDERR, "\nGAGAL: ".get_class($e).': '.$e->getMessage().' @ '.str_replace(getcwd().'/', '', $e->getFile()).':'.$e->getLine()."\n");
    foreach (array_slice($e->getTrace(), 0, 6) as $f) {
        fwrite(STDERR, '   '.(isset($f['file']) ? str_replace(getcwd().'/', '', $f['file']).':'.($f['line'] ?? '?') : '').' '.($f['class'] ?? '').($f['type'] ?? '').($f['function'] ?? '')."\n");
    }
    exit(1);
}
Carbon\Carbon::setTestNow();
Cache::flush();
printf("\nSelesai dalam %.0f detik.\n", microtime(true) - $t0);
