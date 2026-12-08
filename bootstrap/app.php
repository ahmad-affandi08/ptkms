<?php

use App\Admin\Http\Middleware\CanAny;
use App\Admin\Http\Middleware\EnsureAdminUser;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Support\PdfFailed;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            AuthenticateSession::class, // kata sandi diganti: sesi di perangkat lain langsung tidak berlaku
            SecurityHeaders::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
        $middleware->alias(['admin' => EnsureAdminUser::class, 'can_any' => CanAny::class]);
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Aturan bisnis yang menolak sebuah aksi di layar admin tampil sebagai notifikasi galat, bukan halaman galat.
        $exceptions->render(fn (DomainException $e, Request $request) => $request->routeIs('admin.*') && ! $request->expectsJson()
            ? back()->with('error', $e->getMessage()) : null);
        // Chrome gagal membuat PDF: halaman yang ramah (biasanya terbuka di tab baru) dan galatnya tetap tercatat di log.
        $exceptions->render(fn (PdfFailed $e, Request $request) => $request->expectsJson()
            ? response()->json(['message' => 'PDF belum bisa dibuat. Coba lagi sebentar lagi.'], 503) : response()->view('errors.pdf', [], 503));
        // Kunjungan Inertia (XHR) yang berujung galat jangan menampilkan HTML galat di dalam modal: kunjungan GET dimuat ulang penuh agar halaman galat
        // tampil utuh; aksi (POST/PUT/DELETE) kembali ke halaman asal dengan pesan. Sesi atau token kedaluwarsa (419) juga kembali dengan pesan.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            if ($request->expectsJson() || config('app.debug')) {
                return $response;
            }
            if ($status === 419) {
                return back()->with('error', 'Halaman kedaluwarsa karena sesi habis. Muat ulang lalu coba lagi.');
            }
            if ($request->header('X-Inertia') && in_array($status, [403, 404, 500, 503], true)) {
                return $request->isMethod('GET') ? Inertia::location($request->fullUrl()) : back()->with('error', match ($status) {
                    403 => 'Anda tidak berhak melakukan aksi ini.',
                    404 => 'Data tidak ditemukan atau sudah dihapus.',
                    default => 'Terjadi kesalahan di server. Coba lagi; bila berulang, hubungi admin sistem.',
                });
            }

            return $response;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
