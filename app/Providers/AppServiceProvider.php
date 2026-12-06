<?php

namespace App\Providers;

use App\Services\CachedTranslationLoader;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Cache merged JSON translations instead of reading ~300 package lang files per request
        $this->app->extend('translation.loader', function ($loader, $app) {
            return new CachedTranslationLoader($app['files'], [
                dirname((new \ReflectionClass(FileLoader::class))->getFileName()) . '/lang',
                $app['path.lang'],
            ]);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
