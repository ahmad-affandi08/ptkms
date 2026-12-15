<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Support\Staff;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/** Layar Saya (profil dan pintasan) dan Notifikasi. */
class SayaController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $user instanceof User || abort(403);
        $staff = Staff::of($user)?->loadMissing('department');

        return Inertia::render('admin/m/saya', [
            'user' => ['name' => $user->name, 'email' => $user->email, 'roles' => $user->getRoleNames()->values()->all()],
            'employee' => $staff ? ['no' => $staff->employee_no, 'job_title' => $staff->job_title, 'department' => $staff->department?->name] : null,
            'slip_url' => $staff ? route('admin.mobile.slip') : null,
            'penilaian_url' => $staff ? route('admin.mobile.penilaian.index') : null,
            'jadwal_url' => $staff ? route('admin.mobile.jadwal') : null,
            'notifications_url' => route('admin.mobile.notifikasi'),
            'help_url' => route('admin.mobile.panduan.index'),
        ]);
    }

    public function notifications(Request $request): Response
    {
        $user = $request->user();
        $user instanceof User || abort(403);

        return Inertia::render('admin/m/notifikasi', [
            'items' => $user->notifications()->latest()->limit(40)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id, 'title' => (string) ($n->data['title'] ?? ''), 'body' => (string) ($n->data['body'] ?? ''), 'url' => $n->data['actions'][0]['url'] ?? null,
                'at' => $n->created_at?->toIso8601String(), 'unread' => $n->read_at === null,
            ])->all(),
            'read_url' => route('admin.mobile.notifikasi.read'),
        ]);
    }

    public function read(Request $request): RedirectResponse
    {
        $request->user()?->unreadNotifications->markAsRead();

        return back();
    }
}
