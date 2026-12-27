<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\Account\Exceptions\PeriodClosedException;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;
use Workdo\DoubleEntry\Services\GratuityPreview;
use Workdo\DoubleEntry\Services\PayrollAccruals;
use Workdo\DoubleEntry\Services\PayrollPosting;
use Workdo\DoubleEntry\Services\WpsSif;

/**
 * G3 payroll posting page (PROVISIONAL, Shakir #52): settings and switches of the full payroll journal (G3a), the
 * gratuity and pension accrual runs (G3b, G3c) and the WPS file (G3d). Every switch is server-locked per key
 * (FINANCE_PROVISIONAL_FEATURES or FINANCE_PROVISIONAL_ALLOW) and off by default.
 */
class PayrollPostingController extends Controller
{
    private const SWITCHES = [PayrollPosting::SWITCH, PayrollAccruals::GRATUITY, PayrollAccruals::PENSION, WpsSif::SWITCH];

    public function index(Request $request)
    {
        $this->authorizeManage();
        $company = (int) creatorId();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? (string) $request->query('month') : now()->subMonth()->format('Y-m');
        $accruals = app(PayrollAccruals::class);
        $previews = [];
        foreach (['gratuity', 'pension'] as $kind) {
            try {
                $p = $accruals->preview($kind, $month);
            } catch (DomainException $e) {
                $p = ['ready' => [], 'blocked' => [[__('All employees'), $e->getMessage()]], 'total' => 0.0];
            }
            $previews[$kind] = [
                'lines' => array_map(fn ($l) => ['name' => $l['name'], 'base' => $l['base'], 'target' => $l['target'], 'previous' => $l['previous'], 'amount' => $l['amount']], $p['ready']),
                'blocked' => array_map(fn ($b) => ['name' => $b[0], 'reason' => $b[1]], $p['blocked']),
                'total' => $p['total'],
            ];
        }
        $ledger = app(LedgerHelper::class)->accounts();
        $openings = DB::table('payroll_provision_openings')->where('created_by', $company)->get()->keyBy('employee_id');

        return Inertia::render('DoubleEntry/PayrollPosting/Index', [
            'month' => $month,
            'switches' => collect(self::SWITCHES)->mapWithKeys(fn ($k) => [$k => [
                'on' => ProvisionalFeatures::on($k, $company), 'locked' => !ProvisionalFeatures::keyAllowed($k),
            ]])->all(),
            'blockers' => [
                PayrollPosting::SWITCH => app(PayrollPosting::class)->blockers($company),
                PayrollAccruals::GRATUITY => $accruals->blockers('gratuity', $company),
                PayrollAccruals::PENSION => $accruals->blockers('pension', $company),
                WpsSif::SWITCH => app(WpsSif::class)->settingsProblems($company),
            ],
            'posting' => PayrollPosting::settings($company) + ['start' => PayrollPosting::startMonth($company)],
            'accrualAccounts' => collect(PayrollAccruals::KEYS)->mapWithKeys(fn ($v, $k) => [$k => PayrollAccruals::account($k, $company)])->all(),
            'pension' => PayrollAccruals::pensionSettings($company),
            'wps' => array_diff_key(WpsSif::settings($company), ['payer_iban' => 1]) + ['payer_iban_set' => WpsSif::settings($company)['payer_iban'] !== ''],
            'accounts' => collect($ledger)->map(fn ($a, $id) => ['id' => (int) $id, 'label' => trim(($a['code'] ?? '').' '.($a['name'] ?? '')), 'category' => $a['category'] ?? null])
                ->filter(fn ($a) => in_array($a['category'], ['expenses', 'liabilities', 'assets'], true))->values()->all(),
            'deductionTypes' => DB::table('deduction_types')->where('created_by', $company)->orderBy('name')->get(['id', 'name']),
            'allowanceTypes' => DB::table('allowance_types')->where('created_by', $company)->orderBy('name')->get(['id', 'name']),
            'departments' => DB::table('departments')->where('created_by', $company)->orderBy('department_name')->get(['id', 'department_name as name']),
            'costCentres' => DB::table('cost_centres')->where('created_by', $company)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'employees' => GratuityPreview::employeeAccess() === 'any' ? DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->where('e.created_by', $company)->orderBy('u.name')
                ->get(['e.id', 'e.user_id', 'u.name', 'e.visa_id', 'e.wps_bank_code',
                    DB::raw("(e.qid_number IS NOT NULL AND TRIM(e.qid_number) <> '') as has_qid"),
                    DB::raw("(e.account_number IS NOT NULL AND TRIM(e.account_number) <> '') as has_account")])
                ->map(fn ($e) => ['id' => $e->id, 'user_id' => $e->user_id, 'name' => $e->name, 'visa_id' => $e->visa_id, 'wps_bank_code' => $e->wps_bank_code,
                    'has_qid' => (bool) $e->has_qid, 'has_account' => (bool) $e->has_account,
                    'opening' => isset($openings[$e->user_id]) ? (float) $openings[$e->user_id]->amount : null,
                    'opening_as_of' => isset($openings[$e->user_id]) ? $openings[$e->user_id]->as_of : null]) : [],
            'previews' => $previews,
            'runs' => ['gratuity' => $accruals->runs('gratuity'), 'pension' => $accruals->runs('pension')],
            'payrolls' => DB::table('payrolls')->where('created_by', $company)->orderByDesc('pay_date')->limit(24)->get(['id', 'title', 'pay_date', 'payroll_frequency']),
            'exports' => DB::table('wps_exports as w')->leftJoin('users as u', 'u.id', '=', 'w.exported_by')->where('w.created_by', $company)
                ->orderByDesc('w.id')->limit(20)->get(['w.id', 'w.payroll_id', 'w.file_name', 'w.records', 'w.total', 'w.created_at', 'u.name as user']),
            'banks' => WpsSif::BANKS,
            'reasonCodes' => WpsSif::REASON_CODES,
            'can' => [
                'post' => Auth::user()->can('post-payroll-accruals'),
                'reverse' => Auth::user()->can('reverse-payroll-accruals'),
                'export' => $this->canExport(),
            ],
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['key' => ['required', Rule::in(self::SWITCHES)], 'enabled' => 'required|boolean']);
        $key = $data['key'];
        $on = (bool) $data['enabled'];
        ProvisionalFeatures::refuseKeySwitchOn($key, $on);
        $company = (int) creatorId();
        if ($on && $blockers = $this->blockersFor($key, $company)) {
            return back()->with('error', $blockers[0]);
        }
        $old = company_setting($key, $company) === 'on';
        DB::transaction(function () use ($key, $on, $company, $old) {
            setSetting($key, $on ? 'on' : 'off', $company);
            if ($old !== $on) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Payroll posting', 'changed', [$key => $on ? 'on' : 'off']);
            }
        });

        return back()->with('success', $on ? __('Switched on.') : __('Switched off.'));
    }

