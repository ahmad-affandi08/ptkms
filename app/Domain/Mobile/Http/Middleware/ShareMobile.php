<?php

namespace App\Domain\Mobile\Http\Middleware;

use App\Domain\Mobile\Support\Shell;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Membagikan `mobile` (tab navigasi, notifikasi, tautan) ke semua layar aplikasi mobile. */
class ShareMobile
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $user instanceof User && Inertia::share('mobile', fn () => Shell::props($user));

        return $next($request);
    }
}
