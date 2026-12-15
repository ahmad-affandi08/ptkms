<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Artikel panduan klaim biaya untuk pasang yang sudah berjalan; pasang baru sudah memuatnya dari migrasi pertama Pusat Bantuan.
return new class extends Migration
{
    public function up(): void
    {
        $a = (array_values(array_filter(require database_path('data/help_articles.php'), fn (array $row) => $row['slug'] === 'ajukan-klaim-biaya'))[0] ?? null);
        if (! $a || DB::table('help_articles')->where('slug', $a['slug'])->exists()) {
            return;
        }
        $now = now();
        DB::table('help_articles')->insert([
            'slug' => $a['slug'], 'title' => $a['title'], 'summary' => $a['summary'], 'category' => $a['category'], 'platform' => $a['platform'],
            'permissions' => json_encode($a['permissions']), 'needs_employee' => $a['needs_employee'], 'steps' => json_encode($a['steps']), 'tip' => $a['tip'],
            'pages' => json_encode($a['pages']), 'starter' => $a['starter'], 'common' => $a['common'], 'problem' => $a['problem'], 'announced_on' => $a['announced_on'],
            'is_published' => true, 'sort' => (int) DB::table('help_articles')->max('sort') + 10, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('help_articles')->where('slug', 'ajukan-klaim-biaya')->delete();
    }
};
