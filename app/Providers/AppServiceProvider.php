<?php

namespace App\Providers;

use App\Models\StockMovement;
use App\Observers\StockMovementObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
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