    /** G3a settings: start month, accounts, deduction-type accounts and department cost centres. */
    public function saveSettings(Request $request)
    {
        $this->authorizeManage();
        $company = (int) creatorId();
        $account = Rule::exists('chart_of_accounts', 'id')->where('created_by', $company)->where('is_active', 1);
        $data = $request->validate([
            'start' => ['nullable', 'date_format:Y-m'],
            'expense' => ['nullable', 'integer', $account],
            'payable' => ['nullable', 'integer', $account],
            'loans' => ['nullable', 'integer', $account],
            'deductions' => 'nullable|array',
            'deductions.*' => ['nullable', 'integer', $account],
            'centres' => 'nullable|array',
            'centres.*' => ['nullable', 'integer', Rule::exists('cost_centres', 'id')->where('created_by', $company)],
        ]);
        if (PayrollPosting::enabled($company) && ($data['start'] ?? null) !== PayrollPosting::startMonth($company)
            && DB::table('payroll_entries')->where('created_by', $company)->whereNotNull('accrual_journal_id')->exists()) {
            return back()->with('error', __('The start month cannot change once payslips are posted this way.'));
        }
        $validTypes = DB::table('deduction_types')->where('created_by', $company)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $validDepartments = DB::table('departments')->where('created_by', $company)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $map = fn (array $in, array $valid) => array_filter(array_map('intval', array_intersect_key($in, array_flip($valid))));
        $values = [
            PayrollPosting::START => (string) ($data['start'] ?? ''),
            PayrollPosting::EXPENSE => (string) ($data['expense'] ?? ''),
            PayrollPosting::PAYABLE => (string) ($data['payable'] ?? ''),
            PayrollPosting::LOANS => (string) ($data['loans'] ?? ''),
            PayrollPosting::DEDUCTIONS => json_encode((object) $map($data['deductions'] ?? [], $validTypes)),
            PayrollPosting::CENTRES => json_encode((object) $map($data['centres'] ?? [], $validDepartments)),
        ];
        $this->store($values, 'Payroll posting settings', $company);
        if ($problems = app(PayrollPosting::class)->blockers($company)) {
            return back()->with('success', __('Saved.'))->with('error', $problems[0]);
        }

        return back()->with('success', __('Saved.'));
    }

