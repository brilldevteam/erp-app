<?php

namespace Workdo\HrAdvanced\Database\Seeders;

use Illuminate\Database\Seeder;
use Workdo\HrAdvanced\Models\HrDocumentType;

class DocumentTypeSeeder extends Seeder
{
    /** Generic defaults. Companies can edit or add types afterwards. code => [en, ar, requires_number] */
    public const DEFAULTS = [
        'qid' => ['QID', 'بطاقة الهوية', true],
        'passport' => ['Passport', 'جواز السفر', true],
        'work_permit' => ['Work permit', 'تصريح العمل', true],
        'health_card' => ['Health card', 'البطاقة الصحية', true],
        'driving_licence' => ['Driving licence', 'رخصة القيادة', true],
        'health_certificate' => ['Health certificate', 'الشهادة الصحية', true],
        'covid_vaccination' => ['COVID vaccination', 'تطعيم كوفيد', false],
        'contract' => ['Contract', 'عقد العمل', false],
    ];

    public function run(): void
    {
        foreach (\App\Models\User::where('type', 'company')->pluck('id') as $companyId) {
            self::seedForCompany((int) $companyId);
        }
    }

    /** Idempotent: never overwrites a type the company already has (matched by code). */
    public static function seedForCompany(int $companyId): void
    {
        foreach (self::DEFAULTS as $code => [$en, $ar, $requiresNumber]) {
            if (HrDocumentType::forCompany($companyId)->where('code', $code)->exists()) {
                continue;
            }
            HrDocumentType::createForCompany($companyId, [
                'code' => $code,
                'name_en' => $en,
                'name_ar' => $ar,
                'requires_number' => $requiresNumber,
                'is_core' => true,
                'alert_days' => [90, 60, 30],
            ]);
        }
    }
}
