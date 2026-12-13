<?php

use App\Domain\Mobile\Http\Controllers\ManifestController;
use App\Http\Controllers\DocumentPdfController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\ServiceReportPdfController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\PublicSiteOnly;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Route;

// Header Link (preload aset) hanya untuk situs publik: di panel admin daftarnya panjang dan bersama cookie sesi melewati buffer fastcgi 4k nginx (502).
Route::middleware([PublicSiteOnly::class, AddLinkHeadersForPreloadedAssets::class])->group(function () {
    // Bahasa Indonesia di root, English di /en. Slug sama untuk kedua bahasa.
    foreach (['id' => '', 'en' => 'en'] as $locale => $prefix) {
        Route::prefix($prefix)
            ->middleware(SetLocale::class.':'.$locale)
            ->name($prefix ? 'en.' : '')
            ->controller(SiteController::class)
            ->group(function () {
                Route::get('/', 'home')->name('home');
                Route::get('tentang', 'about')->name('about');
                Route::get('layanan', 'services')->name('services');
                Route::get('layanan/{slug}', 'service')->name('service');
                Route::get('produk', 'products')->name('products');
                Route::get('produk/{slug}', 'product')->name('product');
                Route::get('proyek', 'projects')->name('projects');
                Route::get('proyek/{slug}', 'project')->name('project');
                Route::get('galeri', 'gallery')->name('gallery');
                Route::get('artikel', 'posts')->name('posts');
                Route::get('artikel/{slug}', 'post')->name('post');
                Route::get('kontak', 'contact')->name('contact');
            });
    }

    Route::post('kontak', [InquiryController::class, 'store'])->middleware('throttle:5,1')->name('inquiry.store');
    Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

    // URL situs lama (Hostinger) supaya peringkat Google tidak hilang.
    Route::permanentRedirect('about', '/tentang');
    Route::permanentRedirect('services', '/layanan');
    Route::permanentRedirect('contact', '/kontak');
});

// PDF laporan servis; login panel admin dipakai sebagai gerbang, hak akses dicek di controller.
// Mengikuti letak panel: di subdomain admin tanpa awalan /admin.
$adminDomain = config('app.admin_domain');
$pdfRoute = Route::get(($adminDomain ? '' : 'admin/').'service-reports/{report}/pdf', ServiceReportPdfController::class)
    ->whereNumber('report')->middleware(['web', 'auth', 'admin'])->name('service-reports.pdf');
$adminDomain && $pdfRoute->domain($adminDomain);

$documentRoute = Route::get(($adminDomain ? '' : 'admin/').'documents/{type}/{id}/pdf', DocumentPdfController::class)
    ->whereNumber('id')->middleware(['web', 'auth', 'admin'])->name('documents.pdf');
$adminDomain && $documentRoute->domain($adminDomain);

// Manifest PWA: publik (peramban mengambilnya tanpa cookie), isinya tidak rahasia.
$manifestRoute = Route::get(($adminDomain ? '' : 'admin/').'manifest.webmanifest', ManifestController::class)->middleware('web')->name('admin.mobile.manifest');
$adminDomain && $manifestRoute->domain($adminDomain);
