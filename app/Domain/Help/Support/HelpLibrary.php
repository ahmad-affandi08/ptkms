<?php

namespace App\Domain\Help\Support;

use App\Domain\Help\Models\HelpArticle;
use App\Domain\Help\Models\HelpFeedback;
use App\Domain\Hr\Support\Staff;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

/** Aturan siapa melihat artikel mana, dan bentuk datanya untuk layar (HP maupun back office). */
final class HelpLibrary
{
    /**
     * Artikel terbit yang relevan bagi pengguna: izinnya cocok, dan yang butuh data karyawan hanya untuk karyawan aktif.
     *
     * @param  'mobile'|'desktop'|null  $platform  null = semua (membuka artikel lewat tautan)
     * @return Collection<int, HelpArticle>
     */
    public static function for(User $user, ?string $platform = null): Collection
    {
        $employee = Staff::of($user) !== null;

        return HelpArticle::query()->where('is_published', true)
            ->when($platform, fn ($q) => $q->whereIn('platform', [$platform, 'both']))
            ->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (HelpArticle $a) => (! $a->permissions || $user->canAny($a->permissions)) && (! $a->needs_employee || $employee))
            ->values();
    }

    /** @return array<string, mixed> */
    public static function card(HelpArticle $a): array
    {
        return [
            'slug' => $a->slug, 'title' => $a->title, 'summary' => $a->summary, 'category' => $a->category,
            'category_label' => HelpArticle::CATEGORIES[$a->category] ?? $a->category, 'steps_count' => count($a->steps),
            'starter' => $a->starter, 'common' => $a->common, 'problem' => $a->problem, 'announced_on' => $a->announced_on?->toDateString(),
            // Teks untuk pencarian di sisi klien (jumlah artikelnya puluhan).
            'text' => mb_strtolower($a->title.' '.$a->summary.' '.implode(' ', $a->steps).' '.$a->tip),
        ];
    }

    /** @return array<string, mixed> */
    public static function full(HelpArticle $a, User $user): array
    {
        $mine = HelpFeedback::query()->where('help_article_id', $a->id)->where('user_id', $user->id)->first();

        return [
            ...self::card($a), 'steps' => $a->steps, 'tip' => $a->tip, 'helpful' => $mine?->helpful,
        ];
    }

    /** Nomor WhatsApp admin dalam bentuk internasional tanpa tanda (untuk wa.me): khusus bantuan bila diisi, selain itu nomor perusahaan. */
    public static function whatsapp(): ?string
    {
        $raw = (Setting::get('help')['whatsapp'] ?? null) ?: (Setting::get()['whatsapp'] ?? null);
        $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
        $digits = str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;

        return strlen($digits) >= 8 ? $digits : null;
    }
}
