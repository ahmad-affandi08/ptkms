<?php

namespace App\Admin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `can_any:izin1,izin2` — lolos bila pengguna memegang salah satu izin. */
class CanAny
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        abort_unless($request->user()?->canAny($permissions), 403);

        return $next($request);
    }
}
