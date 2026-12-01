<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Subdomain admin (ADMIN_DOMAIN) hanya untuk panel; halaman situs publik tidak boleh terbuka di sana. */
class PublicSiteOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminDomain = config('app.admin_domain');
        abort_if($adminDomain && $request->getHost() === $adminDomain, 404);

        return $next($request);
    }
}
