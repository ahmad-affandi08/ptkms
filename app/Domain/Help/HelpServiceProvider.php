<?php

namespace App\Domain\Help;

use App\Admin\DomainProvider;
use App\Domain\Help\Models\HelpArticle;
use App\Domain\Help\Support\HelpLibrary;
use App\Models\User;

/** Pusat Bantuan: artikel panduan untuk back office dan aplikasi HP. */
class HelpServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'help';
    }

    /** @return list<array<string, mixed>> */
    public function nav(): array
    {
        return [['group' => 'Sistem', 'label' => 'Pusat Bantuan', 'route' => 'admin.help.index', 'icon' => 'help', 'can' => [], 'sort' => 90]];
    }

    public function search(User $user, string $term): array
    {
        $needle = mb_strtolower(trim($term));

        return $needle === '' ? [] : array_values(HelpLibrary::for($user, 'desktop')
            ->filter(fn (HelpArticle $a) => str_contains(mb_strtolower($a->title.' '.$a->summary), $needle))->take(5)
            ->map(fn (HelpArticle $a) => ['group' => 'Panduan', 'icon' => 'help', 'label' => $a->title, 'description' => $a->summary, 'url' => route('admin.help.show', $a->slug)])->all());
    }
}