    /** G3b/G3c settings: accounts and the pension salary base and cap. */
    public function saveAccrualSettings(Request $request)
    {
        $this->authorizeManage();
        $company = (int) creatorId();
        $account = Rule::exists('chart_of_accounts', 'id')->where('created_by', $company)->where('is_active', 1);
        $data = $request->validate([
            'gratuity_expense' => ['nullable', 'integer', $account],
            'gratuity_provision' => ['nullable', 'integer', $account],
            'pension_expense' => ['nullable', 'integer', $account],
            'pension_payable' => ['nullable', 'integer', $account],
            'base' => 'nullable|in:basic,basic_housing,gross',
            'no_cap' => 'boolean',
            'cap' => 'nullable|required_unless:no_cap,true|numeric|min:0.01|max:9999999',
            'housing' => ['nullable', 'integer', Rule::exists('allowance_types', 'id')->where('created_by', $company)],
        ]);
        $values = [];
        foreach (PayrollAccruals::KEYS as $key => $setting) {
            $values[$setting] = (string) ($data[$key] ?? '');
        }
        $values[PayrollAccruals::PENSION_BASE] = (string) ($data['base'] ?? '');
        $values[PayrollAccruals::PENSION_CAP] = !empty($data['no_cap']) ? 'none' : (isset($data['cap']) ? number_format((float) $data['cap'], 2, '.', '') : '');
        $values[PayrollAccruals::PENSION_HOUSING] = (string) ($data['housing'] ?? '');
        $this->store($values, 'Gratuity and pension accrual settings', $company);

        return back()->with('success', __('Saved.'));
    }

