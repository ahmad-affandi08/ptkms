<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Models\Announcement;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class PengumumanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/m/pengumuman', [
            'home' => route('admin.mobile.home'),
            'items' => Announcement::active()->limit(50)->get()->map(fn (Announcement $a) => self::card($a))->all(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function card(Announcement $a): array
    {
        return ['id' => $a->id, 'title' => $a->title, 'body' => $a->body, 'pinned' => $a->pinned, 'at' => $a->created_at->toDateString()];
    }
}
