<?php

namespace Workdo\HrAdvanced\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;

/**
 * The 11 bilingual HR form templates, revision 1 published. Idempotent: a template that exists is never touched (HR may have
 * edited it); a template without a current version gets revision 1.
 *
 * The format box (format number, revision, dates) is company data. Until HR confirms the real values every template carries the
 * placeholders HR-F-01 .. HR-F-11, revision 1, no dates, format_is_placeholder = true.
 *
 * Schema shape (Services/Forms/FormSchema reads it):
 *   {sections: [{key, title_en, title_ar, type: lookup|input|checklist|approval|result, signed_by: 'employee'|<form_section key>,
 *                fields: [{key, label_en, label_ar, type, source?, required?, options?, options_source?, leave_kinds?}],
 *                items?: [{key, label_en, label_ar}], item_statuses?: [{value,label_en,label_ar}], item_value?: bool}]}
 * Field types: text textarea date number money select yes_no_na returned_status checkbox, plus employee (an employees.id picked from
 * the company) and leave (a leave application id picked from the employee's leaves). A field with `source` is filled from the employee
 * master (FormLookupService) and is never typed in or stored in data.
 */
class FormTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (\App\Models\User::where('type', 'company')->pluck('id') as $companyId) {
            self::seedForCompany((int) $companyId);
        }
    }

    public static function seedForCompany(int $companyId): void
    {
        $order = 0;
        foreach (self::definitions() as $def) {
            $order++;
            $template = HrFormTemplate::forCompany($companyId)->where('code', $def['code'])->first();
            if (!$template) {
                $template = HrFormTemplate::createForCompany($companyId, [
                    'code' => $def['code'], 'name_en' => $def['name_en'], 'name_ar' => $def['name_ar'],
                    'number_prefix' => $def['prefix'], 'chain_code' => $def['chain'], 'is_active' => true,
                ]);
            }
            if ($template->current_version_id && HrFormTemplateVersion::forCompany($companyId)->where('id', $template->current_version_id)->exists()) {
                continue;
            }
            DB::transaction(function () use ($companyId, $template, $def, $order) {
                $version = HrFormTemplateVersion::createForCompany($companyId, [
                    'template_id' => $template->id, 'revision' => 1,
                    'format_no' => sprintf('HR-F-%02d', $order), 'issue_date' => null, 'revision_date' => null, 'format_is_placeholder' => true,
                    'schema' => ['sections' => $def['sections']],
                    'conditions_en' => $def['conditions_en'] ?? null, 'conditions_ar' => $def['conditions_ar'] ?? null,
                    'distribution' => $def['distribution'],
                    'status' => 'published', 'published_at' => now(), 'published_by' => null,
                ]);
                $template->forceFill(['current_version_id' => $version->id])->save();
            });
        }
    }

    // ------------------------------------------------------------------ builders

    private static function f(string $key, string $en, string $ar, string $type = 'text', array $extra = []): array
    {
        return ['key' => $key, 'label_en' => $en, 'label_ar' => $ar, 'type' => $type] + $extra;
    }

    private static function lk(string $key, string $en, string $ar, ?string $source = null): array
    {
        return ['key' => $key, 'label_en' => $en, 'label_ar' => $ar, 'type' => 'text', 'source' => $source ?? $key];
    }

    private static function opt(string $value, string $en, string $ar): array
    {
        return ['value' => $value, 'label_en' => $en, 'label_ar' => $ar];
    }

    private static function item(string $key, string $en, string $ar): array
    {
        return ['key' => $key, 'label_en' => $en, 'label_ar' => $ar];
    }

    private static function comments(): array
    {
        return self::f('comments', 'Comments', 'التعليقات', 'textarea');
    }

    /** Lookup section: the employee block at the top of every form. */
    private static function employeeSection(array $lookups): array
    {
        return ['key' => 'employee', 'title_en' => 'Employee', 'title_ar' => 'الموظف', 'type' => 'lookup', 'signed_by' => 'employee', 'fields' => $lookups];
    }

    private static function requestSection(array $fields, string $en = 'Request', string $ar = 'الطلب'): array
    {
        return ['key' => 'request', 'title_en' => $en, 'title_ar' => $ar, 'type' => 'input', 'signed_by' => 'employee', 'fields' => $fields];
    }

    /** Section filled and signed by one approval step (key = the chain step's form_section). */
    private static function approverSection(string $key, array $fields = [], ?array $items = null, array $statuses = [], bool $itemValue = false): array
    {
        $titles = [
            'superior' => ['Direct superior', 'المسؤول المباشر'],
            'dept_head' => ['Department head', 'رئيس القسم'],
            'hr_officer' => ['Human resources officer', 'موظف الموارد البشرية'],
            'accounts' => ['Payroll / accounts', 'الرواتب / الحسابات'],
            'hr_supervisor' => ['Human resources supervisor', 'مشرف الموارد البشرية'],
            'hr_manager' => ['Human resources manager', 'مدير الموارد البشرية'],
            'gm' => ['General manager', 'المدير العام'],
            'it_vehicle' => ['IT and vehicle', 'تقنية المعلومات والمركبات'],
        ];
        $section = ['key' => $key, 'title_en' => $titles[$key][0], 'title_ar' => $titles[$key][1], 'type' => $items === null ? 'approval' : 'checklist', 'signed_by' => $key, 'fields' => $fields];
        if ($items !== null) {
            $section['items'] = $items;
            $section['item_statuses'] = $statuses ?: self::yna();
            if ($itemValue) {
                $section['item_value'] = true;
            }
        }

        return $section;
    }

    private static function yna(): array
    {
        return [self::opt('yes', 'Yes', 'نعم'), self::opt('no', 'No', 'كلا'), self::opt('na', 'N/A', 'غير متوفر')];
    }

    private static function clearance(): array
    {
        return [
            self::opt('returned_yes', 'Returned', 'مرتجع'), self::opt('returned_no', 'Not returned', 'غير مرتجع'),
            self::opt('damaged', 'Damaged', 'متضرر'), self::opt('missing', 'Missing', 'ضائع'), self::opt('na', 'N/A', 'غير متوفر'),
        ];
    }

    private static function distribution(array $to, array $cc): array
    {
        $names = [
            'accounts' => ['Accounts', 'المحاسبة'], 'payroll' => ['Payroll accountant', 'محاسب الرواتب'], 'dept_head' => ['Department head', 'رئيس القسم'],
            'hr' => ['HR employees', 'موظفو الموارد البشرية'], 'file' => ['Personal file', 'الملف الشخصي'], 'admin' => ['Administration manager', 'المدير الإداري'],
        ];
        $map = fn (array $keys) => array_map(fn ($k) => ['en' => $names[$k][0], 'ar' => $names[$k][1]], $keys);

        return ['to' => $map($to), 'cc' => $map($cc)];
    }

    private static function leaveKinds(array $kinds): array
    {
        $labels = [
            'annual' => ['Annual leave', 'إجازة سنوية'], 'business' => ['Business', 'عمل'], 'emergency' => ['Emergency leave', 'إجازة طارئة'],
            'unpaid' => ['Unpaid leave', 'إجازة بدون أجر'], 'local' => ['Local leave', 'إجازة محلية'], 'sick' => ['Sick leave', 'إجازة مرضية'],
            'undertime' => ['Undertime', 'في إطار الدوام'], 'maternity' => ['Maternity leave', 'إجازة الوضع'], 'hajj' => ['Pilgrimage (Hajj)', 'إجازة الحج'],
            'omrah' => ['Umrah leave', 'إجازة العمرة'],
        ];

        return array_map(fn ($k) => self::opt($k, $labels[$k][0], $labels[$k][1]), $kinds);
    }

    /** Request-section fields shared by the leave forms; keys are exactly the names LeaveRequestService reads. */
    private static function leaveTravelFields(): array
    {
        return [
            self::f('last_working_day', 'Last working day', 'آخر يوم عمل', 'date'),
            self::f('handover_to_employee_id', 'Assignments handover to', 'تسليم المهام الى', 'employee'),
            self::f('destination_country', 'Destination', 'الوجهة'),
            self::f('destination_airport_id', 'Airport name or code', 'إسم المطار او الرمز', 'select', ['options_source' => 'airport']),
            self::f('ticket_option', 'Flight tickets', 'تذاكر الطيران', 'select', ['options' => [
                self::opt('company', 'By the company', 'عن طريق الشركة'), self::opt('allowance', 'Ticket allowance', 'بدل تذكرة'), self::opt('not_required', 'Not required', 'غير مطلوب'),
            ]]),
            self::f('ticket_allowance_amount', 'Ticket allowance amount', 'مبلغ بدل التذكرة', 'money'),
            self::f('address_abroad', 'Address in the destination country during leave', 'العنوان في بلد الوجهة خلال الإجازة', 'textarea'),
            self::f('phone_abroad', 'Contact no. in the destination country', 'رقم الهاتف في بلد الوجهة'),
            self::f('address_local', 'Local address', 'العنوان المحلي', 'textarea'),
            self::f('phone_local', 'Local contact no.', 'رقم الهاتف المحلي'),
            self::f('conditions_accepted', 'I have read the leave conditions on the back page', 'قرأت شروط طلب الإجازة في الجهة الخلفية', 'checkbox'),
            self::f('undertaking_accepted', 'I accept the leave return undertaking on the back page', 'أقبل تعهد العودة من الإجازة في الجهة الخلفية', 'checkbox', ['required' => true]),
        ];
    }

    private static function leaveHistoryLookups(): array
    {
        return [
            self::lk('company_id', 'Company ID no.', 'رقم قيد المنشأة'), self::lk('qid_number', 'ID no.', 'رقم البطاقة الشخصية'), self::lk('qid_expiry', 'ID expiry date', 'تاريخ إنتهاء البطاقة'),
            self::lk('last_annual_from', 'Last annual leave from', 'آخر إجازة سنوية من'), self::lk('last_annual_to', 'Last annual leave to', 'آخر إجازة سنوية إلى'),
            self::lk('last_annual_days', 'Last annual leave days', 'عدد أيام آخر إجازة سنوية'), self::lk('last_annual_delay', 'Last annual leave delay days', 'عدد أيام التأخير'),
            self::lk('last_emergency_from', 'Last emergency leave from', 'آخر إجازة طارئة من'), self::lk('last_emergency_to', 'Last emergency leave to', 'آخر إجازة طارئة إلى'),
            self::lk('last_emergency_days', 'Last emergency leave days', 'عدد أيام آخر إجازة طارئة'), self::lk('last_emergency_delay', 'Last emergency leave delay days', 'عدد أيام تأخير الإجازة الطارئة'),
            self::lk('last_return_date', 'Date of last rejoining or joining', 'تاريخ آخر عودة من إجازة أو تاريخ التعيين'),
        ];
    }

    // ------------------------------------------------------------------ the 11 templates

    public static function definitions(): array
    {
        return [
            self::joining(), self::annualLeave(), self::emergencyLeave(), self::handover(), self::rejoin('rejoin_annual'), self::rejoin('rejoin_short'),
            self::shortLeave(), self::specialLeave(), self::loan(), self::contractCancellation(), self::exitClearance(),
        ];
    }

    private static function joining(): array
    {
        $enclosures = [
            self::item('employee_details', 'Employee details form', 'نموذج بيانات الموظف'), self::item('orientation', 'Orientation form', 'نموذج توجيهات الموظف'),
            self::item('passport_safekeeping', 'Safe-keeping of passport letter', 'خطاب حفظ جواز السفر'), self::item('offer_copy', 'Copy of offer of appointment', 'نسخة من عرض التوظيف'),
            self::item('employer_change', 'Approval of employer change', 'موافقة تغيير جهة العمل'), self::item('id_copy', 'Copy of visa or ID card', 'نسخة عن التأشيرة أو البطاقة'),
            self::item('passport_copy', 'Passport copy', 'نسخة عن جواز السفر'), self::item('iban', 'International bank account number (IBAN)', 'رقم الحساب المصرفي الدولي'),
            self::item('email', 'E-mail', 'البريد الإلكتروني'),
        ];
        $confirmed = fn () => self::f('confirmed', 'I declare that the employee joined the department', 'أقر بمباشرة عمل الموظف في القسم', 'checkbox', ['required' => true]);

        return [
            'code' => 'joining', 'name_en' => 'Employee joining form', 'name_ar' => 'نموذج مباشرة عمل الموظف', 'prefix' => 'EJ', 'chain' => 'joining',
            'distribution' => self::distribution(['accounts'], ['dept_head', 'hr', 'file']),
            'sections' => [
                self::employeeSection([
                    self::lk('name', 'Name', 'الإسم'), self::lk('job_title', 'Designation', 'المهنة'), self::lk('department', 'Department', 'القسم'),
                    self::lk('nationality', 'Nationality', 'الجنسية'), self::lk('qid_number', 'Visa or ID card no.', 'رقم التأشيرة أو البطاقة'),
                    self::lk('passport_number', 'Passport no.', 'رقم جواز السفر'), self::lk('company_id', 'Company ID', 'قيد المنشأة'),
                ]),
                self::requestSection([self::f('declaration', 'I declare that the above information is true and correct', 'أقر بأن المعلومات المذكورة أعلاه حقيقية وصحيحة', 'checkbox', ['required' => true])], 'Declaration', 'الإقرار'),
                self::approverSection('hr_officer', [self::f('joining_date', 'Date of joining', 'تاريخ مباشرة العمل', 'date', ['required' => true])], $enclosures),
                self::approverSection('superior', [$confirmed(), self::comments()]),
                self::approverSection('dept_head', [$confirmed(), self::comments()]),
                self::approverSection('accounts', [self::f('employee_no', 'Employee no.', 'رقم الموظف'), self::comments()]),
                self::approverSection('hr_supervisor', [self::comments()]),
                self::approverSection('hr_manager', [self::comments()]),
                self::approverSection('gm', [self::comments()]),
            ],
        ];
    }

    private static function annualLeaveSections(array $kinds, bool $handoverRequired): array
    {
        $travel = self::leaveTravelFields();
        if ($handoverRequired) {
            $travel[1]['required'] = true;
        }

        return [
            self::employeeSection([
                self::lk('employee_no', 'Employee no.', 'الرقم الوظيفي'), self::lk('name', 'Employee name', 'إسم الموظف'), self::lk('nationality', 'Nationality', 'الجنسية'),
                self::lk('job_title', 'Designation', 'المهنة'), self::lk('department', 'Department', 'القسم'), self::lk('joining_date', 'Date of joining', 'تاريخ التعيين'),
            ]),
            self::requestSection(array_merge([
                self::f('kind', 'Type of leave', 'نوع الإجازة', 'select', ['required' => true, 'options' => self::leaveKinds($kinds)]),
                self::f('start_date', 'Leave from', 'تاريخ الإجازة من', 'date', ['required' => true]),
                self::f('end_date', 'To', 'إلى', 'date', ['required' => true]),
                self::f('reason', 'Reason', 'السبب', 'textarea'),
            ], $travel)),
            self::approverSection('superior', [self::comments()]),
            self::approverSection('dept_head', [self::comments()]),
            self::approverSection('hr_officer', array_merge(self::leaveHistoryLookups(), [
                self::f('eligible_paid_days', 'Eligible for paid leave days for this leave', 'يستحق أيام إجازة مدفوعة الأجر عن هذه الإجازة', 'number'), self::comments(),
            ])),
            self::approverSection('hr_manager', [self::comments()]),
            self::approverSection('gm', [self::comments()]),
        ];
    }

    private static function annualLeave(): array
    {
        return [
            'code' => 'annual_leave', 'name_en' => 'Annual leave application', 'name_ar' => 'نموذج طلب الإجازة السنوية', 'prefix' => 'LV', 'chain' => 'leave',
            'distribution' => self::distribution(['accounts'], ['dept_head', 'hr', 'file']),
            'sections' => self::annualLeaveSections(['annual', 'business'], true),
            'conditions_en' => "Leave conditions\n"
                . "A. To submit to the Human Resources Department the following:\n"
                . "1. Approval of the head of section for the leave request, on the date of travel and return.\n"
                . "2. The local address and local telephone number as reference.\n"
                . "3. The home country address and telephone number as reference.\n"
                . "B. To submit to the immediate superior proof of the handover of work and duties to the replacement employee, signed by both employees before travelling, on the work handover note.\n"
                . "C. To submit to the Human Resources Department a copy of the ticket showing the outward and inward dates when taking a cash allowance for the airline ticket.\n"
                . "Flight tickets\n"
                . "D. If an airline ticket allowance is requested, the company requests a price quotation from its airline agent and the cash allowance is paid based on the quotation submitted.\n"
                . "Leave return undertaking\n"
                . "I, the undersigned, undertake to return from my leave and resume duty at the company on the agreed date. "
                . "I will be responsible for booking any required quarantine at my own cost, and the company cannot be asked for any financial dues in this respect. "
                . "If the company reserves the quarantine at my request, the full amount due will be deducted from my salary on my return from leave.",
            'conditions_ar' => "شروط طلب الإجازة\n"
                . "أ. يقدم لإدارة الموارد البشرية التالي:\n"
                . "1. موافقة رئيس القسم على طلب الإجازة بتاريخ السفر والعودة.\n"
                . "2. توضيح عنوان محلي مع رقم هاتف كمرجع.\n"
                . "3. توضيح العنوان في بلد الأم مع رقم هاتف كمرجع.\n"
                . "ب. تسليم المدير المباشر ما يثبت تسليم الأعمال والعهدة للموظف البديل موقعا من الطرفين قبل السفر على نموذج تسليم الأعمال.\n"
                . "ج. تسليم قسم الموارد البشرية صورة من تذكرة السفر موضحا تاريخ السفر والعودة في حالة أخذ بدل نقدي عن تذكرة الطيران.\n"
                . "تذاكر الطيران\n"
                . "د. في حال طلب بدل عن تذكرة الطيران تقوم الشركة بطلب عرض سعر من وكيل الطيران الذي تتعامل معه ويصرف البدل النقدي بناء على عرض السعر المقدم لها.\n"
                . "تعهد العودة من الإجازة\n"
                . "أنا الموقع أدناه أتعهد بأنني سوف أعود من إجازتي إلى مقر عملي في الشركة في التاريخ المتفق عليه. "
                . "وأكون مسؤولا عن حجز الحجر الصحي إن وجد على نفقتي الخاصة، ولا يحق لي مطالبة الشركة بأي مستحقات مالية في هذا الشأن. "
                . "وفي حال حجز الشركة لهذا الحجر بناء على طلبي، يتم خصم المبلغ المستحق بالكامل من راتبي فور عودتي من الإجازة.",
        ];
    }

    private static function emergencyLeave(): array
    {
        return [
            'code' => 'emergency_leave', 'name_en' => 'Emergency or unpaid leave application', 'name_ar' => 'نموذج طلب إجازة طارئة أو بدون أجر', 'prefix' => 'LV', 'chain' => 'leave',
            'distribution' => self::distribution(['accounts'], ['dept_head', 'hr', 'file']),
            'sections' => self::annualLeaveSections(['emergency', 'unpaid'], false),
            'conditions_en' => "Conditions for requesting emergency leave or unpaid leave\n"
                . "A. Emergency leave or unpaid leave must not exceed the maximum number of days set in the company leave policy. An employee who exceeds it is subject to investigation, and the days above the maximum are deducted from the annual leave balance.\n"
                . "B. Emergency leave or unpaid leave can be requested within the yearly limit set in the company leave policy.\n"
                . "C. To submit to the immediate superior proof of the handover of work and duties.\n"
                . "D. In addition to the above, the employee must fulfil the following:\n"
                . "1. Any dues payable to the employee are delayed until he or she returns to duty.\n"
                . "2. To submit to the Human Resources Department a copy of the ticket showing the outward and inward dates.\n"
                . "Leave return undertaking\n"
                . "I, the undersigned, undertake to return from my leave (emergency or unpaid) and resume duty at the company on the agreed date. "
                . "If my leave is approved, I will be responsible for booking any required quarantine at my own cost. If the company reserves the quarantine at my request, the full amount due will be deducted from my salary on my return from leave.",
            'conditions_ar' => "شروط طلب الإجازة الطارئة أو الإجازة بدون أجر\n"
                . "أ. يجب ألا تتجاوز الإجازة الطارئة أو الإجازة بدون أجر الحد الأقصى لعدد الأيام المحدد في سياسة الإجازات في الشركة، وفي حالة تجاوز الموظف لهذا العدد يخضع للتحقيق ويتم خصم الأيام الزائدة من رصيد الإجازة السنوية.\n"
                . "ب. يمكن طلب الإجازة الطارئة أو الإجازة بدون أجر ضمن الحد السنوي المحدد في سياسة الإجازات في الشركة.\n"
                . "ج. تسليم المدير المباشر ما يثبت تسليم الأعمال والعهدة.\n"
                . "د. بالإضافة إلى ما سبق يجب على الموظف الالتزام بالتالي:\n"
                . "1. تأجيل أية مستحقات مادية إلى حين العودة للعمل.\n"
                . "2. تسليم قسم الموارد البشرية صورة من تذكرة السفر موضحا تاريخ السفر والعودة.\n"
                . "تعهد العودة من الإجازة\n"
                . "أنا الموقع أدناه أتعهد بأنني سوف أعود من إجازتي (سواء طارئة أو غير مدفوعة) إلى مقر عملي في الشركة في التاريخ المتفق عليه. "
                . "وحال اعتماد إجازتي أكون مسؤولا عن حجز الحجر الصحي إن وجد على نفقتي الخاصة. وفي حال حجز الشركة لهذا الحجر بناء على طلبي، يتم خصم المبلغ المستحق بالكامل من راتبي فور عودتي من الإجازة.",
        ];
    }

    private static function handover(): array
    {
        $dept = [
            self::item('catalogs', 'Catalogs / manuals / files', 'مجلدات / كتيبات / ملفات'), self::item('equipment', 'Company equipment / tools', 'معدات الشركة / أدوات العمل'),
            self::item('keys', 'Office and desk keys', 'مفاتيح المكتب والطاولة'), self::item('furniture', 'Furniture / fixtures', 'أثاث / تجهيزات'),
            self::item('supplies', 'Non-consumable office supplies', 'اللوازم المكتبية الغير قابلة للإستهلاك'),
            self::item('customers_open', 'Details of customers not delivered / full and partial payment', 'تفاصيل العملاء الذين لم يتم تسليمهم البضاعة / الدفع الكامل والسداد الجزئي'),
            self::item('customers_balance', 'Details of customers delivered with balance', 'تفاصيل العملاء الذين تم تسليمهم البضاعة مع رصيد'),
        ];
        $it = [
            self::item('pc', 'PC / laptop / printer and licensed software', 'كمبيوتر / طابعة / برامج مرخصة'), self::item('mobile', 'Mobile unit / SIM card', 'هاتف جوال / خط هاتف'),
            self::item('vehicle', 'Company vehicle, key and registration card', 'سيارة الشركة والمفتاح والإستمارة'), self::item('other', 'Other', 'آخر'),
        ];
        $accounts = [
            self::item('verify_open', 'Ensure the details of customers not delivered / full and partial payment', 'التأكد من تفاصيل العملاء الذين لم يتم تسليمهم البضاعة / الدفع الكامل والسداد الجزئي'),
            self::item('verify_balance', 'Ensure the details of customers delivered with balance', 'التأكد من تفاصيل العملاء الذين تم تسليمهم البضاعة مع رصيد'),
            self::item('card', 'Credit / debit card', 'بطاقة الائتمان / الخصم'), self::item('loan', 'Loan / advance / petty cash', 'القرض / المال النقدي / السلفة'), self::item('other', 'Other', 'آخر'),
        ];

        return [
            'code' => 'handover', 'name_en' => 'Employee handover form prior to leave', 'name_ar' => 'كشف تسليم أعمال الموظف قبل الإجازة', 'prefix' => 'HO', 'chain' => 'handover',
            'distribution' => self::distribution(['accounts'], ['dept_head', 'hr', 'file']),
            'sections' => [
                self::employeeSection([
                    self::lk('name', 'Employee name', 'إسم الموظف'), self::lk('employee_no', 'Employee no.', 'رقم الموظف'), self::lk('job_title', 'Designation', 'الوظيفة'),
                    self::lk('department', 'Division', 'القسم'), self::lk('leave_from', 'Departure date', 'تاريخ المغادرة'), self::lk('leave_to', 'Return date', 'تاريخ العودة'),
                ]),
                self::requestSection([
                    self::f('leave_application_id', 'Leave', 'الإجازة', 'leave', ['required' => true, 'leave_kinds' => ['annual', 'business', 'emergency', 'unpaid']]),
                    self::f('last_working_day', 'Last working day', 'آخر يوم عمل', 'date'),
                    self::f('handed_over_to_employee_id', 'Work handed over to', 'تسليم العمل الى', 'employee', ['required' => true]),
                    self::f('resume_date', 'Date to resume duty', 'تاريخ المباشرة بالعمل', 'date'),
                    self::f('remarks', 'Remarks', 'ملاحظات', 'textarea'),
                ]),
                self::approverSection('dept_head', [self::comments()], $dept),
                self::approverSection('it_vehicle', [self::f('mobile_number', 'Mobile number', 'رقم الهاتف الجوال'), self::comments()], $it),
                self::approverSection('accounts', [self::comments()], $accounts),
                self::approverSection('hr_supervisor', [self::comments()]),
            ],
        ];
    }

    private static function rejoin(string $code): array
    {
        $annual = $code === 'rejoin_annual';
        $kinds = $annual ? ['annual', 'business', 'emergency'] : ['hajj', 'omrah', 'maternity', 'unpaid'];
        $dept = [
            self::item('equipment', 'Company equipment / tools', 'معدات الشركة / أدوات العمل'), self::item('keys', 'Office and desk keys', 'مفاتيح المكتب والطاولة'),
            self::item('furniture', 'Furniture / fixtures', 'أثاث / تجهيزات'),
        ];
        $it = [
            self::item('laptop', 'PC / laptop / printer and licensed software', 'كمبيوتر / طابعة / برامج مرخصة'), self::item('sim', 'Mobile unit / SIM card', 'هاتف جوال / خط هاتف'),
        ];
        $hr = [
            self::item('passport', 'Original passport', 'جواز السفر'), self::item('vehicle', 'Company vehicle and keys', 'سيارة الشركة والمفاتيح'),
            self::item('accommodation_keys', 'Accommodation keys', 'مفاتيح السكن'),
        ];

        return [
            'code' => $code,
            'name_en' => $annual ? 'Employee re-joining form after annual leave' : 'Employee re-joining form after short leave',
            'name_ar' => $annual ? 'طلب إلتحاق الموظف بالعمل بعد الإجازة السنوية' : 'طلب إلتحاق الموظف بالعمل بعد إجازة (حج / عمرة / وضع / بدون أجر)',
            'prefix' => 'RJ', 'chain' => 'rejoin',
            'distribution' => self::distribution(['accounts'], ['dept_head', 'hr', 'file']),
            'sections' => [
                self::employeeSection([
                    self::lk('employee_no', 'Employee no.', 'رقم الموظف'), self::lk('name', 'Employee name', 'إسم الموظف'), self::lk('job_title', 'Designation', 'الوظيفة'),
                    self::lk('department', 'Division', 'القسم'), self::lk('leave_from', 'Approved leave from', 'الإجازة المعتمدة من'), self::lk('leave_to', 'Approved leave to', 'الإجازة المعتمدة إلى'),
                    self::lk('leave_days', 'No. of days approved', 'عدد الأيام المعتمدة'), self::lk('delay_days', 'No. of days delayed', 'عدد أيام التأخير'),
                ]),
                self::requestSection([
                    self::f('leave_application_id', 'Leave being returned from', 'الإجازة', 'leave', ['required' => true, 'leave_kinds' => $kinds]),
                    self::f('actual_return_date', 'Actual date of rejoining', 'تاريخ الإلتحاق الفعلي بالعمل بعد الإجازة', 'date', ['required' => true]),
                    self::f('notes', 'Notes', 'ملاحظات', 'textarea'),
                ]),
                self::approverSection('dept_head', [self::comments()], $dept),
                self::approverSection('it_vehicle', [self::f('mobile_number', 'Mobile number', 'رقم الهاتف الجوال'), self::comments()], $it),
                self::approverSection('hr_officer', [self::comments()], $hr),
                self::approverSection('hr_supervisor', [
                    self::f('delay_treatment', 'Treatment of the delay days', 'معالجة أيام التأخير', 'select', ['options' => [
                        self::opt('unpaid', 'Unpaid (deduct from pay)', 'غير مدفوعة (خصم من الراتب)'), self::opt('annual_balance', 'Deduct from annual leave balance', 'خصم من رصيد الإجازة السنوية'),
                        self::opt('none', 'No deduction', 'بدون خصم'),
                    ]]),
                    self::comments(),
                ]),
                self::approverSection('hr_manager', [self::comments()]),
                self::approverSection('gm', [self::comments()]),
            ],
        ];
    }

    private static function shortLeave(): array
    {
        return [
            'code' => 'short_leave', 'name_en' => 'Local leave / sick leave / undertime form', 'name_ar' => 'طلب إجازة محلية / إجازة مرضية / في إطار الدوام', 'prefix' => 'LV', 'chain' => 'short_leave',
            'distribution' => self::distribution(['payroll'], ['dept_head', 'accounts', 'hr', 'file']),
            'sections' => [
                self::employeeSection([
                    self::lk('employee_no', 'Employee no.', 'الرقم الوظيفي'), self::lk('name', 'Employee name', 'إسم الموظف'), self::lk('job_title', 'Designation', 'المهنة'),
                    self::lk('department', 'Department', 'القسم'), self::lk('joining_date', 'Date of joining', 'تاريخ الإلتحاق بالعمل'),
                ]),
                self::requestSection([
                    self::f('kind', 'Type of leave', 'نوع الإجازة', 'select', ['required' => true, 'options' => self::leaveKinds(['local', 'sick', 'undertime'])]),
                    self::f('start_date', 'Leave from', 'تاريخ الإجازة من', 'date', ['required' => true]),
                    self::f('end_date', 'To', 'إلى', 'date'),
                    self::f('is_half_day', 'Half day', 'نصف يوم', 'checkbox'),
                    self::f('undertime_hours', 'Undertime hours', 'ساعات الدوام الجزئي', 'number'),
                    self::f('with_permission', 'Permission', 'الإذن', 'select', ['options' => [self::opt('1', 'With permission', 'مع إذن / موافقة'), self::opt('0', 'Without permission', 'بدون إذن / موافقة')]]),
                    self::f('reason', 'Reason of leave', 'أسباب الإجازة', 'textarea', ['required' => true]),
                ]),
                self::approverSection('dept_head', [self::comments()]),
                self::approverSection('hr_manager', [
                    self::f('hr_paid_days', 'Leave paid for (days)', 'إجازة مدفوعة لمدة (أيام)', 'number'),
                    self::f('hr_unpaid_days', 'Leave not paid for (days)', 'إجازة غير مدفوعة لمدة (أيام)', 'number'),
                    self::f('hr_unpaid_hours', 'Undertime not paid for (hours)', 'ساعات غير مدفوعة', 'number'),
                    self::comments(),
                ]),
                self::approverSection('gm', [self::comments()]),
            ],
        ];
    }

    private static function specialLeave(): array
    {
        return [
            'code' => 'special_leave', 'name_en' => 'Maternity / Hajj / Umrah leave request', 'name_ar' => 'طلب إجازة حج / عمرة / إجازة وضع', 'prefix' => 'LV', 'chain' => 'special_leave',
            'distribution' => self::distribution(['payroll'], ['dept_head', 'accounts', 'hr', 'file']),
            'sections' => [
                self::employeeSection([
                    self::lk('employee_no', 'Employee no.', 'الرقم الوظيفي'), self::lk('name', 'Employee name', 'إسم الموظف'), self::lk('job_title', 'Designation', 'المهنة'),
                    self::lk('department', 'Department', 'القسم'), self::lk('joining_date', 'Date of joining', 'تاريخ الإلتحاق بالعمل'),
                ]),
                self::requestSection([
                    self::f('kind', 'Type of leave', 'نوع الإجازة', 'select', ['required' => true, 'options' => self::leaveKinds(['maternity', 'hajj', 'omrah'])]),
                    self::f('start_date', 'Leave from', 'تاريخ الإجازة من', 'date', ['required' => true]),
                    self::f('end_date', 'To', 'إلى', 'date', ['required' => true]),
                    self::f('reason', 'Reason', 'السبب', 'textarea'),
                ]),
                self::approverSection('dept_head', [self::comments()]),
                self::approverSection('hr_manager', [
                    self::f('hr_paid_days', 'Leave paid for (days)', 'إجازة مدفوعة لمدة (أيام)', 'number'),
                    self::f('hr_unpaid_days', 'Leave not paid for (days)', 'إجازة غير مدفوعة لمدة (أيام)', 'number'),
                    self::comments(),
                ]),
                self::approverSection('gm', [self::comments()]),
            ],
        ];
    }

    private static function loan(): array
    {
        return [
            'code' => 'loan', 'name_en' => 'Loan request form', 'name_ar' => 'نموذج طلب قرض', 'prefix' => 'LN', 'chain' => 'loan',
            'distribution' => self::distribution(['accounts'], ['hr', 'file']),
            'sections' => [
                self::employeeSection([
                    self::lk('name', 'Name', 'الإسم'), self::lk('employee_no', 'Employee number', 'الرقم الوظيفي'), self::lk('department', 'Department', 'القسم'),
                    self::lk('nationality', 'Nationality', 'الجنسية'), self::lk('qid_number', 'ID no.', 'رقم البطاقة'), self::lk('joining_date', 'Date of joining', 'تاريخ مباشرة العمل'),
                    self::lk('years_of_service', 'Total working years', 'إجمالي عدد سنين العمل'), self::lk('basic_salary', 'Monthly basic salary', 'الراتب الشهري الأساسي'),
                    self::lk('eos_estimate', 'End-of-service amount (estimate)', 'رصيد نهاية الخدمة (تقديري)'),
                ]),
                self::requestSection([
                    self::f('loan_reason', 'Loan request reason', 'سبب طلب القرض', 'textarea', ['required' => true]),
                    self::f('loan_amount', 'Loan amount', 'قيمة مبلغ القرض', 'money', ['required' => true]),
                    self::f('monthly_installment', 'Monthly instalment', 'القسط الشهري', 'money', ['required' => true]),
                    self::f('consent', 'I agree to the monthly instalment being deducted from my salary', 'أقر بخصم قيمة القسط الشهري من راتبي', 'checkbox', ['required' => true]),
                ]),
                self::approverSection('hr_officer', [self::f('hr_code', 'HR code', 'كود الموارد البشرية'), self::comments()]),
                self::approverSection('accounts', [self::f('loan_balance', 'Loan balance for the last two years', 'رصيد القروض آخر سنتين', 'money'), self::comments()]),
                self::approverSection('hr_manager', [self::f('approved_amount', 'Approved loan amount', 'مبلغ القرض المعتمد', 'money', ['required' => true]), self::comments()]),
                self::approverSection('gm', [self::f('approved_amount', 'Approved loan amount', 'مبلغ القرض المعتمد', 'money'), self::comments()]),
                ['key' => 'result', 'title_en' => 'Result', 'title_ar' => 'النتيجة', 'type' => 'result', 'signed_by' => 'gm', 'fields' => [
                    self::f('approved_amount', 'Approved loan amount', 'مبلغ القرض المعتمد', 'money'),
                ]],
            ],
        ];
    }

    private static function cancellationTypes(): array
    {
        return [
            self::opt('resignation', 'Resignation', 'إستقالة'), self::opt('termination', 'Termination', 'إنهاء خدمات'),
            self::opt('illness', 'Illness or health problems', 'مرض ومشاكل صحية'), self::opt('contract_end_1y', 'Finished contract (1 year employment contract completed)', 'إنتهاء عقد العمل (مدة سنة)'),
            self::opt('contract_end_2y', 'Finished contract (2 years employment contract completed)', 'إنتهاء عقد العمل (مدة سنتين)'),
            self::opt('absconded', 'Absconded', 'ترك العمل'), self::opt('death', 'Death', 'وفاة'),
        ];
    }

    private static function contractCancellation(): array
    {
        return [
            'code' => 'contract_cancellation', 'name_en' => 'Contract cancellation form', 'name_ar' => 'طلب إلغاء عقد العمل', 'prefix' => 'CC', 'chain' => 'contract_cancellation',
            'distribution' => self::distribution(['accounts'], ['dept_head', 'hr', 'file']),
            'sections' => [
                self::employeeSection([
                    self::lk('employee_no', 'Employee no.', 'رقم الموظف'), self::lk('name', 'Name', 'الإسم'), self::lk('job_title', 'Designation', 'المهنة'),
                    self::lk('department', 'Department', 'القسم'), self::lk('nationality', 'Nationality', 'الجنسية'), self::lk('joining_date', 'Date of joining', 'تاريخ المباشرة'),
                ]),
                self::requestSection([
                    self::f('last_working_day', 'Last working day will be', 'آخر يوم عمل بتاريخ', 'date', ['required' => true]),
                    self::f('cancellation_type', 'Type of cancellation', 'نوع الإلغاء', 'select', ['required' => true, 'options' => self::cancellationTypes()]),
                    self::f('rp_status', 'Residence permit status', 'حالة الاقامة', 'select', ['required' => true, 'options' => [
                        self::opt('change_employer', 'Change of employer', 'تغيير جهة العمل'), self::opt('cancel_and_leave', 'Cancellation and leave the country', 'إلغاء إقامة ومغادرة البلاد'),
                    ]]),
                    self::f('destination', 'Destination', 'الوجهة'),
                    self::f('destination_airport_id', 'Airport name or code', 'إسم المطار او الرمز', 'select', ['options_source' => 'airport']),
                    self::f('reason', 'Reason of cancellation provided by the employee', 'سبب إلغاء عقد العمل', 'textarea', ['required' => true]),
                ]),
                self::approverSection('dept_head', [self::comments()]),
                self::approverSection('hr_supervisor', [self::comments()]),
                self::approverSection('hr_manager', [self::comments()]),
                self::approverSection('gm', [self::comments()]),
            ],
        ];
    }

    private static function exitClearance(): array
    {
        $s = self::clearance();
        $dept = [
            self::item('catalogs', 'Catalogs / files', 'ملفات / مجلدات'), self::item('equipment', 'Equipment / tools', 'معدات / أدوات'), self::item('keys', 'Office and desk keys', 'مفاتيح المكتب والطاولة'),
            self::item('furniture', 'Furniture / fixtures', 'أثاث / تجهيزات'), self::item('supplies', 'Non-consumable office supplies', 'اللوازم المكتبية الغير قابلة للإستهلاك'),
            self::item('customers_open', 'Details of customers not delivered / full and partial payment', 'تفاصيل العملاء الذين لم يتم تسليمهم البضاعة / الدفع الكامل والسداد الجزئي'),
            self::item('customers_balance', 'Details of customers delivered with balance', 'تفاصيل العملاء الذين تم تسليمهم البضاعة مع رصيد'),
        ];
        $it = [self::item('pc', 'PC / laptop / printer and licensed software', 'كمبيوتر / طابعة / برامج مرخصة'), self::item('mobile', 'Mobile unit / SIM card', 'هاتف جوال / خط هاتف'), self::item('other', 'Other', 'آخر')];
        $hr = [self::item('vehicle', 'Company vehicle, key and registration card', 'سيارة الشركة والمفتاح والإستمارة'), self::item('accommodation', 'Accommodation key', 'مفتاح السكن'), self::item('other', 'Other', 'آخر')];
        $acc = [
            self::item('verify_open', 'Ensure the details of customers not delivered / full and partial payment', 'التأكد من تفاصيل العملاء الذين لم يتم تسليمهم البضاعة / الدفع الكامل والسداد الجزئي'),
            self::item('verify_balance', 'Ensure the details of customers delivered with balance', 'التأكد من تفاصيل العملاء الذين تم تسليمهم البضاعة مع رصيد'),
            self::item('loan', 'Loan / advance / petty cash', 'القرض / المال النقدي / السلفة'), self::item('card', 'Credit / debit card', 'بطاقة الائتمان / الخصم'),
            self::item('documents', 'Official documents', 'مستندات رسمية'), self::item('bank', 'Clearance from bank', 'براءة ذمة من البنك'), self::item('other', 'Other', 'آخر'),
        ];

        return [
            'code' => 'exit_clearance', 'name_en' => 'Employee handover of work and company properties (exit clearance)', 'name_ar' => 'كشف تسليم الموظف للأعمال والعهد للشركة', 'prefix' => 'EX', 'chain' => 'exit_clearance',
            'distribution' => self::distribution(['accounts'], ['dept_head', 'admin', 'hr', 'file']),
            'sections' => [
                self::employeeSection([
                    self::lk('employee_no', 'Employee number', 'رقم الموظف'), self::lk('name', 'Employee name', 'إسم الموظف'), self::lk('job_title', 'Designation', 'المهنة'),
                    self::lk('department', 'Department', 'القسم'), self::lk('nationality', 'Nationality', 'الجنسية'), self::lk('joining_date', 'Joining date', 'تاريخ الإنضمام بالعمل'),
                ]),
                self::requestSection([
                    self::f('last_working_day', 'Last working day', 'آخر يوم عمل', 'date', ['required' => true]),
                    self::f('employment_status', 'Employment status', 'الوضع الوظيفي', 'select', ['required' => true, 'options' => self::cancellationTypes()]),
                    self::f('handed_over_to', 'Work and covenant handed over to', 'تسليم الأعمال والعهد إلى'),
                    self::f('effective_from', 'Effective from', 'ابتداء من تاريخ', 'date'),
                ]),
                self::approverSection('dept_head', [self::comments()], $dept, $s, true),
                self::approverSection('it_vehicle', [self::comments()], $it, $s, true),
                self::approverSection('hr_officer', [self::comments()], $hr, $s, true),
                self::approverSection('accounts', [self::comments()], $acc, $s, true),
            ],
        ];
    }
}
