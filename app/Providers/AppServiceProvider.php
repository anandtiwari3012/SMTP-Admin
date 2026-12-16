<?php

namespace App\Providers;

use App\Services\SettingsService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        View::composer('*', function ($view) {
            try {
                $settings = app(SettingsService::class);
                $view->with('appName', $settings->get('app_name', config('app.name')));
                $view->with('appCurrency', $settings->get('currency', 'USD'));
                $view->with('appTimezone', $settings->get('timezone', 'UTC'));
            } catch (\Throwable) {
                $view->with('appName', config('app.name'));
                $view->with('appCurrency', 'USD');
                $view->with('appTimezone', 'UTC');
            }
        });
    }
}
