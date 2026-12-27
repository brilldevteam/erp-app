<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\PensionPreview;

/**
 * Shakir Step 5 stage S6 (PROVISIONAL): the switch, scope and rates of the pension preview. There is no
 * action that posts a journal, creates a payable or changes payroll.
 */
class PensionPreviewController extends Controller
{
    public function index()
    {
        $this->authorizeManage();
        $company = creatorId();

        return Inertia::render('DoubleEntry/PensionPreview/Index', [
            'enabled' => PensionPreview::enabled($company),
            'settings' => PensionPreview::settings($company),
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = PensionPreview::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(PensionPreview::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Pension preview', 'changed', [PensionPreview::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('The pension preview is switched on.') : __('The pension preview is switched off.'));
    }

    /** Scope and rates. An empty value means "not set": the preview then shows the contribution as Unknown. */
    public function saveSettings(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $data = $request->validate([
            'nationalities' => 'nullable|array',
            'nationalities.*' => ['string', 'regex:/^[A-Za-z]{2}$/'],
            'employee_rate' => 'nullable|numeric|min:0|max:100|decimal:0,4',
            'employer_rate' => 'nullable|numeric|min:0|max:100|decimal:0,4',
        ], [], [
            'nationalities.*' => __('Nationality'), 'employee_rate' => __('Employee rate (%)'), 'employer_rate' => __('Employer rate (%)'),
        ]);
        $clean = fn ($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
        $codes = array_values(array_unique(array_map('strtoupper', $data['nationalities'] ?? [])));
        $values = [
            PensionPreview::NATIONALITIES => $codes === [] ? '' : json_encode($codes),
            PensionPreview::EMPLOYEE_RATE => $clean($data['employee_rate'] ?? null),
            PensionPreview::EMPLOYER_RATE => $clean($data['employer_rate'] ?? null),
        ];
        DB::transaction(function () use ($values, $company) {
            $before = [];
            foreach ($values as $key => $value) {
                $before[$key] = (string) company_setting($key, $company);
                setSetting($key, $value, $company);
            }
            if ($before !== $values) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Pension rates', 'changed', $values);
            }
        });

        return back()->with('success', __('Pension settings saved. Nothing is posted and payroll is not changed.'));
    }

    /** Changes also need the switch on, so nothing is edited by accident while the feature is off. */
    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-pension-preview'), 403);
        if ($change && !PensionPreview::enabled()) {
            abort(403, __('The pension preview is switched off for this company.'));
        }
    }
}
