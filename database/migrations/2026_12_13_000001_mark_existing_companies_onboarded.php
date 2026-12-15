<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Data only, no schema change: every company that exists today is marked as onboarded, so only companies created
 * after this release see the first-sign-in setup. Safe to run twice (skips companies that already have the setting).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $rows = DB::table('users')
            ->where('type', 'company')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('settings')
                    ->whereColumn('settings.created_by', 'users.id')
                    ->where('settings.key', 'onboarding_completed');
            })
            ->pluck('id')
            ->map(fn ($id) => ['key' => 'onboarding_completed', 'value' => '1', 'is_public' => 0, 'created_by' => $id, 'created_at' => $now, 'updated_at' => $now])
            ->all();

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('settings')->insert($chunk);
        }

        // Company settings are cached for good; drop every company's copy so the new value is seen at once.
        DB::table('users')->where('type', 'company')->pluck('id')->each(function ($id) {
            Cache::forget('company_settings_' . $id);
            Cache::forget('company_settings_' . $id . '_public');
        });
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'onboarding_completed')->delete();
    }
};
