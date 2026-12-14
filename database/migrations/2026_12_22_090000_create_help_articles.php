<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pusat Bantuan: artikel panduan (bisa diubah dari back office) dan penilaian "membantu" per pengguna. Isi awal dari database/data/help_articles.php. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_articles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140)->unique();
            $table->string('title', 150);
            $table->string('summary', 255)->nullable();
            $table->string('category', 40)->index();
            $table->string('platform', 10)->default('both');
            $table->json('permissions')->nullable();
            $table->boolean('needs_employee')->default(false);
            $table->json('steps');
            $table->text('tip')->nullable();
            $table->json('pages')->nullable();
            $table->boolean('starter')->default(false);
            $table->boolean('common')->default(false);
            $table->boolean('problem')->default(false);
            $table->date('announced_on')->nullable();
            $table->boolean('is_published')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('help_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('helpful');
            $table->timestamps();
            $table->unique(['help_article_id', 'user_id']);
        });

        $now = now();
        foreach (require database_path('data/help_articles.php') as $i => $a) {
            DB::table('help_articles')->insert([
                'slug' => $a['slug'], 'title' => $a['title'], 'summary' => $a['summary'], 'category' => $a['category'], 'platform' => $a['platform'],
                'permissions' => json_encode($a['permissions']), 'needs_employee' => $a['needs_employee'], 'steps' => json_encode($a['steps']), 'tip' => $a['tip'],
                'pages' => json_encode($a['pages']), 'starter' => $a['starter'], 'common' => $a['common'], 'problem' => $a['problem'], 'announced_on' => $a['announced_on'],
                'is_published' => true, 'sort' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('help_feedback');
        Schema::dropIfExists('help_articles');
    }
};
