<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan dasar untuk semua halaman: tidak boleh di-frame situs lain (clickjacking di panel gaji dan akuntansi), tipe isi tidak ditebak,
 * rujukan dibatasi, dan HSTS lewat HTTPS. CSP penuh sengaja belum dipasang (skrip Turnstile, peta, dan editor teks butuh daftar sumber sendiri).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $request->isSecure() && $response->headers->set('Strict-Transport-Security', 'max-age=31536000', false);

        return $response;
    }
}
