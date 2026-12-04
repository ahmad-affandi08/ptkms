<?php

use App\Domain\Site\Http\Controllers\CertificateController;
use App\Domain\Site\Http\Controllers\FaqController;
use App\Domain\Site\Http\Controllers\GalleryItemController;
use App\Domain\Site\Http\Controllers\InquiryController;
use App\Domain\Site\Http\Controllers\PostController;
use App\Domain\Site\Http\Controllers\ProductCategoryController;
use App\Domain\Site\Http\Controllers\ProductController;
use App\Domain\Site\Http\Controllers\ProjectController;
use App\Domain\Site\Http\Controllers\ServiceController;
use App\Domain\Site\Http\Controllers\TestimonialController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:konten.kelola')->group(function () {
    $content = [
        'services' => ServiceController::class, 'products' => ProductController::class, 'product-categories' => ProductCategoryController::class,
        'projects' => ProjectController::class, 'gallery-items' => GalleryItemController::class, 'posts' => PostController::class,
        'certificates' => CertificateController::class, 'faqs' => FaqController::class, 'testimonials' => TestimonialController::class,
    ];

    foreach ($content as $slug => $controller) {
        Route::resource($slug, $controller)->except('show');
        $slug !== 'posts' && Route::post("{$slug}/{id}/move", [$controller, 'move'])->name("{$slug}.move");
        in_array($slug, ['posts', 'product-categories'], true) || Route::patch("{$slug}/{id}/toggle/{field}", [$controller, 'toggle'])->name("{$slug}.toggle");
    }

    Route::resource('inquiries', InquiryController::class)->only(['index', 'show', 'update', 'destroy']);
    Route::post('inquiries/{inquiry}/done', [InquiryController::class, 'done'])->name('inquiries.done');
    Route::post('inquiries/{inquiry}/lead', [InquiryController::class, 'lead'])->middleware('can:penjualan.kelola')->name('inquiries.lead');
});
