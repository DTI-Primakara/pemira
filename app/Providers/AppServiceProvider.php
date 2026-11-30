<?php

namespace App\Providers;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Livewire would follow the default disk (S3) and upload straight from the browser, which needs bucket CORS
        // and breaks the Excel voter import (it reads the temporary file from a local path). Uploads still end on S3.
        config(['livewire.temporary_file_upload.disk' => 'local']);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::USER_MENU_BEFORE,
            fn (): string => Blade::render('<livewire:action-shortcuts />'),
        );

        if (app()->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
