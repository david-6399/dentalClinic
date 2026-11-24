<?php

namespace App\Providers;

use App\Services\ClinicData;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Blaze\Blaze;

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
        View::composer('*', static function ($view): void {
            $view->with('c', ClinicData::all());
        });

        Blaze::optimize()
            ->in(resource_path('views/components'));
    }
}
