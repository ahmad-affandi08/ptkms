<?php

namespace App\Providers;

use App\Models\Certificate;
use App\Models\Faq;
use App\Models\GalleryItem;
use App\Models\Inquiry;
use App\Models\Partner;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Project;
use App\Models\Service;
use App\Models\Testimonial;
use App\Policies\ContentPolicy;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        foreach ([Certificate::class, Faq::class, GalleryItem::class, Inquiry::class, Partner::class, Post::class, Product::class,
            ProductCategory::class, Project::class, Service::class, Testimonial::class] as $model) {
            Gate::policy($model, ContentPolicy::class);
        }

        Event::listen(Login::class, fn (Login $e) => activity('auth')->causedBy($e->user instanceof Model ? $e->user : null)->event('login')
            ->withProperties(['ip' => request()->ip()])->log('Masuk'));
        Event::listen(Failed::class, fn (Failed $e) => activity('auth')->event('login_failed')
            ->withProperties(['email' => $e->credentials['email'] ?? null, 'ip' => request()->ip()])->log('Gagal masuk'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Unggahan dashboard tampil di situs publik; tanpa ini Filament menyimpannya di disk privat (FILESYSTEM_DISK=local).
        SpatieMediaLibraryFileUpload::configureUsing(fn (SpatieMediaLibraryFileUpload $upload) => $upload->disk('public'));

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
