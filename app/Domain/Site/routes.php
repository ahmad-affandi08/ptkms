<?php

use App\Domain\Site\Http\Controllers\CertificateController;
use App\Domain\Site\Http\Controllers\CustomerWebsiteController;
use App\Domain\Site\Http\Controllers\FaqController;
use App\Domain\Site\Http\Controllers\GalleryItemController;
use App\Domain\Site\Http\Controllers\InquiryController;
use App\Domain\Site\Http\Controllers\ItemWebsiteController;
use App\Domain\Site\Http\Controllers\PostController;
use App\Domain\Site\Http\Controllers\ProductCategoryController;
use App\Domain\Site\Http\Controllers\ProjectController;
use App\Domain\Site\Http\Controllers\ServiceController;
use App\Domain\Site\Http\Controllers\TestimonialController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:konten.kelola')->group(function () {
    $content = [
        'services' => ServiceController::class,
        'projects' => ProjectController::class, 'gallery-items' => GalleryItemController::class, 'posts' => PostController::class,
        'certificates' => CertificateController::class, 'faqs' => FaqController::class, 'testimonials' => TestimonialController::class,
    ];

    foreach ($content as $slug => $controller) {
        Route::resource($slug, $controller)->except('show');
        $slug !== 'posts' && Route::post("{$slug}/{id}/move", [$controller, 'move'])->name("{$slug}.move");
        $slug === 'posts' || Route::patch("{$slug}/{id}/toggle/{field}", [$controller, 'toggle'])->name("{$slug}.toggle");
    }

    Route::put('customers/{customer}/website', [CustomerWebsiteController::class, 'update'])->name('customers.website');
    Route::put('items/{item}/website', [ItemWebsiteController::class, 'update'])->name('items.website');

    Route::resource('inquiries', InquiryController::class)->only(['index', 'show', 'update', 'destroy']);
    Route::post('inquiries/{inquiry}/done', [InquiryController::class, 'done'])->name('inquiries.done');
    Route::post('inquiries/{inquiry}/service', [InquiryController::class, 'service'])->middleware('can:servis.kelola')->name('inquiries.service');
    Route::post('inquiries/{inquiry}/lead', [InquiryController::class, 'lead'])->middleware('can:penjualan.kelola')->name('inquiries.lead');
});

// Kategori dipakai barang dan katalog situs: pengelola konten maupun gudang boleh mengaturnya.
Route::middleware('can_any:konten.kelola,stok.kelola')->group(function () {
    Route::resource('product-categories', ProductCategoryController::class)->except('show');
    Route::post('product-categories/{id}/move', [ProductCategoryController::class, 'move'])->name('product-categories.move');
});
