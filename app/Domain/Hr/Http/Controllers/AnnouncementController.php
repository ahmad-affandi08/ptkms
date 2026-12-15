<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\AnnouncementRequest;
use App\Domain\Hr\Models\Announcement;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnnouncementController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/hr/announcements/index', [
            'table' => Table::make(Announcement::query(), $request)
                ->search(['title', 'body'])->sortable(['id', 'title'])->defaultSort('id', 'desc')
                ->map(fn (Announcement $a) => [
                    'id' => $a->id, 'title' => $a->title, 'body' => $a->body, 'pinned' => $a->pinned, 'expires_on' => $a->expires_on?->toDateString(),
                    'created_at' => $a->created_at->toDateString(), 'expired' => $a->expires_on?->isPast() && ! $a->expires_on->isToday(),
                    'update_url' => route('admin.hr.announcements.update', $a), 'destroy_url' => route('admin.hr.announcements.destroy', $a),
                ]),
            'urls' => ['store' => route('admin.hr.announcements.store')],
        ]);
    }

    public function store(AnnouncementRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $announcement = Announcement::create([
            'title' => $data['title'], 'body' => $data['body'], 'pinned' => $data['pinned'] ?? false, 'expires_on' => $data['expires_on'] ?? null, 'created_by' => $request->user()?->id,
        ]);
        ($data['notify'] ?? false) && $announcement->announce();

        return back()->with('success', ($data['notify'] ?? false) ? 'Pengumuman terbit dan semua pengguna diberi tahu.' : 'Pengumuman terbit.');
    }

    public function update(AnnouncementRequest $request, Announcement $announcement): RedirectResponse
    {
        $data = $request->validated();
        $announcement->update(['title' => $data['title'], 'body' => $data['body'], 'pinned' => $data['pinned'] ?? false, 'expires_on' => $data['expires_on'] ?? null]);

        return back()->with('success', 'Pengumuman disimpan.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();

        return back()->with('success', 'Pengumuman dihapus.');
    }
}
