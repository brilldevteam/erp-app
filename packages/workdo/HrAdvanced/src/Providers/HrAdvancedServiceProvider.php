<?php

namespace Workdo\HrAdvanced\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Workdo\HrAdvanced\Console\ApprovalEscalationCommand;
use Workdo\HrAdvanced\Console\DocumentAlertsCommand;
use Workdo\HrAdvanced\Console\ExitClearanceCommand;
use Workdo\HrAdvanced\Console\LeaveSyncCommand;
use Workdo\HrAdvanced\Console\LoanSyncCommand;
use Workdo\HrAdvanced\Console\SalarySyncCommand;
use Workdo\HrAdvanced\Console\ScansEncryptCommand;
use Workdo\HrAdvanced\Console\WorkAlertsCommand;

class HrAdvancedServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // web.php: Releases 1-2. approvals.php / forms.php: Release 3 (each owned by its engine).
        foreach (['web.php', 'approvals.php', 'forms.php', 'loans.php', 'exit.php', 'reports.php', 'two-factor.php'] as $file) {
            $routesPath = __DIR__ . '/../Routes/' . $file;
            if (file_exists($routesPath)) {
                $this->loadRoutesFrom($routesPath);
            }
        }

        $viewsPath = __DIR__ . '/../Resources/views';
        if (is_dir($viewsPath)) {
            $this->loadViewsFrom($viewsPath, 'hr-advanced');
        }

        $migrationsPath = __DIR__ . '/../Database/Migrations';
        if (is_dir($migrationsPath)) {
            $this->loadMigrationsFrom($migrationsPath);
        }

        if (class_exists(\Workdo\HrAdvanced\Services\Approval\ApprovalEngine::class)) {
            \Workdo\HrAdvanced\Services\Approval\ApprovalEngine::registerSubject('form_request', \Workdo\HrAdvanced\Services\Forms\FormApprovalHandler::class);
            // Release 4: the final settlement of an exit is approved through the same engine.
            \Workdo\HrAdvanced\Services\Approval\ApprovalEngine::registerSubject('settlement', \Workdo\HrAdvanced\Services\Settlement\SettlementApprovalHandler::class);
        }

        // Two-step sign-in: on the whole web group so no /hr-advanced route can be missed (the middleware only acts on /hr-advanced/*).
        $this->app['router']->pushMiddlewareToGroup('web', \Workdo\HrAdvanced\Http\Middleware\EnforceHrTwoFactor::class);

        $this->registerTranslations();
        $this->registerCommands();
        $this->registerCommandSchedules();
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/hr-advanced.php', 'hr-advanced');
        $this->app->register(EventServiceProvider::class);
    }

    protected function registerCommands(): void
    {
        $this->commands([DocumentAlertsCommand::class, LeaveSyncCommand::class, ApprovalEscalationCommand::class, LoanSyncCommand::class, SalarySyncCommand::class, ExitClearanceCommand::class, WorkAlertsCommand::class, ScansEncryptCommand::class]);
    }

    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $this->app->make(Schedule::class)->command('hra:document-alerts')->dailyAt('06:00')->withoutOverlapping();
            $this->app->make(Schedule::class)->command('hra:leave-sync')->dailyAt('06:15')->withoutOverlapping();
            $this->app->make(Schedule::class)->command('hra:approval-escalations')->hourly()->withoutOverlapping();
            $this->app->make(Schedule::class)->command('hra:exit-clearance')->dailyAt('07:00')->withoutOverlapping();
            $this->app->make(Schedule::class)->command('hra:salary-sync')->dailyAt('06:20')->withoutOverlapping();
            $this->app->make(Schedule::class)->command('hra:loan-sync')->dailyAt('06:30')->withoutOverlapping();
            $this->app->make(Schedule::class)->command('hra:work-alerts')->dailyAt('06:45')->withoutOverlapping();
        });
    }

    public function registerTranslations(): void
    {
        $mainLangPath = resource_path('lang');
        if (is_dir($mainLangPath)) {
            $this->loadJsonTranslationsFrom($mainLangPath);
        }

        $packageLangPath = __DIR__ . '/../Resources/lang';
        if (is_dir($packageLangPath)) {
            $this->loadJsonTranslationsFrom($packageLangPath);
        }
    }
}
