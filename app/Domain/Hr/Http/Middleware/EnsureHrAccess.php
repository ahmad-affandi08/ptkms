<?php

namespace App\Domain\Hr\Http\Middleware;

use App\Domain\Hr\Support\Staff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Layanan mandiri SDM: lolos bila pengguna punya data karyawan aktif, atau salah satu izin yang disebut (`...::class.':izin1,izin2'`). */
class EnsureHrAccess
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        abort_unless($user && (Staff::of($user) || ($permissions && $user->canAny($permissions))), 403);

        return $next($request);
    }
}
