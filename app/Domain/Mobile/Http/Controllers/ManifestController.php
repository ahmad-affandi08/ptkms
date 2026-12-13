<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Manifest PWA supaya aplikasi bisa dipasang di layar utama ponsel dan terbuka tanpa bilah peramban. */
class ManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => 'KMS Mobile',
            'short_name' => 'KMS',
            'description' => 'Absen, laporan servis, pengajuan, dan slip gaji PT Kanda Medical Solutions Indonesia.',
            'id' => route('admin.mobile.home', absolute: false),
            'start_url' => route('admin.mobile.home', absolute: false),
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'lang' => 'id',
            'background_color' => '#f7f5f3',
            'theme_color' => '#b83336',
            'icons' => [
                ['src' => asset('images/pwa-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('images/pwa-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('images/pwa-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }
}
