<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        // One batch id per request or job.
        $this->app->scoped(\App\Services\Audit\AuditTrail::class);

        // Same wiring as Laravel's own session middleware (see SessionServiceProvider), for our subclass.
        $this->app->singleton(\App\Http\Middleware\StartSession::class, function ($app) {
            return new \App\Http\Middleware\StartSession(
                $app->make(\Illuminate\Session\SessionManager::class),
                fn () => $app->make(\Illuminate\Contracts\Cache\Factory::class)
            );
        });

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
        // Excel exports store user text that starts with "=" as text, never as a formula (formula injection).
        \PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder(new \App\Support\SafeSpreadsheetValueBinder());

        // API login attempts: 5 per minute for each email from one IP (matching the web login), and 30 per minute
        // per IP overall so one client cannot try many different accounts.
        RateLimiter::for('api-login', fn (Request $request) => [
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')) . '|' . $request->ip()),
            Limit::perMinute(30)->by('ip:' . $request->ip()),
        ]);
    }
}
