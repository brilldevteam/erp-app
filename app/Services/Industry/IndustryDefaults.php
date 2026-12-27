<?php

namespace App\Services\Industry;

use App\Services\Audit\CompanySetupAudit;
use App\Models\User;

/**
 * Starter data for a company that has just chosen its industry. Only harmless catalogue data: item categories, and only
 * when the company has none yet (so choosing or changing the industry later never adds duplicates or touches real data).
 * No chart of accounts or tax is created here; those need the company's accountant.
 */
class IndustryDefaults
{
    public static function apply(User $company, string $industry): int
    {
        $categories = config("industries.profiles.{$industry}.categories", []);
        $model = '\\Workdo\\ProductService\\Models\\ProductServiceCategory';
        if ($categories === [] || ! class_exists($model)) {
            return 0;
        }
        if ($model::where('created_by', $company->id)->exists()) {
            return 0;
        }
        app(CompanySetupAudit::class)->run($company->id, function () use ($categories, $model, $company) {
            foreach ($categories as [$name, $color]) {
                $model::create(['name' => $name, 'color' => $color, 'creator_id' => $company->id, 'created_by' => $company->id]);
            }
        }, ['industry' => $industry]);

        return count($categories);
    }
}
