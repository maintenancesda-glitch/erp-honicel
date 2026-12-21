<?php

namespace App\Providers;

use App\Models\StockMovement;
use App\Observers\StockMovementObserver;
use App\View\NormalizedCompiledPathBladeCompiler;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\DynamicComponent;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Mengganti binding bawaan Laravel agar nama file compiled view
        // dihitung dari path yang sudah dinormalisasi. Tanpa ini, hasil
        // `view:cache` (path realpath/backslash) tidak pernah cocok dengan
        // path hasil `FileViewFinder` saat runtime (separator campuran di
        // Windows), sehingga view dikompilasi ulang terus-menerus dan
        // berujung error 500 pada request Livewire.
        $this->app->singleton('blade.compiler', function ($app) {
            return tap(new NormalizedCompiledPathBladeCompiler(
                $app['files'],
                $app['config']['view.compiled'],
                $app['config']->get('view.relative_hash', false) ? $app->basePath() : '',
                $app['config']->get('view.cache', true),
                $app['config']->get('view.compiled_extension', 'php'),
                $app['config']->get('view.check_cache_timestamps', true),
            ), function ($blade) {
                $blade->component('dynamic-component', DynamicComponent::class);
            });
        });
    }

    public function boot(): void
    {
        StockMovement::observe(StockMovementObserver::class);

        // Super admin melewati seluruh policy (filament-shield).
        Gate::before(function ($user) {
            return $user->hasRole('super_admin') ? true : null;
        });
    }
}
