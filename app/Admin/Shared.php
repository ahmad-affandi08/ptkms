<?php

namespace App\Admin;

use App\Models\Setting;
use Illuminate\Http\Request;

/** Props Inertia yang dibagikan ke halaman admin (bukan ke situs publik). */
final class Shared
{
    /** @return array<string, mixed> */
    public static function props(Request $request): array
    {
        $user = $request->user();
        if (! $user || ! $request->routeIs('admin.*')) {
            return [];
        }

        return [
            'auth' => fn () => ['user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email], 'can' => $user->permissionNames()->values()->all()],
            'admin' => fn () => [
                'brand' => ['name' => 'KMS Admin', 'logo' => asset('images/logo-medical.png')],
                'company' => (string) (Setting::get()['company_name'] ?? 'PT Kanda Medical Solutions Indonesia'),
                'nav' => Registry::nav($user, $request),
                'unread' => $user->unreadNotifications()->count(),
                'urls' => [
                    'dashboard' => route('admin.dashboard'), 'notifications' => route('admin.notifications.index'), 'search' => route('admin.search'), 'notifications_read' => route('admin.notifications.read'),
                    'logout' => route('admin.logout'), 'profile' => route('admin.profile.edit'), 'mobile' => route('admin.mobile.home'), 'help' => route('admin.help.index'), 'help_context' => route('admin.help.context'),
                ],
            ],
        ];
    }
}