    /** Approved opening gratuity provision of one employee (0 when none is held). */
    public function saveOpening(Request $request)
    {
        $this->authorizeManage();
        abort_unless(GratuityPreview::employeeAccess() === 'any', 403);
        $company = (int) creatorId();
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'user_id')->where('created_by', $company)],
            'amount' => 'required|numeric|min:0|max:99999999|decimal:0,2',
            'as_of' => 'required|date',
            'note' => 'nullable|string|max:255',
        ]);
        $held = DB::table('payroll_accrual_lines as l')->join('payroll_accrual_runs as r', 'r.id', '=', 'l.run_id')
            ->where('r.created_by', $company)->where('r.kind', 'gratuity')->whereNull('r.reversed_at')->where('l.employee_id', $data['employee_id'])->exists();
        if ($held) {
            return back()->with('error', __('This employee already has posted gratuity accruals. Reverse them before changing the opening balance.'));
        }
        DB::transaction(function () use ($data, $company) {
            DB::table('payroll_provision_openings')->updateOrInsert(
                ['created_by' => $company, 'employee_id' => $data['employee_id']],
                ['amount' => $data['amount'], 'as_of' => $data['as_of'], 'note' => $data['note'] ?? null, 'set_by' => Auth::id(), 'updated_at' => now(), 'created_at' => now()]
            );
            app(AuditTrail::class)->summary('payroll_opening', $company, (int) $data['employee_id'], 'Gratuity opening', 'changed',
                ['employee' => (int) $data['employee_id'], 'amount' => (float) $data['amount'], 'as_of' => $data['as_of']]);
        });

        return back()->with('success', __('Opening provision saved.'));
    }

    public function post(Request $request, string $kind)
    {
        abort_unless(in_array($kind, ['gratuity', 'pension'], true), 404);
        abort_unless(Auth::user()->can('post-payroll-accruals'), 403);
        $data = $request->validate(['month' => 'required|date_format:Y-m', 'confirm_blocked' => 'boolean']);
        try {
            $r = app(PayrollAccruals::class)->post($kind, $data['month'], (bool) ($data['confirm_blocked'] ?? false));
        } catch (DomainException|PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Posted :month: :n employees, :amount.', ['month' => $data['month'], 'n' => $r['employees'], 'amount' => number_format($r['amount'], 2)]));
    }

    public function reverse(Request $request, string $kind)
    {
        abort_unless(in_array($kind, ['gratuity', 'pension'], true), 404);
        abort_unless(Auth::user()->can('reverse-payroll-accruals'), 403);
        $data = $request->validate(['month' => 'required|date_format:Y-m', 'reason' => 'required|string|max:255', 'date' => 'nullable|date']);
        try {
            $r = app(PayrollAccruals::class)->reverse($kind, $data['month'], $data['reason'], $data['date'] ?? null);
        } catch (DomainException|PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Reversed :month on :date.', ['month' => $data['month'], 'date' => $r['date']]));
    }

    public function saveWpsSettings(Request $request)
    {
        $this->authorizeManage();
        $company = (int) creatorId();
        $data = $request->validate([
            'employer_eid' => ['nullable', 'regex:/^\d{7,8}$/'],
            'payer_eid' => ['nullable', 'regex:/^\d{7,8}$/'],
            'payer_bank' => ['nullable', Rule::in(array_keys(WpsSif::BANKS))],
            'payer_iban' => ['nullable', 'regex:/^QA\d{2}[A-Za-z0-9]{25}$/'],
            'version' => ['nullable', 'string', 'max:35', 'regex:/^[A-Za-z0-9. _\/]*$/'],
            'reasons' => 'nullable|array',
            'reasons.*' => ['nullable', Rule::in(array_keys(WpsSif::REASON_CODES))],
            'loan_reason' => ['nullable', Rule::in(array_keys(WpsSif::REASON_CODES))],
            'leave_reason' => ['nullable', Rule::in(array_keys(WpsSif::REASON_CODES))],
        ]);
        $validTypes = DB::table('deduction_types')->where('created_by', $company)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $values = [
            WpsSif::EMPLOYER_EID => (string) ($data['employer_eid'] ?? ''),
            WpsSif::PAYER_EID => (string) ($data['payer_eid'] ?? ''),
            WpsSif::PAYER_BANK => (string) ($data['payer_bank'] ?? ''),
            WpsSif::VERSION => (string) ($data['version'] ?? ''),
            WpsSif::REASONS => json_encode((object) array_filter(array_intersect_key($data['reasons'] ?? [], array_flip($validTypes)))),
            WpsSif::LOAN_REASON => (string) ($data['loan_reason'] ?? ''),
            WpsSif::LEAVE_REASON => (string) ($data['leave_reason'] ?? ''),
        ];
        // The IBAN is kept when the field is left empty (it is never sent back to the page).
        if (!empty($data['payer_iban'])) {
            $values[WpsSif::PAYER_IBAN] = strtoupper($data['payer_iban']);
        }
        $this->store($values, 'WPS file settings', $company, [WpsSif::PAYER_IBAN]);

        return back()->with('success', __('Saved.'));
    }

    /** WPS visa ID and bank short name of one employee. */
    public function saveEmployeeWps(Request $request, int $employee)
    {
        $this->authorizeManage();
        abort_unless(GratuityPreview::employeeAccess() === 'any' && Auth::user()->can('edit-employees'), 403);
        $company = (int) creatorId();
        $row = DB::table('employees')->where('created_by', $company)->where('id', $employee)->first(['id', 'visa_id', 'wps_bank_code']);
        abort_unless($row, 404);
        $data = $request->validate([
            'visa_id' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9]+$/'],
            'wps_bank_code' => ['nullable', Rule::in(array_keys(WpsSif::BANKS))],
        ]);
        $new = ['visa_id' => $data['visa_id'] ?? null, 'wps_bank_code' => $data['wps_bank_code'] ?? null];
        if ($new != ['visa_id' => $row->visa_id, 'wps_bank_code' => $row->wps_bank_code]) {
            DB::transaction(function () use ($employee, $new, $company) {
                DB::table('employees')->where('id', $employee)->update($new + ['updated_at' => now()]);
                app(AuditTrail::class)->summary('employee_wps', $company, $employee, 'Employee WPS details', 'changed',
                    ['visa_id' => $new['visa_id'] ? 'set' : 'empty', 'wps_bank_code' => $new['wps_bank_code']]);
            });
        }

        return back()->with('success', __('Saved.'));
    }

    public function exportWps(int $payroll)
    {
        abort_unless($this->canExport(), 403);
        try {
            [$file, $content] = app(WpsSif::class)->export($payroll);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function blockersFor(string $key, int $company): array
    {
        return match ($key) {
            PayrollPosting::SWITCH => app(PayrollPosting::class)->blockers($company),
            PayrollAccruals::GRATUITY => app(PayrollAccruals::class)->blockers('gratuity', $company),
            PayrollAccruals::PENSION => app(PayrollAccruals::class)->blockers('pension', $company),
            default => app(WpsSif::class)->settingsProblems($company),
        };
    }

    /** Save company settings and audit the change; $secret keys are audited as "changed" without their value. */
    private function store(array $values, string $what, int $company, array $secret = []): void
    {
        DB::transaction(function () use ($values, $what, $company, $secret) {
            $changed = [];
            foreach ($values as $key => $value) {
                if ((string) company_setting($key, $company) !== $value) {
                    $changed[$key] = in_array($key, $secret, true) ? 'changed' : $value;
                    setSetting($key, $value, $company);
                }
            }
            if ($changed) {
                app(AuditTrail::class)->summary('setting', $company, 0, $what, 'changed', $changed);
            }
        });
    }

    private function canExport(): bool
    {
        $user = Auth::user();

        return $user->can('export-wps-file') && $user->can('manage-payrolls') && GratuityPreview::employeeAccess() === 'any';
    }

    private function authorizeManage(): void
    {
        abort_unless(Auth::user()->can('manage-payroll-posting'), 403);
    }
}
