<?php

use Illuminate\Support\Facades\Route;
use Workdo\AIBusinessAdvisor\Http\Controllers\AIAdvisorController;
use Workdo\AIBusinessAdvisor\Http\Controllers\SuperAdminSettingsController;

Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:AIBusinessAdvisor'])->prefix('ai-advisor')->group(function () {
    Route::get('/dashboard', [AIAdvisorController::class, 'index'])->name('ai-advisor.dashboard');

    Route::post('/recommendations/{id}/mark-done', [AIAdvisorController::class, 'markDone'])->name('ai-advisor.recommendations.done');
    Route::post('/recommendations/{id}/dismiss', [AIAdvisorController::class, 'dismiss'])->name('ai-advisor.recommendations.dismiss');
    Route::post('/insights/{id}/dismiss', [AIAdvisorController::class, 'dismissInsight'])->name('ai-advisor.insights.dismiss');
    Route::post('/alerts/{id}/resolve', [AIAdvisorController::class, 'resolveAlert'])->name('ai-advisor.alerts.resolve');
    Route::post('/generate', [AIAdvisorController::class, 'generateNow'])->name('ai-advisor.generate');
    Route::post('/settings/store', [SuperAdminSettingsController::class, 'store'])->name('ai-advisor.setting.store');
});
